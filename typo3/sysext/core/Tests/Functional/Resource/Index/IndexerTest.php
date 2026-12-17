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

namespace TYPO3\CMS\Core\Tests\Functional\Resource\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Configuration\FileStorageConfigurationWriter;
use TYPO3\CMS\Core\Resource\Index\Indexer;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class IndexerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_metadata_extraction'];

    private string $basePath;
    private ResourceStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = $this->instancePath . '/indexer-test';
        mkdir($this->basePath);
        $storageRepository = $this->get(StorageRepository::class);
        $this->storage = $storageRepository->findByUid($storageRepository->addLocalStorage('indexer-test', $this->basePath));
        $this->storage->setEvaluatePermissions(false);
    }

    protected function tearDown(): void
    {
        @unlink(Environment::getConfigPath() . '/system/file-storages.yaml');
        GeneralUtility::rmdir($this->basePath, true);
        parent::tearDown();
    }

    #[Test]
    public function processChangesInStoragesIndexesNewFiles(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'a');
        mkdir($this->basePath . '/sub');
        file_put_contents($this->basePath . '/sub/b.txt', 'bb');

        $this->runIndexer();

        $records = $this->getFileRecordsByIdentifier();
        self::assertSame(['/a.txt', '/sub/b.txt'], array_keys($records));
        self::assertSame(1, (int)$records['/a.txt']['size']);
        self::assertSame(2, (int)$records['/sub/b.txt']['size']);
        self::assertSame(0, (int)$records['/a.txt']['missing']);
    }

    #[Test]
    public function processChangesInStoragesUpdatesFilesWithChangedModificationTime(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'a');
        touch($this->basePath . '/a.txt', time() - 100);
        $this->runIndexer();
        $uid = (int)$this->getFileRecordsByIdentifier()['/a.txt']['uid'];

        file_put_contents($this->basePath . '/a.txt', 'changed');
        touch($this->basePath . '/a.txt', time());
        $this->runIndexer();

        $record = $this->getFileRecordsByIdentifier()['/a.txt'];
        self::assertSame($uid, (int)$record['uid']);
        self::assertSame(7, (int)$record['size']);
        self::assertSame(sha1('changed'), $record['sha1']);
    }

    #[Test]
    public function processChangesInStoragesMarksDeletedFilesAsMissing(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'a');
        file_put_contents($this->basePath . '/b.txt', 'b');
        $this->runIndexer();

        unlink($this->basePath . '/a.txt');
        $this->runIndexer();

        $records = $this->getFileRecordsByIdentifier();
        self::assertSame(1, (int)$records['/a.txt']['missing']);
        self::assertSame(0, (int)$records['/b.txt']['missing']);
    }

    #[Test]
    public function processChangesInStoragesUnmarksReappearingFilesAsMissing(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'a');
        $this->runIndexer();
        unlink($this->basePath . '/a.txt');
        $this->runIndexer();

        file_put_contents($this->basePath . '/a.txt', 'a');
        $this->runIndexer();

        self::assertSame(0, (int)$this->getFileRecordsByIdentifier()['/a.txt']['missing']);
    }

    #[Test]
    public function processChangesInStoragesKeepsRecordOfMovedFile(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'moved content');
        $this->runIndexer();
        $uid = (int)$this->getFileRecordsByIdentifier()['/a.txt']['uid'];

        mkdir($this->basePath . '/sub');
        rename($this->basePath . '/a.txt', $this->basePath . '/sub/a.txt');
        $this->runIndexer();

        $records = $this->getFileRecordsByIdentifier();
        self::assertSame(['/sub/a.txt'], array_keys($records));
        self::assertSame($uid, (int)$records['/sub/a.txt']['uid']);
        self::assertSame(0, (int)$records['/sub/a.txt']['missing']);
    }

    #[Test]
    public function processChangesInStoragesKeepsEditedMetaDataOfMovedFile(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'moved content');
        $this->runIndexer();
        $uid = (int)$this->getFileRecordsByIdentifier()['/a.txt']['uid'];
        $metaDataConnection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata');
        self::assertSame('aStaticTitle', $metaDataConnection->select(['title'], 'sys_file_metadata', ['file' => $uid])->fetchOne());
        $metaDataConnection->update('sys_file_metadata', ['title' => 'Edited title'], ['file' => $uid]);

        mkdir($this->basePath . '/sub');
        rename($this->basePath . '/a.txt', $this->basePath . '/sub/a.txt');
        $this->runIndexer();

        self::assertSame('Edited title', $metaDataConnection->select(['title'], 'sys_file_metadata', ['file' => $uid])->fetchOne());
    }

    #[Test]
    public function processChangesInStoragesDoesNotTouchRecordsOfOtherStorages(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file');
        $connection->insert('sys_file', [
            'storage' => $this->storage->getUid() + 1,
            'identifier' => '/a.txt',
            'identifier_hash' => sha1('/a.txt'),
            'missing' => 0,
        ]);
        file_put_contents($this->basePath . '/b.txt', 'b');

        $this->runIndexer();

        $missing = $connection->select(['missing'], 'sys_file', ['storage' => $this->storage->getUid() + 1])->fetchOne();
        self::assertSame(0, (int)$missing);
    }

    #[Test]
    public function processChangesInStoragesKeepsEditedMetaDataOfTouchedFile(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'content');
        touch($this->basePath . '/a.txt', time() - 100);
        $this->runIndexer();
        $uid = (int)$this->getFileRecordsByIdentifier()['/a.txt']['uid'];
        $metaDataConnection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata');
        $metaDataConnection->update('sys_file_metadata', ['title' => 'Edited title'], ['file' => $uid]);

        touch($this->basePath . '/a.txt', time());
        $this->runIndexer();

        self::assertSame('Edited title', $metaDataConnection->select(['title'], 'sys_file_metadata', ['file' => $uid])->fetchOne());
    }

    #[Test]
    public function processChangesInStoragesPrefersRecordWithSameFileNameForMovedFile(): void
    {
        mkdir($this->basePath . '/one');
        mkdir($this->basePath . '/two');
        file_put_contents($this->basePath . '/one/a.txt', 'same content');
        file_put_contents($this->basePath . '/two/b.txt', 'same content');
        $this->runIndexer();
        $uidOfB = (int)$this->getFileRecordsByIdentifier()['/two/b.txt']['uid'];

        unlink($this->basePath . '/one/a.txt');
        mkdir($this->basePath . '/three');
        rename($this->basePath . '/two/b.txt', $this->basePath . '/three/b.txt');
        $this->runIndexer();

        $records = $this->getFileRecordsByIdentifier();
        self::assertSame($uidOfB, (int)$records['/three/b.txt']['uid']);
        self::assertSame(1, (int)$records['/one/a.txt']['missing']);
    }

    #[Test]
    public function processChangesInStoragesDoesNotTakeOverRecordOfOtherStorageWithSameContent(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file');
        $connection->insert('sys_file', [
            'storage' => $this->storage->getUid() + 1,
            'identifier' => '/elsewhere.txt',
            'identifier_hash' => sha1('/elsewhere.txt'),
            'sha1' => sha1('content'),
            'missing' => 0,
        ]);
        $otherUid = (int)$connection->lastInsertId();
        file_put_contents($this->basePath . '/a.txt', 'content');

        $this->runIndexer();

        self::assertNotSame($otherUid, (int)$this->getFileRecordsByIdentifier()['/a.txt']['uid']);
        $otherRecord = $connection->select(['storage', 'identifier'], 'sys_file', ['uid' => $otherUid])->fetchAssociative();
        self::assertSame($this->storage->getUid() + 1, (int)$otherRecord['storage']);
        self::assertSame('/elsewhere.txt', $otherRecord['identifier']);
    }

    #[Test]
    public function runMetaDataExtractionProcessesNewFileWithoutAutoExtraction(): void
    {
        $this->disableAutoExtraction();
        file_put_contents($this->basePath . '/a.txt', 'some text');
        $this->runIndexer();
        self::assertNull($this->getMetaDataTitle('/a.txt'));

        $this->runMetaDataExtraction();

        self::assertNotEmpty($this->getMetaDataTitle('/a.txt'));
    }

    #[Test]
    public function runMetaDataExtractionProcessesChangedFileWithoutAutoExtraction(): void
    {
        $this->disableAutoExtraction();
        $this->createFileWithEditedMetaData();
        file_put_contents($this->basePath . '/a.txt', 'changed');
        $this->runIndexer();

        $this->runMetaDataExtraction();

        self::assertNotSame('edited', $this->getMetaDataTitle('/a.txt'));
    }

    #[Test]
    public function runMetaDataExtractionKeepsEditedMetaDataOfRenamedFileWithoutAutoExtraction(): void
    {
        $this->disableAutoExtraction();
        $this->createFileWithEditedMetaData();
        $this->storage->renameFile($this->storage->getFile('/a.txt'), 'b.txt');

        $this->runMetaDataExtraction();

        self::assertSame('edited', $this->getMetaDataTitle('/b.txt'));
    }

    #[Test]
    public function runMetaDataExtractionProcessesFileRenamedBeforeItsFirstExtraction(): void
    {
        $this->disableAutoExtraction();
        file_put_contents($this->basePath . '/a.txt', 'some text');
        $this->runIndexer();
        $this->storage->renameFile($this->storage->getFile('/a.txt'), 'b.txt');

        $this->runMetaDataExtraction();

        self::assertNotEmpty($this->getMetaDataTitle('/b.txt'));
    }

    #[Test]
    public function runMetaDataExtractionKeepsEditedMetaDataOfAutoExtractedFile(): void
    {
        $this->createFileWithEditedMetaData();

        $this->runMetaDataExtraction();

        self::assertSame('edited', $this->getMetaDataTitle('/a.txt'));
    }

    private function disableAutoExtraction(): void
    {
        $uid = $this->storage->getUid();
        $this->get(FileStorageConfigurationWriter::class)->apply([
            $uid => [
                'name' => 'indexer-test',
                'driver' => 'Local',
                'autoExtractMetadata' => false,
                'configuration' => ['basePath' => substr($this->basePath, strlen(Environment::getProjectPath()) + 1)],
            ],
        ]);
        $storageRepository = $this->get(StorageRepository::class);
        $storageRepository->flush();
        $this->storage = $storageRepository->findByUid($uid);
        $this->storage->setEvaluatePermissions(false);
        self::assertFalse($this->storage->autoExtractMetadataEnabled());
    }

    private function createFileWithEditedMetaData(): void
    {
        file_put_contents($this->basePath . '/a.txt', 'some text');
        touch($this->basePath . '/a.txt', time() - 100);
        $this->runIndexer();
        $this->runMetaDataExtraction();
        $file = $this->storage->getFile('/a.txt');
        $file->getMetaData()->add(['title' => 'edited'])->save();
        // Timestamps have a resolution of one second, so the file must have been indexed in the past
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_file')
            ->update('sys_file', ['tstamp' => time() - 100, 'last_indexed' => time() - 100], ['uid' => $file->getUid()]);
    }

    private function runMetaDataExtraction(): void
    {
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        new Indexer($this->storage)->runMetaDataExtraction();
    }

    private function getMetaDataTitle(string $identifier): ?string
    {
        $uid = (int)$this->getFileRecordsByIdentifier()[$identifier]['uid'];
        return $this->get(ConnectionPool::class)->getConnectionForTable('sys_file_metadata')
            ->select(['title'], 'sys_file_metadata', ['file' => $uid])
            ->fetchOne();
    }

    private function runIndexer(): void
    {
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        new Indexer($this->storage)->processChangesInStorages();
    }

    private function getFileRecordsByIdentifier(): array
    {
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('sys_file')
            ->select(['*'], 'sys_file', ['storage' => $this->storage->getUid()], [], ['identifier' => 'ASC'])
            ->fetchAllAssociative();
        return array_column($rows, null, 'identifier');
    }
}
