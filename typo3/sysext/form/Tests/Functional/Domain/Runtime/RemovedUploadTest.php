<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace TYPO3\CMS\Form\Tests\Functional\Domain\Runtime;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface as ExtbaseConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Form\Domain\Factory\ArrayFormFactory;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormState;
use TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\PseudoFileReference;
use TYPO3\CMS\Form\Mvc\Property\TypeConverter\UploadedFileReferenceConverter;
use TYPO3\CMS\Form\Security\HashScope;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * An uploaded file can be removed while the serialized form state of an
 * older copy of the form still refers to it, e.g. by the "remove" option of
 * an upload field, the DeleteUploads finisher or the uploads cleanup command.
 */
final class RemovedUploadTest extends FunctionalTestCase
{
    private const AFTER_CURRENT_PAGE_IS_RESOLVED_LISTENER_KEY = 'removed-upload-after-current-page-is-resolved-listener';

    protected array $coreExtensionsToLoad = ['form'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/user_upload/');
    }

    protected function tearDown(): void
    {
        $uploadPath = Environment::getPublicPath() . '/fileadmin/user_upload/';
        if (is_dir($uploadPath)) {
            GeneralUtility::rmdir($uploadPath, true);
        }
        parent::tearDown();
    }

    #[Test]
    public function formStateRemovesUploadedFilesThatNoLongerExist(): void
    {
        $deletedFile = $this->createUploadedFileReference('deleted.pdf');
        $deletedNestedFile = $this->createUploadedFileReference('deleted-nested.pdf');
        $keptFile = $this->createUploadedFileReference('kept.pdf');
        $fileRemovedFromDisk = $this->createUploadedFileReference('removed-from-disk.pdf');
        $files = new ObjectStorage();
        $files->attach($keptFile);
        $files->attach($fileRemovedFromDisk);
        $formState = new FormState();
        $formState->setFormValue('single', $deletedFile);
        $formState->setFormValue('fieldset.single', $deletedNestedFile);
        $formState->setFormValue('multiple', $files);
        $serialized = serialize($formState);
        $deletedFile->getOriginalResource()->getOriginalFile()->delete();
        $deletedNestedFile->getOriginalResource()->getOriginalFile()->delete();
        unlink($fileRemovedFromDisk->getOriginalResource()->getOriginalFile()->getForLocalProcessing(false));
        $this->flushRuntimeCache();

        $restored = unserialize($serialized, ['allowed_classes' => [FormState::class, ObjectStorage::class, PseudoFileReference::class]]);
        $removedPropertyPaths = $restored->removeMissingFiles();

        self::assertSame(['single', 'fieldset.single', 'multiple'], $removedPropertyPaths);
        self::assertNull($restored->getFormValue('single'));
        self::assertNull($restored->getFormValue('fieldset.single'));
        $restoredFiles = $restored->getFormValue('multiple')->toArray();
        self::assertCount(1, $restoredFiles);
        self::assertSame('kept.pdf', $restoredFiles[0]->getOriginalResource()->getOriginalFile()->getName());
    }

    /**
     * The last page is submitted from an older copy of the form after the
     * required upload of the first page was removed. The form must not finish
     * without the upload, but show the first page with the validation error.
     */
    #[Test]
    public function removedRequiredUploadOfEarlierPageShowsThatPageWithValidationError(): void
    {
        $formRuntime = $this->submitLastPageAfterUploadWasRemoved(true);

        self::assertSame('page-1', $formRuntime->getCurrentPage()?->getIdentifier());
        self::assertNull($formRuntime->getFormState()->getFormValue('upload-1'));
        $mappingResults = $formRuntime->getRequest()->getAttribute('extbase')->getOriginalRequestMappingResults();
        self::assertSame(1221560910, $mappingResults->forProperty('test.upload-1')->getFirstError()?->getCode());
    }

    #[Test]
    public function removedOptionalUploadOfEarlierPageLetsTheFormFinish(): void
    {
        $formRuntime = $this->submitLastPageAfterUploadWasRemoved(false);

        self::assertNull($formRuntime->getCurrentPage());
        self::assertNull($formRuntime->getFormState()->getFormValue('upload-1'));
    }

    #[Test]
    public function requiredMultipleUploadOfEarlierPageWithRemainingFilesLetsTheFormFinish(): void
    {
        $keptFile = $this->createUploadedFileReference('kept.pdf');
        $removedFile = $this->createUploadedFileReference('removed.pdf');
        $files = new ObjectStorage();
        $files->attach($keptFile);
        $files->attach($removedFile);
        $serializedFormState = $this->serializeFormStateOfLastPage($files);
        $removedFile->getOriginalResource()->getOriginalFile()->delete();
        $this->flushRuntimeCache();

        $formRuntime = $this->buildFormDefinition(true, true)->bind($this->buildSubmitRequest($serializedFormState));

        self::assertNull($formRuntime->getCurrentPage());
        self::assertCount(1, $formRuntime->getFormState()->getFormValue('upload-1'));
    }

    #[Test]
    public function afterCurrentPageIsResolvedEventReceivesAndMayReplaceEarlierPageWithRemovedUpload(): void
    {
        $state = [];
        $container = $this->get('service_container');
        $container->set(
            self::AFTER_CURRENT_PAGE_IS_RESOLVED_LISTENER_KEY,
            static function (AfterCurrentPageIsResolvedEvent $event) use (&$state): void {
                $state['currentPage'] = $event->currentPage?->getIdentifier();
                $event->currentPage = $event->formRuntime->getFormDefinition()->getPageByIndex(1);
            }
        );
        $container->get(ListenerProvider::class)->addListener(AfterCurrentPageIsResolvedEvent::class, self::AFTER_CURRENT_PAGE_IS_RESOLVED_LISTENER_KEY);

        $formRuntime = $this->submitLastPageAfterUploadWasRemoved(true);

        self::assertSame('page-1', $state['currentPage']);
        self::assertSame('page-2', $formRuntime->getCurrentPage()?->getIdentifier());
        $mappingResults = $formRuntime->getRequest()->getAttribute('extbase')->getOriginalRequestMappingResults();
        self::assertFalse($mappingResults->hasErrors());
    }

    private function submitLastPageAfterUploadWasRemoved(bool $required): FormRuntime
    {
        $upload = $this->createUploadedFileReference('test.pdf');
        $serializedFormState = $this->serializeFormStateOfLastPage($upload);
        $upload->getOriginalResource()->getOriginalFile()->delete();
        $this->flushRuntimeCache();

        return $this->buildFormDefinition($required)->bind($this->buildSubmitRequest($serializedFormState));
    }

    private function serializeFormStateOfLastPage(PseudoFileReference|ObjectStorage $upload): string
    {
        $formState = new FormState();
        $formState->setLastDisplayedPageIndex(1);
        $formState->setFormValue('upload-1', $upload);
        return base64_encode(serialize($formState));
    }

    /**
     * The form state is restored in a later request than the one the file was
     * removed in, so the file has to be loaded from the database again.
     */
    private function flushRuntimeCache(): void
    {
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }

    private function buildFormDefinition(bool $required, bool $multiple = false): FormDefinition
    {
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([]);
        $this->get(ExtbaseConfigurationManagerInterface::class)->setRequest(
            (new ServerRequest())
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('frontend.typoscript', $frontendTypoScript)
        );
        return $this->get(ArrayFormFactory::class)->build([
            'type' => 'Form',
            'identifier' => 'test',
            'label' => 'test',
            'prototypeName' => 'standard',
            'renderingOptions' => [
                'honeypot' => ['enable' => false],
            ],
            'renderables' => [
                [
                    'type' => 'Page',
                    'identifier' => 'page-1',
                    'label' => 'Page 1',
                    'renderables' => [
                        [
                            'type' => 'FileUpload',
                            'identifier' => 'upload-1',
                            'label' => 'Upload',
                            'properties' => [
                                'saveToFileMount' => '1:/user_upload/',
                                'allowedMimeTypes' => ['application/pdf'],
                                'multiple' => $multiple,
                            ],
                            'validators' => $required ? [['identifier' => 'NotEmpty']] : [],
                        ],
                    ],
                ],
                [
                    'type' => 'Page',
                    'identifier' => 'page-2',
                    'label' => 'Page 2',
                    'renderables' => [
                        [
                            'type' => 'Text',
                            'identifier' => 'text-1',
                            'label' => 'Text',
                        ],
                    ],
                ],
            ],
        ], null, new ServerRequest());
    }

    private function buildSubmitRequest(string $serializedFormState): Request
    {
        $frontendUser = new FrontendUserAuthentication();
        $frontendUser->initializeUserSessionManager();
        $contentObject = $this->get(ContentObjectRenderer::class);
        $contentObject->setUserObjectType(ContentObjectRenderer::OBJECTTYPE_USER_INT);
        $extbaseRequestParameters = (new ExtbaseRequestParameters())
            ->setArgument('__state', $this->get(HashService::class)->appendHmac($serializedFormState, HashScope::FormState->prefix(), HashAlgo::SHA3_256))
            ->setArgument('__currentPage', '2');
        $serverRequest = (new ServerRequest('http://localhost/', 'POST'))
            ->withAttribute('extbase', $extbaseRequestParameters)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('frontend.user', $frontendUser)
            ->withAttribute('currentContentObject', $contentObject)
            ->withAttribute('language', new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), []));
        return (new Request($serverRequest))->withPluginName('Formframework');
    }

    private function createUploadedFileReference(string $fileName): PseudoFileReference
    {
        $temporaryPath = $this->instancePath . '/typo3temp/var/transient/';
        GeneralUtility::mkdir_deep($temporaryPath);
        copy(__DIR__ . '/../../Mvc/Property/TypeConverter/Fixtures/test-document.pdf', $temporaryPath . $fileName);

        $configuration = new PropertyMappingConfiguration();
        $configuration->setTypeConverterOptions(
            UploadedFileReferenceConverter::class,
            [
                UploadedFileReferenceConverter::CONFIGURATION_UPLOAD_FOLDER => '1:/user_upload/',
                UploadedFileReferenceConverter::CONFIGURATION_UPLOAD_SEED => 'test-seed',
                UploadedFileReferenceConverter::CONFIGURATION_UPLOAD_CONFLICT_MODE => 'rename',
            ]
        );
        $result = $this->get(UploadedFileReferenceConverter::class)->convertFrom(
            [
                'error' => \UPLOAD_ERR_OK,
                'name' => $fileName,
                'type' => 'application/pdf',
                'tmp_name' => $temporaryPath . $fileName,
                'size' => filesize($temporaryPath . $fileName),
            ],
            FileReference::class,
            [],
            $configuration
        );
        self::assertInstanceOf(PseudoFileReference::class, $result);
        return $result;
    }
}
