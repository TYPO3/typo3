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

namespace TYPO3\CMS\Core\Tests\Functional\Utility\File;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\Configuration\FileStorageConfiguration;
use TYPO3\CMS\Core\Resource\Configuration\FileStorageConfigurationWriter;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\File\ExtendedFileUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ExtendedFileUtilityTest extends FunctionalTestCase
{
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/core/Tests/Functional/Utility/File/Fixtures/Folders/' => 'fileadmin/',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DataSet/sys_refindex.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DataSet/sys_file.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');

        // ensure, temporary uploaded files are purged again
        // @todo move this to the testing framework (which only reinitialized files for the first run)
        $fileCommandsPath = Environment::getPublicPath() . '/fileadmin/file-commands';
        if (is_dir($fileCommandsPath)) {
            GeneralUtility::rmdir($fileCommandsPath, true);
        }
        GeneralUtility::mkdir($fileCommandsPath);
        GeneralUtility::writeFile(
            $fileCommandsPath . '/existing.png',
            file_get_contents(__DIR__ . '/Fixtures/temp.png')
        );
    }

    protected function tearDown(): void
    {
        @unlink(Environment::getConfigPath() . '/system/' . FileStorageConfiguration::CONFIG_FILE_NAME);
        parent::tearDown();
    }

    #[Test]
    public function folderHasFilesInUseReturnsTrueIfItHasFilesInUse(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $resourceStorage = $storageRepository->getDefaultStorage();
        $folder = $resourceStorage->getFolder('FolderWithUsedFile');

        $extendedFileUtility = new ExtendedFileUtility();
        $result = $extendedFileUtility->folderHasFilesInUse($folder);

        self::assertTrue($result);
    }

    #[Test]
    public function folderHasFilesInUseReturnsFalseIfItHasNoFilesInUse(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $resourceStorage = $storageRepository->getDefaultStorage();
        $folder = $resourceStorage->getFolder('FolderWithUnusedFile');

        $extendedFileUtility = new ExtendedFileUtility();
        $result = $extendedFileUtility->folderHasFilesInUse($folder);

        self::assertFalse($result);
    }

    #[Test]
    public function folderHasFilesInUseReturnsFalseIfItHasNoFiles(): void
    {
        $storageRepository = $this->get(StorageRepository::class);
        $resourceStorage = $storageRepository->getDefaultStorage();
        $folder = $resourceStorage->createFolder('EmptyFolder');

        $extendedFileUtility = new ExtendedFileUtility();
        $result = $extendedFileUtility->folderHasFilesInUse($folder);

        self::assertFalse($result);
    }

    public static function fileCommandsAreProcessedDataProvider(): \Generator
    {
        yield 'upload single file' => [
            'fileCommands' => [
                'upload' => [
                    1 => ['target' => '1:/file-commands/', 'data' => 1],
                ],
            ],
            'uploadableFiles' => [
                'upload_1' => __DIR__ . '/Fixtures/temp.png',
            ],
            'expectedResult' => [
                'upload' => [
                    0 => ['1:/file-commands/temp.png'],
                ],
            ],
        ];
        yield 'upload multiple single files' => [
            'fileCommands' => [
                'upload' => [
                    1 => ['target' => '1:/file-commands/', 'data' => 1],
                    2 => ['target' => '1:/file-commands/', 'data' => 2],
                ],
            ],
            'uploadableFiles' => [
                'upload_1' => __DIR__ . '/Fixtures/temp.png',
                'upload_2' => __DIR__ . '/Fixtures/temp.jpg',
            ],
            'expectedResult' => [
                'upload' => [
                    0 => ['1:/file-commands/temp.png'],
                    1 => ['1:/file-commands/temp.jpg'],
                ],
            ],
        ];
        yield 'upload multiple files at once' => [
            'fileCommands' => [
                'upload' => [
                    1 => ['target' => '1:/file-commands/', 'data' => 1],
                ],
            ],
            'uploadableFiles' => [
                'upload_1' => [
                    __DIR__ . '/Fixtures/temp.png',
                    __DIR__ . '/Fixtures/temp.jpg',
                ],
            ],
            'expectedResult' => [
                'upload' => [
                    0 => [
                        '1:/file-commands/temp.png',
                        '1:/file-commands/temp.jpg',
                    ],
                ],
            ],
        ];
        yield 'rename file to same extension' => [
            'fileCommands' => [
                'rename' => [
                    1 => ['target' => 'renamed.png', 'data' => '1:/file-commands/existing.png'],
                ],
            ],
            'uploadableFiles' => [],
            'expectedResult' => [
                'rename' => [
                    0 => '1:/file-commands/renamed.png',
                ],
            ],
        ];
        yield 'rename file to inconsistent extension' => [
            'fileCommands' => [
                'rename' => [
                    1 => ['target' => 'renamed.jpg', 'data' => '1:/file-commands/existing.png'],
                ],
            ],
            'uploadableFiles' => [],
            'expectedResult' => [
                'rename' => [
                    // expected to fail, since it's denied by `ResourceConsistencyService`
                    0 => null,
                ],
            ],
        ];
        yield 'replace file using same extension, keeping name' => [
            'fileCommands' => [
                'replace' => [
                    1 => ['uid' => '1:/file-commands/existing.png', 'data' => '1', 'keepFilename' => true],
                ],
            ],
            'uploadableFiles' => [
                'replace_1' => __DIR__ . '/Fixtures/temp.png',
            ],
            'expectedResult' => [
                'replace' => [
                    0 => ['1:/file-commands/existing.png'],
                ],
            ],
        ];
        yield 'replace file using same extension, not keeping name' => [
            'fileCommands' => [
                'replace' => [
                    1 => ['uid' => '1:/file-commands/existing.png', 'data' => '1', 'keepFilename' => false],
                ],
            ],
            'uploadableFiles' => [
                'replace_1' => __DIR__ . '/Fixtures/temp.png',
            ],
            'expectedResult' => [
                'replace' => [
                    0 => ['1:/file-commands/temp.png'],
                ],
            ],
        ];
        yield 'replace file using inconsistent extension, keeping name' => [
            'fileCommands' => [
                'replace' => [
                    1 => ['uid' => '1:/file-commands/existing.png', 'data' => '1', 'keepFilename' => true],
                ],
            ],
            'uploadableFiles' => [
                'replace_1' => __DIR__ . '/Fixtures/temp.jpg',
            ],
            'expectedResult' => [
                'replace' => [
                    0 => ['1:/file-commands/existing.jpg'],
                ],
            ],
        ];
        yield 'replace file using inconsistent extension, not keeping name' => [
            'fileCommands' => [
                'replace' => [
                    1 => ['uid' => '1:/file-commands/existing.png', 'data' => '1', 'keepFilename' => true],
                ],
            ],
            'uploadableFiles' => [
                'replace_1' => __DIR__ . '/Fixtures/temp.jpg',
            ],
            'expectedResult' => [
                'replace' => [
                    0 => ['1:/file-commands/existing.jpg'],
                ],
            ],
        ];
    }

    #[Test]
    #[DataProvider('fileCommandsAreProcessedDataProvider')]
    public function fileCommandsAreProcessed(array $fileCommands, array $uploadableFiles, array $expectedResult): void
    {
        $uploadedFiles = array_map(
            fn(mixed $data): array|UploadedFile => is_array($data)
                ? array_map($this->createUploadedFile(...), $data)
                : $this->createUploadedFile($data),
            $uploadableFiles
        );

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start($fileCommands, $uploadedFiles);
        $result = $extendedFileUtility->processData();

        self::assertSame($expectedResult, $this->normalizeProcessedDataResult($result));
    }

    public static function replaceFileWithoutUploadedFileIsRejectedWithMatchingMessageDataProvider(): \Generator
    {
        yield 'command without upload position, as sent by an aborted request' => [
            'fileCommands' => ['replace' => [1 => ['keepFilename' => '1']]],
            'uploadableFiles' => [],
        ];
        yield 'command without upload position, but with uploaded file' => [
            'fileCommands' => ['replace' => [1 => ['keepFilename' => '1']]],
            'uploadableFiles' => ['replace_1' => __DIR__ . '/Fixtures/temp.png'],
        ];
        yield 'command with upload position, but without uploaded file' => [
            'fileCommands' => ['replace' => [1 => ['uid' => '1:/file-commands/existing.png', 'data' => '1', 'keepFilename' => '1']]],
            'uploadableFiles' => [],
        ];
    }

    #[Test]
    #[DataProvider('replaceFileWithoutUploadedFileIsRejectedWithMatchingMessageDataProvider')]
    public function replaceFileWithoutUploadedFileIsRejectedWithMatchingMessage(array $fileCommands, array $uploadableFiles): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start($fileCommands, array_map($this->createUploadedFile(...), $uploadableFiles));
        $result = $extendedFileUtility->processData();

        self::assertSame(['replace' => [false]], $result);
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('No file was uploaded for replacement.', $messages[0]->getMessage());
    }

    #[Test]
    public function deletingSingleFileQueuesSpecificFlashMessage(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $file = $storage->createFile('file-to-delete.txt', $storage->getFolder('file-commands'));

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => $file->getCombinedIdentifier()],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('File deleted', $messages[0]->getTitle());
        self::assertSame('The file "file-to-delete.txt" was successfully deleted.', $messages[0]->getMessage());
    }

    #[Test]
    public function deletingMultipleFilesQueuesSingleFlashMessage(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $folder = $storage->getFolder('file-commands');
        $firstFile = $storage->createFile('first-file.txt', $folder);
        $secondFile = $storage->createFile('second-file.txt', $folder);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => $firstFile->getCombinedIdentifier()],
                2 => ['data' => $secondFile->getCombinedIdentifier()],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Files deleted', $messages[0]->getTitle());
        self::assertSame('2 files were successfully deleted.', $messages[0]->getMessage());
    }

    #[Test]
    public function deletingFilesAndFoldersQueuesSingleFlashMessage(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $folder = $storage->getFolder('file-commands');
        $file = $storage->createFile('file-to-delete.txt', $folder);
        $folderToDelete = $storage->createFolder('folder-to-delete', $folder);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => $file->getCombinedIdentifier()],
                2 => ['data' => $folderToDelete->getCombinedIdentifier()],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Files and folders deleted', $messages[0]->getTitle());
        self::assertSame('1 file and 1 folder were successfully deleted.', $messages[0]->getMessage());
    }

    #[Test]
    public function deletingMultipleMissingFilesQueuesSingleFlashMessage(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => '1:/file-commands/missing-first.txt'],
                2 => ['data' => '1:/file-commands/missing-second.txt'],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Files not deleted', $messages[0]->getTitle());
        self::assertSame(
            '2 files could not be deleted: Not found: 1:/file-commands/missing-first.txt, 1:/file-commands/missing-second.txt.',
            $messages[0]->getMessage()
        );
        self::assertSame(ContextualFeedbackSeverity::ERROR, $messages[0]->getSeverity());
    }

    #[Test]
    public function deletingSingleFileInUseKeepsSpecificWarning(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => '1:/FolderWithUsedFile/used.txt'],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('File not deleted', $messages[0]->getTitle());
        self::assertSame(ContextualFeedbackSeverity::WARNING, $messages[0]->getSeverity());
    }

    #[Test]
    public function deletingFailuresGroupsDetailsByReasonWithHighestSeverity(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => '1:/FolderWithUsedFile/used.txt'],
                2 => ['data' => '1:/file-commands/missing.txt'],
                3 => ['data' => '1:/FolderWithUsedFile/'],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Files and folders not deleted', $messages[0]->getTitle());
        self::assertSame(
            '2 files and 1 folder could not be deleted: Still in use: /FolderWithUsedFile/used.txt, /FolderWithUsedFile/. Not found: 1:/file-commands/missing.txt.',
            $messages[0]->getMessage()
        );
        self::assertSame(ContextualFeedbackSeverity::ERROR, $messages[0]->getSeverity());
    }

    #[Test]
    public function deletingWithSuccessAndFailureQueuesOneFlashMessagePerOutcome(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $folder = $storage->getFolder('file-commands');
        $firstFile = $storage->createFile('first-file.txt', $folder);
        $secondFile = $storage->createFile('second-file.txt', $folder);

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => $firstFile->getCombinedIdentifier()],
                2 => ['data' => '1:/file-commands/missing-first.txt'],
                3 => ['data' => $secondFile->getCombinedIdentifier()],
                4 => ['data' => '1:/file-commands/missing-second.txt'],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(2, $messages);
        self::assertSame('2 files were successfully deleted.', $messages[0]->getMessage());
        self::assertSame(ContextualFeedbackSeverity::OK, $messages[0]->getSeverity());
        self::assertSame('Files not deleted', $messages[1]->getTitle());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $messages[1]->getSeverity());
    }

    #[Test]
    public function deletingFilesWithBrokenReferencesQueuesSingleNotice(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $folder = $storage->getFolder('file-commands');
        $firstFile = $storage->createFile('first-file.txt', $folder);
        $secondFile = $storage->createFile('second-file.txt', $folder);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_refindex');
        foreach ([$firstFile, $secondFile] as $file) {
            $connection->insert('sys_refindex', [
                'hash' => md5('broken-reference-' . $file->getUid()),
                'tablename' => 'sys_file_reference',
                'recuid' => 4711 + $file->getUid(),
                'ref_table' => 'sys_file',
                'ref_uid' => $file->getUid(),
            ]);
        }

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'delete' => [
                1 => ['data' => $firstFile->getCombinedIdentifier()],
                2 => ['data' => $secondFile->getCombinedIdentifier()],
            ],
        ], []);
        $extendedFileUtility->processData();

        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(2, $messages);
        self::assertSame('2 files were successfully deleted.', $messages[0]->getMessage());
        self::assertSame('Files with broken references', $messages[1]->getTitle());
        self::assertSame(
            '2 files have broken references: /file-commands/first-file.txt, /file-commands/second-file.txt',
            $messages[1]->getMessage()
        );
        self::assertSame(ContextualFeedbackSeverity::INFO, $messages[1]->getSeverity());
    }

    #[Test]
    public function copyFolderIntoItsOwnSubfolderIsRejectedWithMatchingMessage(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        GeneralUtility::mkdir(Environment::getPublicPath() . '/fileadmin/file-commands/sub');

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start([
            'copy' => [
                1 => ['data' => '1:/file-commands/', 'target' => '1:/file-commands/sub/'],
            ],
        ], []);
        $result = $extendedFileUtility->processData();

        self::assertSame(['copy' => [false]], $result);
        self::assertDirectoryDoesNotExist(Environment::getPublicPath() . '/fileadmin/file-commands/sub/file-commands');
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Folder "/file-commands/" cannot be copied to "/file-commands/sub/", which is the folder itself or one of its subfolders.', $messages[0]->getMessage());
    }

    #[Test]
    public function copyingFolderWithFileExtensionNotAllowedInStorageFailsWithoutException(): void
    {
        $this->get(FileStorageConfigurationWriter::class)->write(1, [
            'name' => 'fileadmin',
            'default' => true,
            'allowedFileExtensions' => ['jpg'],
            'configuration' => ['basePath' => Environment::getRelativePublicPath() . 'fileadmin/'],
        ]);
        $this->get(StorageRepository::class)->flush();

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start(['copy' => [1 => ['data' => '1:/file-commands/', 'target' => '1:/FolderWithUnusedFile/']]], []);
        $result = $extendedFileUtility->processData();

        self::assertNull($result['copy'][0]);
        self::assertDirectoryDoesNotExist(Environment::getPublicPath() . '/fileadmin/FolderWithUnusedFile/file-commands');
    }

    #[Test]
    public function movingFolderWithFileExtensionNotAllowedInFileMountFailsWithoutException(): void
    {
        $storage = $this->get(StorageRepository::class)->getDefaultStorage();
        $storage->setEvaluatePermissions(true);
        $storage->setUserPermissions(['readFolder' => true, 'writeFolder' => true, 'moveFolder' => true]);
        $storage->addFileMount('/file-commands/');
        $storage->addFileMount('/FolderWithUnusedFile/', ['allowed_file_extensions' => 'jpg']);
        $folderPath = Environment::getPublicPath() . '/fileadmin/file-commands/folder';
        GeneralUtility::mkdir($folderPath);
        GeneralUtility::writeFile($folderPath . '/image.png', file_get_contents(__DIR__ . '/Fixtures/temp.png'));

        $extendedFileUtility = new ExtendedFileUtility();
        $extendedFileUtility->start(['move' => [1 => ['data' => '1:/file-commands/folder/', 'target' => '1:/FolderWithUnusedFile/']]], []);
        $result = $extendedFileUtility->processData();

        self::assertNull($result['move'][0]);
        self::assertFileExists($folderPath . '/image.png');
    }

    private function normalizeProcessedDataResult(array $result): array
    {
        return array_map(
            static fn(array $actionResult): array => array_map(
                static fn(array|File|null $fileResult): array|string|null => is_array($fileResult)
                    ? array_map(static fn(File $file): string => $file->getCombinedIdentifier(), $fileResult)
                    : $fileResult?->getCombinedIdentifier(),
                $actionResult
            ),
            $result
        );
    }

    private function createUploadedFile(string $filePath): UploadedFile
    {
        $size = filesize($filePath);
        $tempPath = GeneralUtility::tempnam('extended-file-utility-test');
        GeneralUtility::writeFile($tempPath, file_get_contents($filePath));
        // @todo use resource streams of `UploadedFile`, once it's fully supported in FAL
        return new UploadedFile($tempPath, $size, UPLOAD_ERR_OK, basename($filePath));
    }
}
