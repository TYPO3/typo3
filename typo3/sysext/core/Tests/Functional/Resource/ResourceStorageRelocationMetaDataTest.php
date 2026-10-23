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

namespace TYPO3\CMS\Core\Tests\Functional\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\Indexer;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResourceStorageRelocationMetaDataTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_metadata_extraction'];

    private string $storagePath;
    private ResourceStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storagePath = $this->instancePath . '/resource-storage-relocation-test';
        mkdir($this->storagePath . '/source', 0777, true);
        mkdir($this->storagePath . '/target');
        $storageRepository = $this->get(StorageRepository::class);
        $this->storage = $storageRepository->findByUid($storageRepository->createLocalStorage('relocation-test', $this->storagePath, 'absolute'));
        $this->storage->setEvaluatePermissions(false);
    }

    protected function tearDown(): void
    {
        @unlink(Environment::getConfigPath() . '/system/file-storages.yaml');
        GeneralUtility::rmdir($this->storagePath, true);
        GeneralUtility::rmdir($this->instancePath . '/resource-storage-relocation-test-target', true);
        parent::tearDown();
    }

    public static function relocationDataProvider(): array
    {
        return [
            'move file' => [
                static fn(ResourceStorage $storage, File $file) => $storage->moveFile($file, $storage->getFolder('/target/')),
            ],
            'rename file' => [
                static fn(ResourceStorage $storage, File $file) => $storage->renameFile($file, 'renamed.' . $file->getExtension()),
            ],
            'move folder' => [
                static fn(ResourceStorage $storage, File $file) => $storage->moveFolder($storage->getFolder('/source/'), $storage->getFolder('/target/')),
            ],
            'rename folder' => [
                static fn(ResourceStorage $storage, File $file) => $storage->renameFolder($storage->getFolder('/source/'), 'renamed'),
            ],
        ];
    }

    #[Test]
    #[DataProvider('relocationDataProvider')]
    public function relocatingFileKeepsEditedMetaData(\Closure $relocate): void
    {
        file_put_contents($this->storagePath . '/source/file.txt', 'content');
        $file = $this->storage->getFileInFolder('file.txt', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        self::assertSame('aStaticTitle', $this->getMetaDataTitle($file->getUid()));
        $file->getMetaData()->add(['title' => 'Edited title'])->save();

        $relocate($this->storage, $file);

        self::assertSame('Edited title', $this->getMetaDataTitle($file->getUid()));
    }

    #[Test]
    #[DataProvider('relocationDataProvider')]
    public function relocatingImageFillsMissingDimensions(\Closure $relocate): void
    {
        copy(__DIR__ . '/../Imaging/Fixtures/file.png', $this->storagePath . '/source/file.png');
        $file = $this->storage->getFileInFolder('file.png', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->add(['title' => 'Edited title', 'width' => 0, 'height' => 0])->save();

        $relocate($this->storage, $file);

        $metaData = $this->getMetaDataRecord($file->getUid());
        self::assertSame('Edited title', $metaData['title']);
        self::assertSame(200, (int)$metaData['width']);
        self::assertSame(85, (int)$metaData['height']);
        self::assertSame('Edited title', $file->getMetaData()['title']);
        self::assertSame(200, (int)$file->getMetaData()['width']);
        self::assertSame(85, (int)$file->getMetaData()['height']);
    }

    #[Test]
    #[DataProvider('relocationDataProvider')]
    public function relocatingFileCreatesMissingMetaDataRecord(\Closure $relocate): void
    {
        file_put_contents($this->storagePath . '/source/file.txt', 'content');
        $file = $this->storage->getFileInFolder('file.txt', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata')
            ->delete('sys_file_metadata', ['file' => $file->getUid()]);

        $relocate($this->storage, $file);

        self::assertSame('aStaticTitle', $this->getMetaDataTitle($file->getUid()));
        self::assertSame((int)$this->getMetaDataRecord($file->getUid())['uid'], (int)$file->getMetaData()['uid']);
    }

    #[Test]
    #[DataProvider('relocationDataProvider')]
    public function savingFileObjectAfterRelocationKeepsFilledDimensions(\Closure $relocate): void
    {
        copy(__DIR__ . '/../Imaging/Fixtures/file.png', $this->storagePath . '/source/file.png');
        $file = $this->storage->getFileInFolder('file.png', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->add(['width' => 0, 'height' => 0])->save();

        $relocate($this->storage, $file);

        self::assertSame(200, (int)$file->getProperty('width'));
        self::assertSame(85, (int)$file->getProperty('height'));
        $file->getMetaData()->add(['title' => 'Edited title'])->save();
        $metaData = $this->getMetaDataRecord($file->getUid());
        self::assertSame('Edited title', $metaData['title']);
        self::assertSame(200, (int)$metaData['width']);
        self::assertSame(85, (int)$metaData['height']);
    }

    #[Test]
    public function relocatingFileKeepsUnsavedMetaDataOfFileObject(): void
    {
        copy(__DIR__ . '/../Imaging/Fixtures/file.png', $this->storagePath . '/source/file.png');
        $file = $this->storage->getFileInFolder('file.png', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->add(['width' => 0, 'height' => 0])->save();
        $file->getMetaData()->add(['title' => 'Unsaved title']);

        $this->storage->moveFile($file, $this->storage->getFolder('/target/'));

        self::assertSame('Unsaved title', $file->getProperty('title'));
        self::assertSame(200, (int)$file->getProperty('width'));
    }

    #[Test]
    public function fileObjectProvidesMetaDataOfRecordCreatedOnRelocation(): void
    {
        file_put_contents($this->storagePath . '/source/file.txt', 'content');
        $file = $this->storage->getFileInFolder('file.txt', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->remove();

        $this->storage->moveFile($file, $this->storage->getFolder('/target/'));

        self::assertSame('aStaticTitle', $file->getProperty('title'));
    }

    #[Test]
    public function updateIndexEntryExtractsMetaDataAgainAndPreservesCreationDateOnRequest(): void
    {
        file_put_contents($this->storagePath . '/source/file.txt', 'content');
        $file = $this->storage->getFileInFolder('file.txt', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->add(['title' => 'Edited title'])->save();
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file');
        $connection->update('sys_file', ['creation_date' => 1000], ['uid' => $file->getUid()]);
        $file = new File($connection->select(['*'], 'sys_file', ['uid' => $file->getUid()])->fetchAssociative(), $this->storage);

        $indexer = new Indexer($this->storage);
        $indexer->updateIndexEntry($file, true);

        self::assertSame(1000, (int)$connection->select(['creation_date'], 'sys_file', ['uid' => $file->getUid()])->fetchOne());
        self::assertSame('aStaticTitle', $this->getMetaDataTitle($file->getUid()));
    }

    #[Test]
    public function movingFileToOtherStorageKeepsEditedMetaDataAndFillsMissingMetaData(): void
    {
        $targetStorage = $this->createTargetStorage();
        copy(__DIR__ . '/../Imaging/Fixtures/file.png', $this->storagePath . '/source/file.png');
        $file = $this->storage->getFileInFolder('file.png', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $file->getMetaData()->add(['title' => 'Edited title', 'width' => 0, 'height' => 0])->save();

        $targetStorage->moveFile($file, $targetStorage->getRootLevelFolder());

        $metaData = $this->getMetaDataRecord($file->getUid());
        self::assertSame('Edited title', $metaData['title']);
        self::assertSame(200, (int)$metaData['width']);
        self::assertSame(85, (int)$metaData['height']);
        self::assertSame(200, (int)$file->getMetaData()['width']);
        self::assertSame(85, (int)$file->getMetaData()['height']);
    }

    #[Test]
    public function movingFileToOtherStorageInWorkspaceFillsMissingMetaDataOfLiveRecord(): void
    {
        $targetStorage = $this->createTargetStorage();
        copy(__DIR__ . '/../Imaging/Fixtures/file.png', $this->storagePath . '/source/file.png');
        $file = $this->storage->getFileInFolder('file.png', $this->storage->getFolder('/source/'));
        self::assertInstanceOf(File::class, $file);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata');
        $connection->update('sys_file_metadata', ['width' => 0, 'height' => 0], ['file' => $file->getUid()]);
        $liveRecord = $this->getMetaDataRecord($file->getUid());
        $connection->insert('sys_file_metadata', [
            'file' => $file->getUid(),
            'width' => 1,
            'height' => 1,
            't3ver_oid' => (int)$liveRecord['uid'],
            't3ver_wsid' => 1,
        ]);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $fileRecord = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file')
            ->select(['*'], 'sys_file', ['uid' => $file->getUid()])->fetchAssociative();
        $file = new File($fileRecord, $this->storage);

        $targetStorage->moveFile($file, $targetStorage->getRootLevelFolder());

        $liveRecord = $connection->select(['width', 'height'], 'sys_file_metadata', ['uid' => (int)$liveRecord['uid']])->fetchAssociative();
        self::assertSame(200, (int)$liveRecord['width']);
        self::assertSame(85, (int)$liveRecord['height']);
    }

    private function createTargetStorage(): ResourceStorage
    {
        $targetStoragePath = $this->instancePath . '/resource-storage-relocation-test-target';
        mkdir($targetStoragePath);
        $storageRepository = $this->get(StorageRepository::class);
        $targetStorage = $storageRepository->findByUid($storageRepository->createLocalStorage('relocation-test-target', $targetStoragePath, 'absolute'));
        $targetStorage->setEvaluatePermissions(false);
        return $targetStorage;
    }

    private function getMetaDataRecord(int $fileUid): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata')
            ->select(['*'], 'sys_file_metadata', ['file' => $fileUid, 't3ver_wsid' => 0])
            ->fetchAssociative();
    }

    private function getMetaDataTitle(int $fileUid): string
    {
        return (string)$this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata')
            ->select(['title'], 'sys_file_metadata', ['file' => $fileUid])
            ->fetchOne();
    }
}
