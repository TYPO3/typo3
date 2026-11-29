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

namespace TYPO3\CMS\Form\Tests\Functional\Domain\Finishers;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface as ExtbaseConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Form\Domain\Factory\ArrayFormFactory;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Finishers\FlashMessageFinisher;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Service\FormValueResolver;
use TYPO3\CMS\Form\Service\TranslationService;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FlashMessageFinisherTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['form'];

    #[Test]
    public function messageBodyAndTitleUseTheTranslatedOptionLabel(): void
    {
        $request = $this->buildExtbaseRequest();

        $subject = new FlashMessageFinisher();
        $subject->setFinisherIdentifier('FlashMessage');
        $subject->injectTranslationService($this->get(TranslationService::class));
        $subject->injectFormValueResolver($this->get(FormValueResolver::class));
        $subject->injectFlashMessageService($this->get(FlashMessageService::class));
        $subject->injectExtensionService($this->get(ExtensionService::class));
        $subject->setOptions([
            'messageBody' => 'Thank you, {single-select}',
            'messageTitle' => '{single-select}',
            'messageCode' => 1,
        ]);

        $subject->execute(new FinisherContext($this->buildFormRuntime($request), $request));

        $messages = $this->get(FlashMessageService::class)
            ->getMessageQueueByIdentifier('extbase.flashmessages.tx_form_formframework')
            ->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Thank you, Mister', $messages[0]->getMessage());
        self::assertSame('Mister', $messages[0]->getTitle());
    }

    /**
     * A form definition can configure the WARNING severity. The finisher then
     * adds a flash message with that severity and the configured texts.
     */
    #[Test]
    public function warningSeverityCreatesWarningFlashMessage(): void
    {
        // Given a finisher configured with the WARNING severity
        $request = $this->buildExtbaseRequest();
        $subject = new FlashMessageFinisher();
        $subject->setFinisherIdentifier('FlashMessage');
        $subject->injectTranslationService($this->get(TranslationService::class));
        $subject->injectFormValueResolver($this->get(FormValueResolver::class));
        $subject->injectFlashMessageService($this->get(FlashMessageService::class));
        $subject->injectExtensionService($this->get(ExtensionService::class));
        $subject->setOptions([
            'messageBody' => 'Please check your input',
            'messageTitle' => 'Careful',
            'messageCode' => 1,
            'severity' => ContextualFeedbackSeverity::WARNING,
        ]);

        // When the finisher is executed
        $subject->execute(new FinisherContext($this->buildFormRuntime($request), $request));

        // Then a flash message with severity WARNING is queued
        $messages = $this->get(FlashMessageService::class)
            ->getMessageQueueByIdentifier('extbase.flashmessages.tx_form_formframework')
            ->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Please check your input', $messages[0]->getMessage());
        self::assertSame('Careful', $messages[0]->getTitle());
        self::assertSame(ContextualFeedbackSeverity::WARNING, $messages[0]->getSeverity());
    }

    /**
     * A form definition can configure the NOTICE severity. The finisher then
     * adds a flash message with that severity and the configured texts.
     */
    #[Test]
    public function noticeSeverityCreatesNoticeFlashMessage(): void
    {
        // Given a finisher configured with the NOTICE severity
        $request = $this->buildExtbaseRequest();
        $subject = new FlashMessageFinisher();
        $subject->setFinisherIdentifier('FlashMessage');
        $subject->injectTranslationService($this->get(TranslationService::class));
        $subject->injectFormValueResolver($this->get(FormValueResolver::class));
        $subject->injectFlashMessageService($this->get(FlashMessageService::class));
        $subject->injectExtensionService($this->get(ExtensionService::class));
        $subject->setOptions([
            'messageBody' => 'For your information',
            'messageTitle' => 'Note',
            'messageCode' => 1,
            'severity' => ContextualFeedbackSeverity::NOTICE,
        ]);

        // When the finisher is executed
        $subject->execute(new FinisherContext($this->buildFormRuntime($request), $request));

        // Then a flash message with severity NOTICE is queued
        $messages = $this->get(FlashMessageService::class)
            ->getMessageQueueByIdentifier('extbase.flashmessages.tx_form_formframework')
            ->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('For your information', $messages[0]->getMessage());
        self::assertSame('Note', $messages[0]->getTitle());
        self::assertSame(ContextualFeedbackSeverity::NOTICE, $messages[0]->getSeverity());
    }

    #[Test]
    public function messageBodyDoesNotResolvePropertiesOfTheFormRuntime(): void
    {
        $request = $this->buildExtbaseRequest(['SECRET_VALUE' => 's3cr3t']);
        $message = $this->executeFlashMessageFinisher(
            'Value: {request.serverParams.SECRET_VALUE}',
            $this->buildFormRuntime($request),
            $request
        );
        self::assertSame('Value: {request.serverParams.SECRET_VALUE}', $message);
    }

    #[Test]
    public function messageBodyDoesNotCallNonGetterMethodsOfTheFormRuntime(): void
    {
        $request = $this->buildExtbaseRequest();
        $message = $this->executeFlashMessageFinisher(
            'Value: {render}',
            $this->buildFormRuntime($request),
            $request
        );
        self::assertSame('Value: {render}', $message);
    }

    #[Test]
    public function messageBodyDoesNotCallMethodsOfFormValues(): void
    {
        $request = $this->buildExtbaseRequest();
        $formRuntime = $this->buildFormRuntime($request);
        $formValue = new class {
            public bool $deleted = false;

            public function delete(): bool
            {
                $this->deleted = true;
                return true;
            }
        };
        $formRuntime->getFormState()->setFormValue('upload', $formValue);

        $message = $this->executeFlashMessageFinisher('Value: {upload.delete}|{upload[delete]}', $formRuntime, $request);

        self::assertFalse($formValue->deleted);
        self::assertSame('Value: {upload.delete}|{upload[delete]}', $message);
    }

    #[Test]
    public function messageBodyDoesNotResolveResourceStoragesOfFormValues(): void
    {
        $request = $this->buildExtbaseRequest();
        $formRuntime = $this->buildFormRuntime($request);
        $storage = $this->createMock(ResourceStorage::class);
        $storage->expects($this->never())->method('getRootLevelFolder');
        $formRuntime->getFormState()->setFormValue('upload', new class ($storage) {
            public function __construct(private readonly ResourceStorage $storage) {}

            public function getStorage(): ResourceStorage
            {
                return $this->storage;
            }
        });

        $message = $this->executeFlashMessageFinisher(
            '{upload.storage.rootLevelFolder.name}',
            $formRuntime,
            $request
        );

        self::assertSame('{upload.storage.rootLevelFolder.name}', $message);
    }

    #[Test]
    public function messageBodyResolvesFormValuesAndFinisherVariables(): void
    {
        $request = $this->buildExtbaseRequest();
        $formRuntime = $this->buildFormRuntime($request);
        $formRuntime->getFormState()->setFormValue('checkboxes', ['first', 'second']);
        $formRuntime->getFormState()->setFormValue('object', new class {
            public string $title = 'public property';

            public function getName(): string
            {
                return 'getter';
            }
        });

        $message = $this->executeFlashMessageFinisher(
            '{single-select}|{formState.formValues.single-select}|{checkboxes.1}|{object.name}|{object.title}|{label}|{identifier}|{SaveToDatabase.insertedUids.0}',
            $formRuntime,
            $request,
            static function (FinisherContext $finisherContext): void {
                $finisherContext->getFinisherVariableProvider()->add('SaveToDatabase', 'insertedUids.0', 42);
            }
        );

        self::assertSame('Mister|Mister|second|getter|public property|Test form|test-form|42', $message);
    }

    private function executeFlashMessageFinisher(string $messageBody, FormRuntime $formRuntime, Request $request, ?\Closure $prepareContext = null): string
    {
        $subject = new FlashMessageFinisher();
        $subject->setFinisherIdentifier('FlashMessage');
        $subject->injectTranslationService($this->get(TranslationService::class));
        $subject->injectFormValueResolver($this->get(FormValueResolver::class));
        $subject->injectFlashMessageService($this->get(FlashMessageService::class));
        $subject->injectExtensionService($this->get(ExtensionService::class));
        $subject->setOptions([
            'messageBody' => $messageBody,
            'messageCode' => 1,
        ]);

        $finisherContext = new FinisherContext($formRuntime, $request);
        if ($prepareContext !== null) {
            $prepareContext($finisherContext);
        }
        $subject->execute($finisherContext);

        $messages = $this->get(FlashMessageService::class)
            ->getMessageQueueByIdentifier('extbase.flashmessages.tx_form_formframework')
            ->getAllMessages();
        self::assertCount(1, $messages);
        return $messages[0]->getMessage();
    }

    private function buildExtbaseRequest(array $serverParams = []): Request
    {
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([]);
        $this->get(ExtbaseConfigurationManagerInterface::class)->setRequest(
            new ServerRequest()
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('frontend.typoscript', $frontendTypoScript)
                ->withAttribute('language', new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), []))
        );

        $frontendUser = new FrontendUserAuthentication();
        $frontendUser->initializeUserSessionManager();
        $serverRequest = new ServerRequest(serverParams: $serverParams)
            ->withAttribute('extbase', new ExtbaseRequestParameters())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('frontend.user', $frontendUser)
            ->withAttribute('language', new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), []));
        $GLOBALS['TYPO3_REQUEST'] = $serverRequest;

        return new Request($serverRequest)
            ->withControllerExtensionName('Form')
            ->withPluginName('Formframework');
    }

    private function buildFormRuntime(Request $request): FormRuntime
    {
        $formDefinition = $this->get(ArrayFormFactory::class)->build([
            'type' => 'Form',
            'identifier' => 'test-form',
            'label' => 'Test form',
            'prototypeName' => 'standard',
            'renderables' => [
                [
                    'type' => 'Page',
                    'identifier' => 'page-1',
                    'label' => 'Page 1',
                    'renderables' => [
                        [
                            'type' => 'SingleSelect',
                            'identifier' => 'single-select',
                            'label' => 'Single',
                            'properties' => [
                                'options' => [
                                    'mr' => 'Mister',
                                    'mrs' => 'Missis',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ], null, new ServerRequest());
        $formRuntime = $formDefinition->bind($request);
        $formRuntime->getFormState()->setFormValue('single-select', 'mr');
        return $formRuntime;
    }
}
