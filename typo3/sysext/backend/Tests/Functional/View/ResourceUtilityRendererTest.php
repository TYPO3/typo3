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

namespace TYPO3\CMS\Backend\Tests\Functional\View;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Tree\View\LinkParameterProviderInterface;
use TYPO3\CMS\Backend\View\ResourceUtilityRenderer;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResourceUtilityRendererTest extends FunctionalTestCase
{
    protected array $additionalFoldersToCreate = [
        '/resource-utility-renderer-test',
    ];

    private ResourceUtilityRenderer $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->subject = new ResourceUtilityRenderer(new class implements LinkParameterProviderInterface {
            public function getUrlParameters(array $values): array
            {
                return $values;
            }
        });
    }

    #[Test]
    public function uploadFormOffersOverwritingExistingFilesWithReplacePermission(): void
    {
        $result = $this->subject->uploadForm($this->createRequest(), $this->createFolderInStorage());

        self::assertStringContainsString('name="overwriteExistingFiles"', $result);
    }

    #[Test]
    public function uploadFormOmitsOverwritingExistingFilesWithoutReplacePermission(): void
    {
        $folder = $this->createFolderInStorage();
        $storage = $folder->getStorage();
        $storage->setEvaluatePermissions(true);
        $storage->addFileMount('/');
        $storage->setUserPermissions(['readFolder' => true, 'writeFolder' => true, 'addFile' => true, 'readFile' => true, 'writeFile' => true]);

        $result = $this->subject->uploadForm($this->createRequest(), $folder);

        self::assertStringContainsString('name="upload_0[]"', $result);
        self::assertStringNotContainsString('name="overwriteExistingFiles"', $result);
    }

    private function createRequest(): ServerRequestInterface
    {
        return (new ServerRequest())->withAttribute('route', new Route('/file/commit', ['_identifier' => 'tce_file']));
    }

    private function createFolderInStorage(): Folder
    {
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage('storage', 'resource-utility-renderer-test', 'relative');
        return $storageRepository->findByUid($uid)->getRootLevelFolder();
    }
}
