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

namespace TYPO3\CMS\Filelist\Tests\Functional\ContextMenu\ItemProviders;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\ContextMenu\ContextMenu;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filelist'];

    /**
     * @var array<string, non-empty-string>
     */
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/filelist/Tests/Functional/Fixtures/textfile.txt' => 'fileadmin/textfile.txt',
        'typo3/sysext/filelist/Tests/Functional/Fixtures/ContextMenu/keep.txt' => 'fileadmin/user_upload/foo/keep.txt',
        'typo3/sysext/filelist/Tests/Functional/Fixtures/ContextMenu/file-storages.yaml' => 'typo3conf/system/file-storages.yaml',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_recycler_', true);
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/folder-one', true);
        parent::tearDown();
    }

    public static function deleteItemSeverityDataProvider(): \Generator
    {
        yield 'file without recycler folder' => [[], '1:/textfile.txt', ContextualFeedbackSeverity::ERROR];
        yield 'file with recycler folder' => [['_recycler_'], '1:/textfile.txt', ContextualFeedbackSeverity::WARNING];
        yield 'folder without recycler folder' => [['folder-one'], '1:/folder-one/', ContextualFeedbackSeverity::ERROR];
        yield 'folder with recycler folder' => [['_recycler_', 'folder-one'], '1:/folder-one/', ContextualFeedbackSeverity::WARNING];
        yield 'recycler folder itself' => [['_recycler_'], '1:/_recycler_/', ContextualFeedbackSeverity::ERROR];
    }

    #[DataProvider('deleteItemSeverityDataProvider')]
    #[Test]
    public function deleteItemSeverityDependsOnRecyclerFolder(array $folders, string $identifier, ContextualFeedbackSeverity $expected): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        foreach ($folders as $folder) {
            $storage->createFolder($folder);
        }

        $items = $this->get(ContextMenu::class)->getItems('sys_file', $identifier);

        self::assertSame($expected->value, $items['delete']['additionalAttributes']['data-severity']);
    }

    #[Test]
    public function deleteItemSeverityForFileInsideRecyclerFolderIsError(): void
    {
        $storage = $this->get(StorageRepository::class)->findByUid(1);
        $recycler = $storage->createFolder('_recycler_');
        $storage->copyFile($storage->getFile('/textfile.txt'), $recycler);

        $items = $this->get(ContextMenu::class)->getItems('sys_file', '1:/_recycler_/textfile.txt');

        self::assertSame(ContextualFeedbackSeverity::ERROR->value, $items['delete']['additionalAttributes']['data-severity']);
    }

    #[Test]
    public function fileMountRootOffersContextMenu(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/ContextMenu/FileMountEditor.csv');
        $backendUser = $this->setUpBackendUser(5);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $items = $this->get(ContextMenu::class)->getItems('sys_filemount', '1:/user_upload/foo/');

        self::assertArrayHasKey('info', $items);
        self::assertArrayHasKey('new', $items);
    }
}
