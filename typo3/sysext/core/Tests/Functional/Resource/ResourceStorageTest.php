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
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Resource\Driver\DriverInterface;
use TYPO3\CMS\Core\Resource\Driver\LocalDriver;
use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\InaccessibleFolder;
use TYPO3\CMS\Core\Resource\Index\Indexer;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\ResourceStorageInterface;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Validation\ResultException;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResourceStorageTest extends FunctionalTestCase
{
    /**
     * The testing framework replaces the "hash" cache with a NullBackend,
     * the offline state of a storage needs a persisting one.
     */
    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'hash' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        mkdir($this->instancePath . '/resource-storage-test');
        $this->get(CacheManager::class)->getCache('hash')->flush();
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/resource-storage-test', true);
        parent::tearDown();
    }

    #[Test]
    public function addFileFailsIfFileDoesNotExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1319552745);
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $folder = new Folder($subject, 'someName', 'someName');
        $subject->addFile('/some/random/file', $folder);
    }

    #[Test]
    public function getPublicUrlReturnsNullIfStorageIsNotOnline(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $file = new File(
            [
                'identifier' => 'myIdentifier',
                'name' => 'myName',
            ],
            $subject,
        );
        $subject->markAsPermanentlyOffline();
        self::assertNull($subject->getPublicUrl($file));
    }

    #[Test]
    public function markAsTemporaryOfflineDoesNotWriteTheStorageRecord(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage('testing', $this->instancePath . '/resource-storage-test', 'absolute');
        $subject = $storageRepository->findByUid($uid);
        self::assertTrue($subject->isOnline());

        $subject->markAsTemporaryOffline();

        self::assertFalse($subject->isOnline());
        $isOnlineInDatabase = $this->getConnectionPool()
            ->getConnectionForTable('sys_file_storage')
            ->select(['is_online'], 'sys_file_storage', ['uid' => $uid])
            ->fetchOne();
        self::assertSame(1, (int)$isOnlineInDatabase);
    }

    #[Test]
    public function temporaryOfflineStateIsSharedAcrossInstancesUntilCachesAreFlushed(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage('testing', $this->instancePath . '/resource-storage-test', 'absolute');
        $storageRepository->findByUid($uid)->markAsTemporaryOffline();

        $storageRepository->flush();
        self::assertFalse($storageRepository->findByUid($uid)->isOnline());

        $this->get(CacheManager::class)->getCache('hash')->flush();
        $storageRepository->flush();
        self::assertTrue($storageRepository->findByUid($uid)->isOnline());
    }

    #[Test]
    public function temporaryOfflineStateExpiresAfterFiveMinutes(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage('testing', $this->instancePath . '/resource-storage-test', 'absolute');
        $storageRepository->findByUid($uid)->markAsTemporaryOffline();

        $storageRepository->flush();
        self::assertFalse($storageRepository->findByUid($uid)->isOnline());

        $originalExecTime = $GLOBALS['EXEC_TIME'];
        try {
            $GLOBALS['EXEC_TIME'] = $originalExecTime + 299;
            $storageRepository->flush();
            self::assertFalse($storageRepository->findByUid($uid)->isOnline());

            $GLOBALS['EXEC_TIME'] = $originalExecTime + 301;
            $storageRepository->flush();
            self::assertTrue($storageRepository->findByUid($uid)->isOnline());
        } finally {
            $GLOBALS['EXEC_TIME'] = $originalExecTime;
        }
    }

    #[Test]
    public function offlineStateIsNotPersistedInRegistry(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage('testing', $this->instancePath . '/resource-storage-test', 'absolute');
        $storageRepository->findByUid($uid)->markAsTemporaryOffline();

        $registryEntries = $this->getConnectionPool()
            ->getConnectionForTable('sys_registry')
            ->count('*', 'sys_registry', ['entry_namespace' => 'core']);
        self::assertSame(0, $registryEntries);
    }

    /**
     * @return array<string, array{0: 'read'|'write', 1: array<string, bool>, 2: bool}>
     */
    public static function checkFolderPermissionsFilesystemPermissionsDataProvider(): array
    {
        return [
            'read action on readable/writable folder' => [
                'read',
                ['r' => true, 'w' => true],
                true,
            ],
            'read action on unreadable folder' => [
                'read',
                ['r' => false, 'w' => true],
                false,
            ],
            'write action on read-only folder' => [
                'write',
                ['r' => true, 'w' => false],
                false,
            ],
        ];
    }

    /**
     * @param 'read'|'write' $action
     */
    #[DataProvider('checkFolderPermissionsFilesystemPermissionsDataProvider')]
    #[Test]
    public function checkFolderPermissionsRespectsFilesystemPermissions(string $action, array $permissionsFromDriver, bool $expectedResult): void
    {
        $localDriver = $this->getMockBuilder(LocalDriver::class)
            ->setConstructorArgs([['basePath' => $this->instancePath . '/resource-storage-test']])
            ->onlyMethods(['getPermissions'])
            ->getMock();
        $localDriver->method('getPermissions')->willReturn($permissionsFromDriver);
        $mockedResourceFactory = $this->createMock(ResourceFactory::class);
        $mockedFolder = $this->createMock(Folder::class);

        // Let all other checks pass
        $subject = $this->getMockBuilder(ResourceStorage::class)
            ->onlyMethods(['isWritable', 'isBrowsable', 'checkUserActionPermission', 'getResourceFactoryInstance'])
            ->setConstructorArgs([$localDriver, ['uid' => 1], new NoopEventDispatcher()])
            ->getMock();
        $subject->method('isWritable')->willReturn(true);
        $subject->method('isBrowsable')->willReturn(true);
        $subject->method('checkUserActionPermission')->willReturn(true);
        $subject->method('getResourceFactoryInstance')->willReturn($mockedResourceFactory);
        $subject->setDriver($localDriver);
        self::assertSame($expectedResult, $subject->checkFolderActionPermission($action, $mockedFolder));
    }

    #[Test]
    public function checkUserActionPermissionsAlwaysReturnsTrueIfNoUserPermissionsAreSet(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        self::assertTrue($subject->checkUserActionPermission('read', 'folder'));
    }

    #[Test]
    public function checkUserActionPermissionReturnsFalseIfPermissionIsSetToZero(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setUserPermissions(['readFolder' => true, 'writeFile' => true]);
        self::assertTrue($subject->checkUserActionPermission('read', 'folder'));
    }

    /**
     * @return array<string, array{0: array<string, bool>, 1: string, string}>
     */
    public static function checkUserActionPermission_arbitraryPermissionDataProvider(): array
    {
        return [
            'all lower cased' => [
                ['readFolder' => true],
                'read',
                'folder',
            ],
            'all upper case' => [
                ['readFolder' => true],
                'READ',
                'FOLDER',
            ],
            'mixed case' => [
                ['readFolder' => true],
                'ReaD',
                'FoLdEr',
            ],
        ];
    }

    #[DataProvider('checkUserActionPermission_arbitraryPermissionDataProvider')]
    #[Test]
    public function checkUserActionPermissionAcceptsArbitrarilyCasedArguments(array $permissions, string $action, string $type): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setUserPermissions($permissions);
        self::assertTrue($subject->checkUserActionPermission($action, $type));
    }

    #[Test]
    public function userActionIsDisallowedIfPermissionIsSetToFalse(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setEvaluatePermissions(true);
        $subject->setUserPermissions(['readFolder' => false]);
        self::assertFalse($subject->checkUserActionPermission('read', 'folder'));
    }

    #[Test]
    public function userActionIsDisallowedIfPermissionIsNotSet(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setEvaluatePermissions(true);
        $subject->setUserPermissions(['readFolder' => true]);
        self::assertFalse($subject->checkUserActionPermission('write', 'folder'));
    }

    #[Test]
    public function metaDataEditIsNotAllowedWhenWhenNoFileMountsAreSet(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setEvaluatePermissions(true);
        self::assertFalse($subject->checkFileActionPermission('editMeta', new File(['identifier' => '/foo/bar.jpg'], $subject)));
    }

    #[Test]
    public function getEvaluatePermissionsWhenSetFalse(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setEvaluatePermissions(false);
        self::assertFalse($subject->getEvaluatePermissions());
    }

    #[Test]
    public function getEvaluatePermissionsWhenSetTrue(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());
        $subject->setEvaluatePermissions(true);
        self::assertTrue($subject->getEvaluatePermissions());
    }

    #[Test]
    public function getProcessingFolderRestoresPermissionEvaluationWhenFolderCreationFails(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = $this->getMockBuilder(ResourceStorage::class)
            ->onlyMethods(['createFolder'])
            ->setConstructorArgs([$localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher()])
            ->getMock();
        $subject->method('createFolder')->willThrowException(new \InvalidArgumentException());
        $subject->setEvaluatePermissions(true);
        $subject->setUserPermissions(['readFolder' => false]);
        self::assertFalse($subject->checkUserActionPermission('read', 'folder'));

        $subject->getProcessingFolder();

        self::assertFalse($subject->checkUserActionPermission('read', 'folder'));
    }

    #[Test]
    public function getProcessingFolderRestoresPermissionEvaluationOnConfiguredStorageWhenFolderCreationFails(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $configuredStorage = $this->getMockBuilder(ResourceStorage::class)
            ->onlyMethods(['createFolder'])
            ->setConstructorArgs([$localDriver, ['uid' => 2, 'name' => 'configured'], new NoopEventDispatcher()])
            ->getMock();
        $configuredStorage->method('createFolder')->willThrowException(new \InvalidArgumentException());
        $configuredStorage->setEvaluatePermissions(true);
        $configuredStorage->setUserPermissions(['readFolder' => true]);
        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->expects($this->once())->method('findByUid')->with(2)->willReturn($configuredStorage);
        GeneralUtility::addInstance(StorageRepository::class, $storageRepository);
        $subject = new ResourceStorage(
            $localDriver,
            ['uid' => 1, 'name' => 'testing', 'processingfolder' => '2:/_processed_/'],
            new NoopEventDispatcher(),
        );
        self::assertTrue($configuredStorage->getEvaluatePermissions());

        try {
            $subject->getProcessingFolder();
        } catch (\InvalidArgumentException) {
        }

        self::assertTrue($configuredStorage->getEvaluatePermissions());
    }

    #[Test]
    public function getProcessingFolderRestoresPermissionEvaluationWhenNestedFolderCreationFails(): void
    {
        $subject = $this->getAccessibleMock(ResourceStorage::class, null, [], '', false);
        $subject->setEvaluatePermissions(true);
        $file = self::createStub(File::class);
        $file->method('getIdentifier')->willReturn('/file.txt');
        $processingFolder = $this->createMock(Folder::class);
        $processingFolder->method('getSubfolder')->willThrowException(new FolderDoesNotExistException());
        $processingFolder->method('getStorage')->willReturn($subject);
        $processingFolder->method('createFolder')->willThrowException(new \InvalidArgumentException());

        try {
            $subject->_call('getNestedProcessingFolder', $file, $processingFolder);
        } catch (\InvalidArgumentException) {
        }

        self::assertTrue($subject->getEvaluatePermissions());
    }

    #[Test]
    public function deleteFolderThrowsExceptionIfFolderIsNotEmptyAndRecursiveDeleteIsDisabled(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1325952534);
        $folderMock = $this->createMock(Folder::class);
        $mockedDriver = $this->createMock(DriverInterface::class);
        $mockedDriver->expects($this->once())->method('isFolderEmpty')->willReturn(false);
        $subject = $this->getAccessibleMock(ResourceStorage::class, ['checkFolderActionPermission'], [], '', false);
        $subject->method('checkFolderActionPermission')->willReturn(true);
        $subject->_set('driver', $mockedDriver);
        $subject->deleteFolder($folderMock);
    }

    #[Test]
    public function renameFileWillCallRenameFileIfUnsanitizedAndNoChangeInTargetFilename(): void
    {
        $driverMock = $this->getMockBuilder(LocalDriver::class)
            ->onlyMethods(['renameFile', 'sanitizeFileName'])
            ->getMock();
        $driverMock->method('sanitizeFileName')
            ->willReturn('a_b.jpg');
        $driverMock->expects($this->once())
            ->method('renameFile')
            ->with('/a b.jpg', 'a_b.jpg');
        $indexerMock = $this->getMockBuilder(Indexer::class)
            ->onlyMethods(['updateIndexEntryOfRelocatedFile'])
            ->disableOriginalConstructor()
            ->getMock();

        $subject = $this->getMockBuilder(ResourceStorage::class)
            ->onlyMethods(['assureFileRenamePermissions', 'getIndexer'])
            ->setConstructorArgs([$driverMock, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher()])
            ->getMock();
        $subject->method('getIndexer')
            ->willReturn($indexerMock);
        $file = new File(
            [
                'identifier' => '/a b.jpg',
                'name' => 'a b.jpg',
                'size' => 1024,
                'mime_type' => 'image/jpeg',
            ],
            $subject,
        );
        $subject->renameFile($file, 'a b.jpg');
    }

    #[Test]
    public function pathAndNameOfUploadedFileIsResolved(): void
    {
        $localDriver = new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']);
        $subject = new ResourceStorage($localDriver, ['uid' => 1, 'name' => 'testing'], new NoopEventDispatcher());

        // the file is not written to the test file-system
        $uploadedFilePath = $this->instancePath . '/resource-storage-test/source.txt';

        $uploadedFile = new UploadedFile(
            $uploadedFilePath,
            0,
            UPLOAD_ERR_OK,
            "directory//up\x00loaded.txt",
            'text/plain'
        );

        self::assertSame($uploadedFilePath, $subject->getUploadedLocalFilePath($uploadedFile));
        self::assertSame('directory__up_loaded.txt', $subject->getUploadedTargetFileName($uploadedFile));
    }

    #[Test]
    public function moveFileToAnotherStorageRemovesProcessedFilesOfTheSourceStorage(): void
    {
        $sourceStorage = $this->createLocalStorage('source');
        touch($this->instancePath . '/resource-storage-test/source/photo.png');
        $file = $sourceStorage->getFileByIdentifier('/photo.png');
        $processedFilePath = $this->instancePath . '/resource-storage-test/source/_processed_/a/b/csm_photo_0123456789.png';
        GeneralUtility::mkdir_deep(dirname($processedFilePath));
        touch($processedFilePath);
        $this->getConnectionPool()->getConnectionForTable('sys_file_processedfile')->insert(
            'sys_file_processedfile',
            [
                'storage' => $sourceStorage->getUid(),
                'original' => $file->getUid(),
                'identifier' => '/_processed_/a/b/csm_photo_0123456789.png',
                'name' => 'csm_photo_0123456789.png',
                'configuration' => serialize(['width' => '100']),
                'configurationsha1' => sha1(serialize(['width' => '100'])),
                'originalfilesha1' => $file->getSha1(),
                'task_type' => 'Image.CropScaleMask',
                'checksum' => '0123456789',
            ]
        );
        $subject = $this->createLocalStorage('target');

        $subject->moveFile($file, $subject->getRootLevelFolder(false));

        $remainingProcessedFileRecords = $this->getConnectionPool()
            ->getConnectionForTable('sys_file_processedfile')
            ->count('*', 'sys_file_processedfile', ['original' => $file->getUid()]);
        self::assertSame(0, $remainingProcessedFileRecords);
        self::assertFileDoesNotExist($processedFilePath);
    }

    public static function moveAndCopyFileOperationsDataProvider(): \Generator
    {
        yield 'move' => ['moveFile'];
        yield 'copy' => ['copyFile'];
    }

    #[DataProvider('moveAndCopyFileOperationsDataProvider')]
    #[Test]
    public function moveOrCopyFileThrowsIfNewFileExtensionDoesNotMatchMimeType(string $operation): void
    {
        $subject = $this->createLocalStorage('documents');
        mkdir($this->instancePath . '/resource-storage-test/documents/sub');
        $file = $this->createFileInStorage($subject, 'note.txt', 'Plain text content');

        $this->expectException(ResultException::class);
        $this->expectExceptionCode(1747230949);

        $subject->$operation($file, $subject->getFolder('/sub/'), 'note.png');
    }

    public static function moveOrCopyFileKeepingItsFileExtensionDataProvider(): \Generator
    {
        foreach (['moveFile', 'copyFile'] as $operation) {
            yield $operation . ' keeping the file name' => [$operation, null, 'legacy.png'];
            yield $operation . ' with new file name' => [$operation, 'renamed.png', 'renamed.png'];
            yield $operation . ' with differently cased file extension' => [$operation, 'renamed.PNG', 'renamed.PNG'];
        }
    }

    /**
     * Files stored before the consistency check was introduced must stay manageable.
     */
    #[DataProvider('moveOrCopyFileKeepingItsFileExtensionDataProvider')]
    #[Test]
    public function moveOrCopyFileKeepingItsFileExtensionIsPossibleIfFileExtensionDoesNotMatchMimeType(
        string $operation,
        ?string $targetFileName,
        string $expectedFileName,
    ): void {
        $subject = $this->createLocalStorage('documents');
        mkdir($this->instancePath . '/resource-storage-test/documents/sub');
        $file = $this->createFileInStorage($subject, 'legacy.png', 'Plain text content');

        $result = $subject->$operation($file, $subject->getFolder('/sub/'), $targetFileName);

        self::assertSame($expectedFileName, $result->getName());
    }

    private function createLocalStorage(string $name): ResourceStorage
    {
        $basePath = $this->instancePath . '/resource-storage-test/' . $name;
        mkdir($basePath);
        $storageRepository = $this->get(StorageRepository::class);
        $uid = $storageRepository->createLocalStorage($name, $basePath, 'absolute');
        $storageRepository->flush();
        return $storageRepository->findByUid($uid);
    }

    private function createFileInStorage(ResourceStorage $storage, string $fileName, string $content = ''): File
    {
        file_put_contents($storage->getConfiguration()['basePath'] . $fileName, $content);
        return $storage->getFileByIdentifier('/' . $fileName);
    }

    #[Test]
    public function getProcessingFolderReturnsFolderCreatedByAParallelRequest(): void
    {
        mkdir($this->instancePath . '/resource-storage-test/_processed_');
        $subject = new ResourceStorage(
            $this->createDriverReportingTheProcessingFolderAsMissingOnce($this->instancePath . '/resource-storage-test'),
            ['uid' => 1, 'name' => 'testing', 'is_writable' => true, 'is_browsable' => true, 'is_online' => true],
            new NoopEventDispatcher()
        );

        $processingFolder = $subject->getProcessingFolder();

        self::assertNotInstanceOf(InaccessibleFolder::class, $processingFolder);
        self::assertSame('/_processed_/', $processingFolder->getIdentifier());
    }

    #[Test]
    public function getProcessingFolderReturnsFolderOfAnotherStorageCreatedByAParallelRequest(): void
    {
        mkdir($this->instancePath . '/resource-storage-test/processing');
        mkdir($this->instancePath . '/resource-storage-test/processing/_processed_');
        $processingStorage = new ResourceStorage(
            $this->createDriverReportingTheProcessingFolderAsMissingOnce($this->instancePath . '/resource-storage-test/processing'),
            ['uid' => 2, 'name' => 'processing', 'is_writable' => true, 'is_browsable' => true, 'is_online' => true],
            new NoopEventDispatcher()
        );
        $storageRepository = $this->createMock(StorageRepository::class);
        $storageRepository->method('findByUid')->willReturn($processingStorage);
        GeneralUtility::addInstance(StorageRepository::class, $storageRepository);
        $subject = new ResourceStorage(
            new LocalDriver(['basePath' => $this->instancePath . '/resource-storage-test']),
            ['uid' => 1, 'name' => 'testing', 'is_writable' => true, 'is_browsable' => true, 'is_online' => true, 'processingfolder' => '2:/_processed_/'],
            new NoopEventDispatcher()
        );

        $processingFolder = $subject->getProcessingFolder();

        self::assertNotInstanceOf(InaccessibleFolder::class, $processingFolder);
        self::assertSame('/_processed_/', $processingFolder->getIdentifier());
        self::assertSame(2, $processingFolder->getStorage()->getUid());
    }

    /**
     * The returned driver reports the processing folder as missing on the very first check only,
     * which mimics a parallel request creating that folder right after the check.
     */
    private function createDriverReportingTheProcessingFolderAsMissingOnce(string $basePath): LocalDriver
    {
        return new class (['basePath' => $basePath]) extends LocalDriver {
            private bool $processingFolderReportedAsMissing = false;

            public function folderExists(string $folderIdentifier): bool
            {
                if (!$this->processingFolderReportedAsMissing
                    && trim($folderIdentifier, '/') === ResourceStorageInterface::DEFAULT_ProcessingFolder
                ) {
                    $this->processingFolderReportedAsMissing = true;
                    return false;
                }
                return parent::folderExists($folderIdentifier);
            }
        };
    }
}
