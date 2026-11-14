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

namespace TYPO3\CMS\Filelist\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Filelist\Controller\FileListController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileListControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filelist'];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_with_file_mount.csv');
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/grand-parent', true);
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/sibling', true);
        parent::tearDown();
    }

    public static function requestedResourceIsResolvedToClosestExistingFolderDataProvider(): \Generator
    {
        yield 'missing folder shows closest existing parent folder' => [
            'backendUserUid' => 1,
            'requestedIdentifier' => '1:/grand-parent/parent/nested/',
            'expectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/"',
                // Bookmark arguments point to the displayed folder
                '&quot;id&quot;:&quot;1:\/grand-parent\/&quot;',
            ],
            'unexpectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/parent/nested/"',
                '&quot;id&quot;:&quot;1:\/grand-parent\/parent\/nested\/&quot;',
                'You have no access to the folder',
            ],
        ];
        yield 'file shows its parent folder' => [
            'backendUserUid' => 1,
            'requestedIdentifier' => '1:/grand-parent/file.txt',
            'expectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/"',
                '&quot;id&quot;:&quot;1:\/grand-parent\/&quot;',
            ],
            'unexpectedFragments' => [
                'You have no access to the folder',
            ],
        ];
        yield 'missing folder within file mount shows closest existing parent folder' => [
            'backendUserUid' => 5,
            'requestedIdentifier' => '1:/grand-parent/parent/nested/',
            'expectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/"',
            ],
            'unexpectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/parent/nested/"',
                'You have no access to the folder',
            ],
        ];
        yield 'missing folder outside of sibling file mount does not expose closest existing parent folder' => [
            'backendUserUid' => 6,
            'requestedIdentifier' => '1:/grand-parent/parent/nested/',
            'expectedFragments' => [
                'You have no access to the folder "1:/grand-parent/parent/nested/".',
            ],
            'unexpectedFragments' => [
                'data-filelist-current-identifier="1:/grand-parent/"',
            ],
        ];
    }

    #[DataProvider('requestedResourceIsResolvedToClosestExistingFolderDataProvider')]
    #[Test]
    public function requestedResourceIsResolvedToClosestExistingFolder(
        int $backendUserUid,
        string $requestedIdentifier,
        array $expectedFragments,
        array $unexpectedFragments
    ): void {
        $storageRepository = $this->get(StorageRepository::class);
        $storage = $storageRepository->findByUid(1);
        $grandParentFolder = $storage->createFolder('grand-parent');
        $grandParentFolder->createFile('file.txt');
        $parentFolder = $grandParentFolder->createFolder('parent');
        $parentFolder->createFolder('nested');
        $parentFolder->delete();
        $storage->createFolder('sibling');

        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $module = $this->get(ModuleProvider::class)->getModule('media_management', $backendUser);
        $request = (new ServerRequest('https://example.com/typo3/module/media/management'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/media/management', [
                'packageName' => 'typo3/cms-filelist',
                '_identifier' => 'media_management',
            ]))
            ->withAttribute('module', $module)
            ->withAttribute('moduleData', ModuleData::createFromModule($module, []))
            ->withQueryParams(['id' => $requestedIdentifier]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        // Storages are re-initialized with the permissions and file mounts of the current backend user
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $storageRepository->flush();

        $response = $this->get(FileListController::class)->handleRequest($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        foreach ($expectedFragments as $expectedFragment) {
            self::assertStringContainsString($expectedFragment, $body);
        }
        foreach ($unexpectedFragments as $unexpectedFragment) {
            self::assertStringNotContainsString($unexpectedFragment, $body);
        }
    }
}
