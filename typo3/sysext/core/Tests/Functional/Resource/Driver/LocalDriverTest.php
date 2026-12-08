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

namespace TYPO3\CMS\Core\Tests\Functional\Resource\Driver;

use League\Flysystem\FileAttributes;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Capabilities;
use TYPO3\CMS\Core\Resource\Driver\LocalDriver;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFileNameException;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Resource\Exception\InvalidFileNameException;
use TYPO3\CMS\Core\Tests\Functional\Resource\Driver\Fixtures\LocalDriverFilenameFilter;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[AllowMockObjectsWithoutExpectations]
final class LocalDriverTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private string $baseDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baseDirectory = $this->instancePath . '/local-driver-tests';
        mkdir($this->baseDirectory);
        mkdir(Environment::getVarPath() . '/tests');
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->instancePath . '/local-driver-tests', true);
        GeneralUtility::rmdir(Environment::getVarPath() . '/tests');
        parent::tearDown();
    }

    private function getDefaultInitializedSubject(): LocalDriver
    {
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = new LocalDriver($driverConfiguration);
        $subject->processConfiguration();
        return $subject;
    }

    #[Test]
    public function calculatedBasePathRelativeIsSane(): void
    {
        // This would cause problems if you fill "/fileadmin/" into the base path field of a sys_file_storage record and select "relative" as path type
        $relativeDriverConfiguration = [
            'pathType' => 'relative',
            // A directory that exists below the document root in both installation modes.
            'basePath' => '/typo3temp/assets/',
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null);
        $basePath = $subject->_call('calculateBasePath', $relativeDriverConfiguration);
        self::assertStringNotContainsString('//', $basePath);
    }

    #[Test]
    public function calculatedBasePathAbsoluteIsSane(): void
    {
        // This test checks if "/../" are properly filtered out (i.e. from "Base path" field of sys_file_storage)
        $varPath = Environment::getVarPath();
        $projectPath = Environment::getProjectPath();
        $relativeVarPath = str_replace($projectPath, '', $varPath);
        $segments = str_repeat('/..', substr_count($relativeVarPath, '/') + 1);
        $relativeDriverConfiguration = [
            'basePath' => Environment::getVarPath() . '/tests' . $segments . $relativeVarPath . '/tests/',
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null);
        $basePath = $subject->_call('calculateBasePath', $relativeDriverConfiguration);
        self::assertStringNotContainsString('/../', $basePath);
    }

    public static function publicUrlIsCalculatedCorrectlyWithDifferentBasePathsAndBasUrisDataProvider(): array
    {
        return [
            'no base uri, within public' => [
                '/files/',
                '',
                '/foo.txt',
                true,
                'files/foo.txt',
            ],
            'no base uri, within project' => [
                '/../files/',
                '',
                '/foo.txt',
                false,
                null,
            ],
            'base uri with host, within public' => [
                '/files/',
                'https://host.tld/',
                '/foo.txt',
                true,
                'https://host.tld/foo.txt',
            ],
            'base uri with host, within project' => [
                '/../files/',
                'https://host.tld/',
                '/foo.txt',
                true,
                'https://host.tld/foo.txt',
            ],
            'base uri with path only, within public' => [
                '/files/',
                'assets/',
                '/foo.txt',
                true,
                'assets/foo.txt',
            ],
            'base uri with path only, within project' => [
                '/../files/',
                'assets/',
                '/foo.txt',
                true,
                'assets/foo.txt',
            ],
            'base uri with path only, within other public dir' => [
                '/../public/assets/',
                'assets/',
                '/foo.txt',
                true,
                'assets/foo.txt',
            ],
        ];
    }

    #[DataProvider('publicUrlIsCalculatedCorrectlyWithDifferentBasePathsAndBasUrisDataProvider')]
    #[Test]
    public function publicUrlIsCalculatedCorrectlyWithDifferentBasePathsAndBasUris(string $basePath, string $baseUri, string $fileName, bool $expectedIsPublic, ?string $expectedPublicUrl): void
    {
        $projectPath = $this->baseDirectory . '/app';
        $publicPath = $projectPath . '/public';
        $absoluteBaseDir = $publicPath . $basePath;
        mkdir($projectPath);
        mkdir($publicPath);
        mkdir($absoluteBaseDir, 0777, true);
        Environment::initialize(
            Environment::getContext(),
            true,
            false,
            $projectPath,
            $publicPath,
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isUnix() ? 'UNIX' : 'WINDOWS'
        );
        $driverConfiguration = [
            'pathType' => 'relative',
            'basePath' => $basePath,
            'baseUri' => $baseUri,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        self::assertSame($expectedIsPublic, $subject->hasCapability(Capabilities::CAPABILITY_PUBLIC));
        self::assertSame($fileName, $subject->createFile($fileName, '/'));
        self::assertSame($expectedPublicUrl, $subject->getPublicUrl($fileName));
    }

    public static function basePathIsResolvedAgainstProjectPathDataProvider(): array
    {
        return [
            'relative path below public directory' => [
                ['basePath' => 'public/files/'],
                '{project}/public/files/',
                true,
                'files/foo.txt',
            ],
            'relative path outside public directory' => [
                ['basePath' => 'files/'],
                '{project}/files/',
                false,
                null,
            ],
            'relative path outside public directory with base uri' => [
                ['basePath' => 'files/', 'baseUri' => 'https://host.tld/'],
                '{project}/files/',
                true,
                'https://host.tld/foo.txt',
            ],
            'relative path with legacy pathType absolute' => [
                ['basePath' => 'files/', 'pathType' => 'absolute'],
                '{project}/files/',
                false,
                null,
            ],
            'absolute path below public directory' => [
                ['basePath' => '{project}/public/files/'],
                '{project}/public/files/',
                true,
                'files/foo.txt',
            ],
            'legacy pathType relative resolves against public directory' => [
                ['basePath' => 'files/', 'pathType' => 'relative'],
                '{project}/public/files/',
                true,
                'files/foo.txt',
            ],
        ];
    }

    #[DataProvider('basePathIsResolvedAgainstProjectPathDataProvider')]
    #[Test]
    public function basePathIsResolvedAgainstProjectPath(array $driverConfiguration, string $expectedAbsoluteBasePath, bool $expectedIsPublic, ?string $expectedPublicUrl): void
    {
        $projectPath = $this->baseDirectory . '/app';
        $publicPath = $projectPath . '/public';
        mkdir($projectPath);
        mkdir($publicPath);
        mkdir($projectPath . '/files');
        mkdir($publicPath . '/files');
        Environment::initialize(
            Environment::getContext(),
            true,
            true,
            $projectPath,
            $publicPath,
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isUnix() ? 'UNIX' : 'WINDOWS'
        );
        $driverConfiguration['basePath'] = str_replace('{project}', $projectPath, $driverConfiguration['basePath']);
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        self::assertSame(str_replace('{project}', $projectPath, $expectedAbsoluteBasePath), $subject->_get('absoluteBasePath'));
        self::assertSame($expectedIsPublic, $subject->hasCapability(Capabilities::CAPABILITY_PUBLIC));
        self::assertSame('/foo.txt', $subject->createFile('foo.txt', '/'));
        self::assertSame($expectedPublicUrl, $subject->getPublicUrl('foo.txt'));
    }

    public static function caseSensitiveOptionIsReadAsBooleanDataProvider(): array
    {
        return [
            'boolean false' => [false, false],
            'string false from placeholder' => ['false', false],
            'string zero' => ['0', false],
            'boolean true' => [true, true],
            'string true from placeholder' => ['true', true],
            'string one' => ['1', true],
        ];
    }

    #[DataProvider('caseSensitiveOptionIsReadAsBooleanDataProvider')]
    #[Test]
    public function caseSensitiveOptionIsReadAsBoolean(mixed $value, bool $expected): void
    {
        $subject = new LocalDriver(['basePath' => $this->baseDirectory, 'caseSensitive' => $value]);
        self::assertSame($expected, $subject->isCaseSensitiveFileSystem());
    }

    #[Test]
    public function createFolderRecursiveSanitizesFilename(): void
    {
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, ['sanitizeFilename'], [$driverConfiguration]);
        $subject->processConfiguration();
        $subject->expects($this->exactly(2))
            ->method('sanitizeFileName')
            ->willReturn(
                'sanitized'
            );
        $subject->createFolder('newFolder/andSubfolder', '/', true);
        self::assertFileExists($this->baseDirectory . '/sanitized/sanitized');
    }

    #[Test]
    public function determineBaseUrlUrlEncodesUriParts(): void
    {
        $subject = $this->getAccessibleMock(LocalDriver::class, ['hasCapability'], [], '', false);
        $subject->expects($this->once())
            ->method('hasCapability')
            ->with(Capabilities::CAPABILITY_PUBLIC)
            ->willReturn(
                true
            );
        $subject->_set('absoluteBasePath', Environment::getPublicPath() . '/un encö/ded %path/');
        $subject->_call('determineBaseUrl');
        $baseUri = $subject->_get('baseUri');
        self::assertEquals(rawurlencode('un encö') . '/' . rawurlencode('ded %path') . '/', $baseUri);
    }

    #[Test]
    public function getDefaultFolderReturnsFolderForUserUploadPath(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals('/user_upload/', $subject->getDefaultFolder());
    }

    #[Test]
    public function defaultLevelFolderFolderIsCreatedIfItDoesntExist(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        self::assertFileExists($this->baseDirectory . '/' . $subject->getDefaultFolder());
    }

    #[Test]
    public function getFolderInFolderReturnsCorrectFolderObject(): void
    {
        mkdir($this->baseDirectory . '/someDir');
        mkdir($this->baseDirectory . '/someDir/someSubdir');
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals('/someDir/someSubdir/', $subject->getFolderInFolder('someSubdir', '/someDir/'));
    }

    #[Test]
    public function createFolderCreatesFolderOnDisk(): void
    {
        mkdir($this->baseDirectory . '/some');
        mkdir($this->baseDirectory . '/some/folder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->createFolder('path', '/some/folder/');
        self::assertFileExists($this->baseDirectory . '/some/folder/path');
    }

    #[Test]
    public function createFolderReturnsFolderObject(): void
    {
        mkdir($this->baseDirectory . '/some');
        mkdir($this->baseDirectory . '/some/folder');
        $subject = $this->getDefaultInitializedSubject();
        $createdFolder = $subject->createFolder('path', '/some/folder/');
        self::assertEquals('/some/folder/path/', $createdFolder);
    }

    public static function createFolderSanitizesFolderNameBeforeCreationDataProvider(): array
    {
        return [
            'folder name with NULL character' => [
                'some' . "\0" . 'Folder',
                'some_Folder',
            ],
            'folder name with directory part' => [
                '../someFolder',
                '.._someFolder',
            ],
        ];
    }

    #[DataProvider('createFolderSanitizesFolderNameBeforeCreationDataProvider')]
    #[Test]
    public function createFolderSanitizesFolderNameBeforeCreation(string $newFolderName, string $expectedFolderName): void
    {
        mkdir($this->baseDirectory . '/some');
        mkdir($this->baseDirectory . '/some/folder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->createFolder($newFolderName, '/some/folder/');
        self::assertFileExists($this->baseDirectory . '/some/folder/' . $expectedFolderName);
    }

    #[Test]
    public function basePathIsNormalizedWithTrailingSlash(): void
    {
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        self::assertEquals('/', substr($subject->_call('getAbsoluteBasePath'), -1));
    }

    #[Test]
    public function noSecondSlashIsAddedIfBasePathAlreadyHasTrailingSlash(): void
    {
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        self::assertNotEquals('/', substr($subject->_call('getAbsoluteBasePath'), -2, 1));
    }

    public static function getSpecificFileInformationDataProvider(): array
    {
        return [
            'size' => [
                'expectedValue' => filesize(__DIR__ . '/Fixtures/Dummy.html'),
                'propertyName' => 'size',
            ],
            'atime' => [
                'expectedValue' => 'WILL_BE_REPLACED_BY_VFS_TIME',
                'propertyName' => 'atime',
            ],
            'mtime' => [
                'expectedValue' => 'WILL_BE_REPLACED_BY_VFS_TIME',
                'propertyName' => 'mtime',
            ],
            'ctime' => [
                'expectedValue' => 'WILL_BE_REPLACED_BY_VFS_TIME',
                'propertyName' => 'ctime',
            ],
            'name' => [
                'expectedValue' => 'Dummy.html',
                'propertyName' => 'name',
            ],
            'mimetype' => [
                'expectedValue' => 'text/html',
                'propertyName' => 'mimetype',
            ],
            'identifier' => [
                'expectedValue' => '/Dummy.html',
                'propertyName' => 'identifier',
            ],
            'storage' => [
                'expectedValue' => 5,
                'propertyName' => 'storage',
            ],
            'identifier_hash' => [
                'expectedValue' => 'b11efa5d7c0556a65c6aa261343b9807cac993bc',
                'propertyName' => 'identifier_hash',
            ],
            'folder_hash' => [
                'expectedValue' => '42099b4af021e53fd8fd4e056c2568d7c2e3ffa8',
                'propertyName' => 'folder_hash',
            ],
        ];
    }

    #[DataProvider('getSpecificFileInformationDataProvider')]
    #[Test]
    public function getSpecificFileInformationReturnsRequestedFileInformation(string|int $expectedValue, string $propertyName): void
    {
        copy(__DIR__ . '/Fixtures/Dummy.html', $this->baseDirectory . '/Dummy.html');
        if (in_array($propertyName, ['mtime', 'ctime', 'atime'])) {
            $expectedValue = filemtime($this->baseDirectory . '/Dummy.html');
        }
        $subject = $this->getDefaultInitializedSubject();
        $subject->setStorageUid(5);
        self::assertSame($expectedValue, $subject->getSpecificFileInformation($this->baseDirectory . '/Dummy.html', '/', $propertyName));
    }

    #[Test]
    public function getAbsolutePathReturnsCorrectPath(): void
    {
        mkdir($this->baseDirectory . '/someFolder');
        file_put_contents($this->baseDirectory . '/someFolder/file1.ext', 'asdfg');
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        self::assertEquals($this->baseDirectory . '/someFolder/file1.ext', $subject->_call('getAbsolutePath', '/someFolder/file1.ext'));
    }

    #[Test]
    public function addFileMovesFileToCorrectLocation(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', 'asdf');
        $subject = $this->getDefaultInitializedSubject();
        $subject->addFile($this->baseDirectory . '/sourceFolder/file', '/targetFolder/', 'file');
        self::assertFileExists($this->baseDirectory . '/targetFolder/file');
    }

    #[Test]
    public function addFileUsesFilenameIfGiven(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', 'asdf');
        $subject = $this->getDefaultInitializedSubject();
        $subject->addFile($this->baseDirectory . '/sourceFolder/file', '/targetFolder/', 'targetFile');
        self::assertFileExists($this->baseDirectory . '/targetFolder/targetFile');
    }

    #[Test]
    public function addFileFailsIfFileIsInDriverStorage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1314778269);
        mkdir($this->baseDirectory . '/targetFolder');
        file_put_contents($this->baseDirectory . '/targetFolder/file', 'asdf');
        $subject = $this->getDefaultInitializedSubject();
        $subject->setStorageUid(5);
        $subject->addFile($this->baseDirectory . '/targetFolder/file', '/targetFolder/', 'file');
    }

    #[Test]
    public function addFileReturnsFileIdentifier(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', 'asdf');
        $subject = $this->getDefaultInitializedSubject();
        $fileIdentifier = $subject->addFile($this->baseDirectory . '/sourceFolder/file', '/targetFolder/', 'file');
        self::assertEquals('/targetFolder/file', $fileIdentifier);
    }

    #[Test]
    public function existenceChecksWorkForFilesAndFolders(): void
    {
        mkdir($this->baseDirectory . '/folder');
        file_put_contents($this->baseDirectory . '/file', 'asdf');
        $subject = $this->getDefaultInitializedSubject();
        self::assertTrue($subject->fileExists('/file'));
        self::assertTrue($subject->folderExists('/folder/'));
        self::assertFalse($subject->fileExists('/nonexistingFile'));
        self::assertFalse($subject->folderExists('/nonexistingFolder/'));
    }

    #[Test]
    public function existenceChecksInFolderWorkForFilesAndFolders(): void
    {
        mkdir($this->baseDirectory . '/subfolder');
        file_put_contents($this->baseDirectory . '/subfolder/file', 'asdf');
        mkdir($this->baseDirectory . '/subfolder/folder');
        $subject = $this->getDefaultInitializedSubject();
        self::assertTrue($subject->fileExistsInFolder('file', '/subfolder/'));
        self::assertTrue($subject->folderExistsInFolder('folder', '/subfolder/'));
        self::assertFalse($subject->fileExistsInFolder('nonexistingFile', '/subfolder/'));
        self::assertFalse($subject->folderExistsInFolder('nonexistingFolder', '/subfolder/'));
    }

    #[Test]
    public function getPublicUrlReturnsCorrectUriForConfiguredBaseUri(): void
    {
        $baseUri = 'https://example.org/foobar/' . StringUtility::getUniqueId('uri_');
        $driverConfiguration = [
            'baseUri' => $baseUri,
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = new LocalDriver($driverConfiguration);
        $subject->processConfiguration();
        self::assertEquals($baseUri . '/file.ext', $subject->getPublicUrl('/file.ext'));
        self::assertEquals($baseUri . '/subfolder/file2.ext', $subject->getPublicUrl('/subfolder/file2.ext'));
    }

    public static function getPublicUrlReturnsValidUrlContainingSpecialCharactersDataProvider(): array
    {
        return [
            ['/single file with some special chars äüö!.txt'],
            ['/on subfolder/with special chars äüö!.ext'],
            ['/who names a file like !"§$%&()=?*+~"#\'´`<>-.ext'],
            ['no leading slash !"§$%&()=?*+~#\'"´`"<>-.txt'],
        ];
    }

    #[DataProvider('getPublicUrlReturnsValidUrlContainingSpecialCharactersDataProvider')]
    #[Test]
    public function getPublicUrlReturnsValidUrlContainingSpecialCharacters(string $fileIdentifier): void
    {
        $baseUri = 'https://example.org/foobar/' . StringUtility::getUniqueId('uri_');
        $driverConfiguration = [
            'baseUri' => $baseUri,
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = new LocalDriver($driverConfiguration);
        $subject->processConfiguration();
        $publicUrl = $subject->getPublicUrl($fileIdentifier);
        self::assertTrue(GeneralUtility::isValidUrl($publicUrl));
    }

    #[Test]
    public function fileContentsCanBeWrittenAndRead(): void
    {
        $fileContents = 'asdf';
        file_put_contents($this->baseDirectory . '/file.ext', $fileContents);
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals($fileContents, $subject->getFileContents('/file.ext'));
        $newFileContents = 'asdfgh';
        $subject->setFileContents('/file.ext', $newFileContents);
        self::assertEquals($newFileContents, $subject->getFileContents('/file.ext'));
    }

    #[Test]
    public function setFileContentsReturnsNumberOfBytesWrittenToFile(): void
    {
        $fileContents = 'asdf';
        file_put_contents($this->baseDirectory . '/file.ext', $fileContents);
        $subject = $this->getDefaultInitializedSubject();
        $newFileContents = 'asdfgh';
        $bytesWritten = $subject->setFileContents('/file.ext', $newFileContents);
        self::assertEquals(strlen($newFileContents), $bytesWritten);
    }

    #[Test]
    public function createFileThrowsAndKeepsContentIfFileExists(): void
    {
        file_put_contents($this->baseDirectory . '/file.txt', 'content');
        $subject = $this->getDefaultInitializedSubject();
        try {
            $subject->createFile('file.txt', '/');
            self::fail('Expected exception was not thrown');
        } catch (ExistingTargetFileNameException $e) {
            self::assertSame(1792154301, $e->getCode());
        }
        self::assertStringEqualsFile($this->baseDirectory . '/file.txt', 'content');
    }

    #[Test]
    public function newFilesCanBeCreated(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        $subject->createFile('testfile.txt', '/');
        self::assertFileExists($this->baseDirectory . '/testfile.txt');
        self::assertTrue($subject->fileExists('/testfile.txt'));
    }

    #[Test]
    public function createdFilesAreEmpty(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        $subject->createFile('testfile.txt', '/');
        self::assertSame('', file_get_contents($this->baseDirectory . '/testfile.txt'));
        $fileData = $subject->getFileContents('/testfile.txt');
        self::assertEquals(0, strlen($fileData));
    }

    #[Test]
    public function createFileFixesPermissionsOnCreatedFile(): void
    {
        if (Environment::isWindows()) {
            self::markTestSkipped('createdFilesHaveCorrectRights() tests not available on Windows');
        }
        // No one will use this as his default file create mask, we hopefully don't get any false positives
        $testPattern = '0646';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['fileCreateMask'] = $testPattern;
        mkdir($this->baseDirectory . '/someDir');
        $subject = $this->getDefaultInitializedSubject();
        $subject->createFile('testfile.txt', '/someDir');
        self::assertEquals((int)$testPattern, (int)(decoct(fileperms($this->baseDirectory . '/someDir/testfile.txt') & 0777)));
    }

    #[Test]
    public function getFileReturnsCorrectIdentifier(): void
    {
        copy(__DIR__ . '/Fixtures/Dummy.html', $this->baseDirectory . '/Dummy.html');
        copy(__DIR__ . '/Fixtures/LocalDriverFilenameFilter.php', $this->baseDirectory . '/LocalDriverFilenameFilter.php');
        $subject = $this->getDefaultInitializedSubject();
        $fileInfo = $subject->getFileInfoByIdentifier('Dummy.html');
        self::assertEquals('/Dummy.html', $fileInfo['identifier']);
        $fileInfo = $subject->getFileInfoByIdentifier('LocalDriverFilenameFilter.php');
        self::assertEquals('/LocalDriverFilenameFilter.php', $fileInfo['identifier']);
    }

    #[Test]
    public function getFileThrowsExceptionIfFileDoesNotExist(): void
    {
        $this->expectException(FileDoesNotExistException::class);
        $this->expectExceptionCode(1314516809);
        $subject = $this->getDefaultInitializedSubject();
        $subject->getFileInfoByIdentifier('/some/file/at/a/random/path');
    }

    #[Test]
    public function getFilesInFolderReturnsEmptyArrayForEmptyDirectory(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFilesInFolder('/');
        self::assertEmpty($fileList);
    }

    public static function directoryEntriesKeepNaturalSortOrderDataProvider(): iterable
    {
        yield 'ascending names' => [['file10', 'file2', 'file1'], 'name', false, ['file1', 'file2', 'file10']];
        yield 'descending names' => [['file10', 'file2', 'file1'], 'name', true, ['file10', 'file2', 'file1']];
        yield 'ascending case-insensitive ties' => [['item10', 'Item2', 'item2', 'item1'], 'name', false, ['item1', 'Item2', 'item2', 'item10']];
        yield 'descending case-insensitive ties' => [['item10', 'Item2', 'item2', 'item1'], 'name', true, ['item10', 'Item2', 'item2', 'item1']];
        yield 'ascending numeric keys' => [['10', '2', '1'], 'name', false, ['1', '2', '10']];
        yield 'descending numeric keys' => [['10', '2', '1'], 'name', true, ['10', '2', '1']];
        yield 'ascending duplicate extensions' => [['b.txt', 'a.txt', 'image.JPG', 'other.jpg', 'z.zip'], 'fileext', false, ['image.JPG', 'other.jpg', 'a.txt', 'b.txt', 'z.zip']];
        yield 'descending duplicate extensions' => [['b.txt', 'a.txt', 'image.JPG', 'other.jpg', 'z.zip'], 'fileext', true, ['z.zip', 'b.txt', 'a.txt', 'other.jpg', 'image.JPG']];
    }

    #[DataProvider('directoryEntriesKeepNaturalSortOrderDataProvider')]
    #[Test]
    public function directoryEntriesKeepNaturalSortOrder(array $names, string $sort, bool $reverse, array $expectedNames): void
    {
        $entries = [];
        foreach ($names as $name) {
            $entries['/' . $name] = new FileAttributes($name);
        }
        $subject = $this->getAccessibleMock(LocalDriver::class, null);
        $result = $subject->_call('sortDirectoryEntries', $entries, $sort, $reverse);
        $expectedEntries = [];
        foreach ($expectedNames as $name) {
            $expectedEntries[] = $entries['/' . $name];
        }
        self::assertSame($expectedEntries, array_values($result));
    }

    #[Test]
    public function getFileListReturnsAllFilesInDirectory(): void
    {
        mkdir($this->baseDirectory . '/aDir');
        file_put_contents($this->baseDirectory . '/file1', 'asdfg');
        file_put_contents($this->baseDirectory . '/file2', 'fdsa');
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFilesInFolder('/');
        self::assertEquals(['/file1', '/file2'], array_keys($fileList));
    }

    #[Test]
    public function getFileListReturnsAllFilesInSubdirectoryIfRecursiveParameterIsSet(): void
    {
        mkdir($this->baseDirectory . '/aDir');
        file_put_contents($this->baseDirectory . '/aDir/file3', 'asdfgh');
        mkdir($this->baseDirectory . '/aDir/subDir');
        file_put_contents($this->baseDirectory . '/aDir/subDir/file4', 'asklfjklasjkl');
        file_put_contents($this->baseDirectory . '/file1', 'asdfg');
        file_put_contents($this->baseDirectory . '/file2', 'fdsa');
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFilesInFolder('/', 0, 0, true);
        self::assertEquals(['/file1', '/file2', '/aDir/file3', '/aDir/subDir/file4'], array_keys($fileList));
    }

    #[Test]
    public function getFileListFailsIfDirectoryDoesNotExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1314349666);
        file_put_contents($this->baseDirectory . '/somefile', '');
        $subject = $this->getDefaultInitializedSubject();
        $subject->getFilesInFolder('somedir/');
    }

    #[Test]
    public function getFileInFolderCallsConfiguredCallbackFunctionWithGivenItemName(): void
    {
        file_put_contents($this->baseDirectory . '/file2', 'fdsa');
        $callback = [
            [
                static::class,
                'callbackStaticTestFunction',
            ],
        ];
        // the callback function will throw an exception used to check if it was called with correct $itemName
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1336159604);
        $subject = $this->getDefaultInitializedSubject();
        $subject->getFilesInFolder('/', 0, 0, false, $callback);
    }

    /**
     * Static callback function used to test if the filter callbacks work
     * As it is static we are using an exception to test if it is really called and works
     *
     * @throws \InvalidArgumentException
     * @see getFileListCallsConfiguredCallbackFunction
     */
    public static function callbackStaticTestFunction(string $itemName): void
    {
        if ($itemName === 'file2') {
            throw new \InvalidArgumentException('$itemName', 1336159604);
        }
    }

    #[Test]
    public function getFileListFiltersItemsWithGivenFilterMethods(): void
    {
        file_put_contents($this->baseDirectory . '/fileA', 'asdfg');
        file_put_contents($this->baseDirectory . '/fileB', 'fdsa');
        $subject = $this->getDefaultInitializedSubject();
        $filterCallbacks = [
            [
                LocalDriverFilenameFilter::class,
                'filterFilename',
            ],
        ];
        $fileList = $subject->getFilesInFolder('/', 0, 0, false, $filterCallbacks);
        self::assertNotContains('/fileA', array_keys($fileList));
    }

    #[Test]
    public function getFolderListReturnsAllDirectoriesInDirectory(): void
    {
        mkdir($this->baseDirectory . '/dir1');
        mkdir($this->baseDirectory . '/dir2');
        file_put_contents($this->baseDirectory . '/file', 'asdfg');
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFoldersInFolder('/');
        self::assertEquals(['/dir1/', '/dir2/'], array_keys($fileList));
    }

    #[Test]
    public function getFolderListReturnsHiddenFoldersByDefault(): void
    {
        mkdir($this->baseDirectory . '/.someHiddenDir');
        mkdir($this->baseDirectory . '/aDir');
        file_put_contents($this->baseDirectory . '/file1', '');
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFoldersInFolder('/');
        self::assertEquals(['/.someHiddenDir/', '/aDir/'], array_keys($fileList));
    }

    /**
     * Checks if the folder names '.' and '..' are ignored when listing subdirectories
     */
    #[Test]
    public function getFolderListLeavesOutNavigationalEntries(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        $fileList = $subject->getFoldersInFolder('/');
        self::assertEmpty($fileList);
    }

    #[Test]
    public function getFolderListFiltersItemsWithGivenFilterMethods(): void
    {
        mkdir($this->baseDirectory . '/folderA');
        mkdir($this->baseDirectory . '/folderB');
        $subject = $this->getDefaultInitializedSubject();
        $filterCallbacks = [
            [
                LocalDriverFilenameFilter::class,
                'filterFilename',
            ],
        ];
        $folderList = $subject->getFoldersInFolder('/', 0, 0, false, $filterCallbacks);
        self::assertNotContains('/folderA/', array_values($folderList));
    }

    #[Test]
    public function getFolderListFailsIfDirectoryDoesNotExist(): void
    {
        file_put_contents($this->baseDirectory . 'somefile', '');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1314349666);
        $subject = $this->getDefaultInitializedSubject();
        $subject->getFoldersInFolder('somedir/');
    }

    #[Test]
    public function hashReturnsCorrectHashes(): void
    {
        $expectedMd5Hash = '8c67dbaf0ba22f2e7fbc26413b86051b';
        $expectedSha1Hash = 'a60cd808ba7a0bcfa37fa7f3fb5998e1b8dbcd9d';
        $expectedSha256Hash = '29af08cbe576f38fc22803a03d083b1228321a5b617935a024c678ff985225d2';
        file_put_contents($this->baseDirectory . '/hashFile', '68b329da9893e34099c7d8ad5cb9c940');
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals($expectedMd5Hash, $subject->hash('/hashFile', 'md5'));
        self::assertEquals($expectedSha1Hash, $subject->hash('/hashFile', 'sha1'));
        self::assertEquals($expectedSha256Hash, $subject->hash('/hashFile', 'sha256'));
    }

    #[Test]
    public function getFileForLocalProcessingCreatesCopyOfFileByDefault(): void
    {
        mkdir($this->baseDirectory . '/someDir');
        file_put_contents($this->baseDirectory . '/someDir/someFile', 'asdfgh');
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, ['copyFileToTemporaryPath'], [$driverConfiguration]);
        $subject->processConfiguration();
        $subject->expects($this->once())->method('copyFileToTemporaryPath')->willReturn('');
        $subject->getFileForLocalProcessing('/someDir/someFile');
    }

    #[Test]
    public function getFileForLocalProcessingReturnsOriginalFilepathForReadonlyAccess(): void
    {
        mkdir($this->baseDirectory . '/someDir');
        file_put_contents($this->baseDirectory . '/someDir/someFile', 'asdfgh');
        $subject = $this->getDefaultInitializedSubject();
        $filePath = $subject->getFileForLocalProcessing('/someDir/someFile', false);
        self::assertEquals($filePath, $this->baseDirectory . '/someDir/someFile');
    }

    #[Test]
    public function filesCanBeCopiedToATemporaryPath(): void
    {
        mkdir($this->baseDirectory . '/someDir');
        file_put_contents($this->baseDirectory . '/someDir/someFile.ext', 'asdfgh');
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        $filePath = $subject->_call('copyFileToTemporaryPath', '/someDir/someFile.ext');
        self::assertStringContainsString(Environment::getVarPath() . '/transient/', $filePath);
        self::assertEquals('asdfgh', file_get_contents($filePath));
    }

    #[Test]
    public function permissionsAreCorrectlyRetrievedForAllowedFile(): void
    {
        file_put_contents($this->baseDirectory . '/someFile', '');
        chmod($this->baseDirectory . '/someFile', 448);
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals(['r' => true, 'w' => true], $subject->getPermissions('/someFile'));
    }

    #[Test]
    public function permissionsAreCorrectlyRetrievedForAllowedFolder(): void
    {
        mkdir($this->baseDirectory . '/someFolder');
        chmod($this->baseDirectory . '/someFolder', 448);
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals(['r' => true, 'w' => true], $subject->getPermissions('/someFolder'));
    }

    #[Test]
    public function isWithinRecognizesFilesWithinFolderAndInOtherFolders(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        self::assertTrue($subject->isWithin('/someFolder/', '/someFolder/test.jpg'));
        self::assertTrue($subject->isWithin('/someFolder/', '/someFolder/subFolder/test.jpg'));
        self::assertFalse($subject->isWithin('/someFolder/', '/someFolderWithALongName/test.jpg'));
    }

    #[Test]
    public function isWithinAcceptsFileAndFolderObjectsAsContent(): void
    {
        $subject = $this->getDefaultInitializedSubject();
        self::assertTrue($subject->isWithin('/someFolder/', '/someFolder/test.jpg'));
        self::assertTrue($subject->isWithin('/someFolder/', '/someFolder/subfolder/'));
    }

    #[Test]
    public function filesCanBeCopiedWithinStorage(): void
    {
        $fileContents = StringUtility::getUniqueId('content_');
        file_put_contents($this->baseDirectory . '/someFile', $fileContents);
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->copyFileWithinStorage('/someFile', '/targetFolder/', 'someFile');
        self::assertFileEquals($this->baseDirectory . '/someFile', $this->baseDirectory . '/targetFolder/someFile');
    }

    #[Test]
    public function filesCanBeMovedWithinStorage(): void
    {
        $fileContents = StringUtility::getUniqueId('content_');
        file_put_contents($this->baseDirectory . '/someFile', $fileContents);
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $newIdentifier = $subject->moveFileWithinStorage('/someFile', '/targetFolder/', 'file');
        self::assertEquals($fileContents, file_get_contents($this->baseDirectory . '/targetFolder/file'));
        self::assertFileDoesNotExist($this->baseDirectory . '/someFile');
        self::assertEquals('/targetFolder/file', $newIdentifier);
    }

    #[Test]
    public function fileMetadataIsChangedAfterMovingFile(): void
    {
        $fileContents = StringUtility::getUniqueId('content_');
        file_put_contents($this->baseDirectory . '/someFile', $fileContents);
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $newIdentifier = $subject->moveFileWithinStorage('/someFile', '/targetFolder/', 'file');
        $fileMetadata = $subject->getFileInfoByIdentifier($newIdentifier);
        self::assertEquals($newIdentifier, $fileMetadata['identifier']);
    }

    #[Test]
    public function renamingFilesChangesFilenameOnDiskInRootFolder(): void
    {
        file_put_contents($this->baseDirectory . '/file', '');
        $subject = $this->getDefaultInitializedSubject();
        $newIdentifier = $subject->renameFile('/file', 'newFile');
        self::assertFileDoesNotExist($this->baseDirectory . '/file');
        self::assertFalse($subject->fileExists('/file'));
        self::assertFileExists($this->baseDirectory . '/newFile');
        self::assertTrue($subject->fileExists('/newFile'));
        self::assertEquals('/newFile', $newIdentifier);
    }

    #[Test]
    public function renamingFilesChangesFilenameOnDiskInSubFolder(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        file_put_contents($this->baseDirectory . '/targetFolder/file', '');
        $subject = $this->getDefaultInitializedSubject();
        $newIdentifier = $subject->renameFile('/targetFolder/file', 'newFile');
        self::assertFileDoesNotExist($this->baseDirectory . '/targetFolder/file');
        self::assertFalse($subject->fileExists('/targetFolder/file'));
        self::assertFileExists($this->baseDirectory . '/targetFolder/newFile');
        self::assertTrue($subject->fileExists('/targetFolder/newFile'));
        self::assertEquals('/targetFolder/newFile', $newIdentifier);
    }

    #[Test]
    public function renamingFilesFailsIfTargetFileExists(): void
    {
        $this->expectException(ExistingTargetFileNameException::class);
        $this->expectExceptionCode(1320291063);
        mkdir($this->baseDirectory . '/targetFolder');
        file_put_contents($this->baseDirectory . '/targetFolder/file', '');
        file_put_contents($this->baseDirectory . '/targetFolder/newFile', '');
        $subject = $this->getDefaultInitializedSubject();
        $subject->renameFile('/targetFolder/file', 'newFile');
    }

    #[Test]
    public function renamingFilesChangesCaseOfFilenameOnDisk(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        file_put_contents($this->baseDirectory . '/targetFolder/file.txt', 'content');
        $subject = $this->getDefaultInitializedSubject();
        self::assertSame('/targetFolder/File.txt', $subject->renameFile('/targetFolder/file.txt', 'File.txt'));
        self::assertSame(['File.txt'], array_values(array_diff(scandir($this->baseDirectory . '/targetFolder'), ['.', '..'])));
        self::assertStringEqualsFile($this->baseDirectory . '/targetFolder/File.txt', 'content');
    }

    #[Test]
    public function renamingFilesFailsIfTargetFileWithOtherCaseExists(): void
    {
        file_put_contents($this->baseDirectory . '/file.txt', 'lower');
        file_put_contents($this->baseDirectory . '/File.txt', 'upper');
        if (count(array_diff(scandir($this->baseDirectory), ['.', '..'])) !== 2) {
            self::markTestSkipped('The file system of the test instance is not case-sensitive.');
        }
        $this->expectException(ExistingTargetFileNameException::class);
        $this->expectExceptionCode(1320291063);
        $this->getDefaultInitializedSubject()->renameFile('/file.txt', 'File.txt');
    }

    #[Test]
    public function renamingFoldersChangesCaseOfFolderNameOnDisk(): void
    {
        mkdir($this->baseDirectory . '/folder/sub', 0777, true);
        file_put_contents($this->baseDirectory . '/folder/sub/file.txt', 'content');
        $subject = $this->getDefaultInitializedSubject();
        self::assertSame(
            ['/folder/' => '/Folder/', '/folder/sub/' => '/Folder/sub/', '/folder/sub/file.txt' => '/Folder/sub/file.txt'],
            $subject->renameFolder('/folder/', 'Folder')
        );
        self::assertSame(['Folder'], array_values(array_diff(scandir($this->baseDirectory), ['.', '..'])));
        self::assertStringEqualsFile($this->baseDirectory . '/Folder/sub/file.txt', 'content');
    }

    #[Test]
    public function renamingFoldersFailsIfTargetFolderWithOtherCaseExists(): void
    {
        mkdir($this->baseDirectory . '/folder');
        if (is_dir($this->baseDirectory . '/Folder')) {
            self::markTestSkipped('The file system of the test instance is not case-sensitive.');
        }
        mkdir($this->baseDirectory . '/Folder');
        file_put_contents($this->baseDirectory . '/Folder/file.txt', 'content');
        try {
            $this->getDefaultInitializedSubject()->renameFolder('/folder/', 'Folder');
            self::fail('Renaming to an existing folder did not fail.');
        } catch (ExistingTargetFileNameException $e) {
            self::assertSame(1796761184, $e->getCode());
        }
        self::assertDirectoryExists($this->baseDirectory . '/folder');
        self::assertCount(2, array_diff(scandir($this->baseDirectory), ['.', '..']));
    }

    #[Test]
    public function renamingChangesCaseOfLongNames(): void
    {
        $name = str_repeat('a', 240);
        mkdir($this->baseDirectory . '/' . $name);
        file_put_contents($this->baseDirectory . '/' . $name . '/' . $name, 'content');
        $subject = $this->getDefaultInitializedSubject();
        $subject->renameFile('/' . $name . '/' . $name, strtoupper($name));
        $subject->renameFolder('/' . $name . '/', strtoupper($name));
        self::assertSame([strtoupper($name)], array_values(array_diff(scandir($this->baseDirectory), ['.', '..'])));
        self::assertSame([strtoupper($name)], array_values(array_diff(scandir($this->baseDirectory . '/' . strtoupper($name)), ['.', '..'])));
    }

    #[Test]
    public function renamingFoldersChangesFolderNameOnDiskInRootFolder(): void
    {
        mkdir($this->baseDirectory . '/someFolder');
        $subject = $this->getDefaultInitializedSubject();
        $mapping = $subject->renameFolder('/someFolder/', 'newFolder');
        self::assertFileDoesNotExist($this->baseDirectory . '/someFolder');
        self::assertFalse($subject->folderExists('/someFolder/'));
        self::assertFileExists($this->baseDirectory . '/newFolder');
        self::assertTrue($subject->folderExists('/newFolder/'));
        self::assertEquals('/newFolder/', $mapping['/someFolder/']);
    }

    #[Test]
    public function renamingFoldersChangesFolderNameOnDiskInSubFolder(): void
    {
        mkdir($this->baseDirectory . '/subFolder');
        mkdir($this->baseDirectory . '/subFolder/someFolder');
        $subject = $this->getDefaultInitializedSubject();
        $mapping = $subject->renameFolder('/subFolder/someFolder/', 'newFolder');
        self::assertFileDoesNotExist($this->baseDirectory . '/subFolder/someFolder');
        self::assertFalse($subject->folderExists('/subFolder/someFolder'));
        self::assertFileExists($this->baseDirectory . '/subFolder/newFolder');
        self::assertTrue($subject->folderExists('/subFolder/newFolder'));
        self::assertEquals('/subFolder/newFolder/', $mapping['/subFolder/someFolder/']);
    }

    #[Test]
    public function renameFolderReturnsCorrectMappingInformationForAllFiles(): void
    {
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file2', 'asdfg');
        mkdir($this->baseDirectory . '/sourceFolder/subFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/subFolder/file', 'asdfg');
        $subject = $this->getDefaultInitializedSubject();
        $mappingInformation = $subject->renameFolder('/sourceFolder/', 'newFolder');
        self::assertEquals('/newFolder/', $mappingInformation['/sourceFolder/']);
        self::assertEquals('/newFolder/file2', $mappingInformation['/sourceFolder/file2']);
        self::assertEquals('/newFolder/subFolder/file', $mappingInformation['/sourceFolder/subFolder/file']);
        self::assertEquals('/newFolder/subFolder/', $mappingInformation['/sourceFolder/subFolder/']);
    }

    #[Test]
    public function renameFolderRevertsRenamingIfFilenameMapCannotBeCreated(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1334160746);
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', 'asdfg');
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, ['createIdentifierMap'], [$driverConfiguration]);
        $subject->processConfiguration();
        $subject->expects($this->atLeastOnce())->method('createIdentifierMap')->will(
            $this->throwException(
                new FileOperationErrorException('testing', 1476045666)
            )
        );
        $subject->renameFolder('/sourceFolder/', 'newFolder');
        self::assertFileExists($this->baseDirectory . '/sourceFolder/file');
    }

    #[Test]
    public function isFolderEmptyReturnsTrueForEmptyFolder(): LocalDriver
    {
        mkdir($this->baseDirectory . '/emptyFolder');
        $subject = $this->getDefaultInitializedSubject();
        self::assertTrue($subject->isFolderEmpty('/emptyFolder/'));
        return $subject;
    }

    #[Test]
    public function isFolderEmptyReturnsFalseIfFolderHasFile(): void
    {
        mkdir($this->baseDirectory . '/folderWithFile');
        file_put_contents($this->baseDirectory . '/folderWithFile/someFile', '');
        $subject = $this->getDefaultInitializedSubject();
        self::assertFalse($subject->isFolderEmpty('/folderWithFile/'));
    }

    #[Test]
    public function isFolderEmptyReturnsFalseIfFolderHasSubfolder(): void
    {
        mkdir($this->baseDirectory . '/folderWithSubFolder');
        mkdir($this->baseDirectory . '/folderWithSubFolder/someFolder');
        $subject = $this->getDefaultInitializedSubject();
        self::assertFalse($subject->isFolderEmpty('/folderWithSubFolder/'));
    }

    #[Test]
    public function foldersCanBeMovedWithinStorage(): void
    {
        $fileContents = StringUtility::getUniqueId('content_');
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', $fileContents);
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->moveFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'someFolder');
        self::assertFileExists($this->baseDirectory . '/targetFolder/someFolder/');
        self::assertEquals($fileContents, file_get_contents($this->baseDirectory . '/targetFolder/someFolder/file'));
        self::assertFileDoesNotExist($this->baseDirectory . '/sourceFolder');
    }

    #[Test]
    public function moveFolderWithinStorageReturnsCorrectMappingInformationForAllFiles(): void
    {
        mkdir($this->baseDirectory . '/targetFolder');
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', 'asdfg');
        mkdir($this->baseDirectory . '/sourceFolder/subFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/subFolder/file', 'asdfg');
        $subject = $this->getDefaultInitializedSubject();
        $mappingInformation = $subject->moveFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'sourceFolder');
        self::assertEquals('/targetFolder/sourceFolder/file', $mappingInformation['/sourceFolder/file']);
        self::assertEquals('/targetFolder/sourceFolder/subFolder/file', $mappingInformation['/sourceFolder/subFolder/file']);
        self::assertEquals('/targetFolder/sourceFolder/subFolder/', $mappingInformation['/sourceFolder/subFolder/']);
    }

    #[Test]
    public function folderCanBeRenamedWhenMoving(): void
    {
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', StringUtility::getUniqueId('content_'));
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->moveFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'newFolder');
        self::assertFileExists($this->baseDirectory . '/targetFolder/newFolder/');
    }

    #[Test]
    public function copyFolderWithinStorageCopiesSingleFileToNewFolderName(): void
    {
        mkdir($this->baseDirectory . '/sourceFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/file', StringUtility::getUniqueId('name_'));
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->copyFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'newFolderName');
        self::assertTrue(is_file($this->baseDirectory . '/targetFolder/newFolderName/file'));
    }

    #[Test]
    public function copyFolderWithinStorageCopiesSingleSubFolderToNewFolderName(): void
    {
        mkdir($this->baseDirectory . '/sourceFolder');
        mkdir($this->baseDirectory . '/sourceFolder/subFolder');
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->copyFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'newFolderName');
        self::assertDirectoryExists($this->baseDirectory . '/targetFolder/newFolderName/subFolder');
    }

    #[Test]
    public function copyFolderWithinStorageCopiesFileInSingleSubFolderToNewFolderName(): void
    {
        mkdir($this->baseDirectory . '/sourceFolder');
        mkdir($this->baseDirectory . '/sourceFolder/subFolder');
        file_put_contents($this->baseDirectory . '/sourceFolder/subFolder/file', StringUtility::getUniqueId('content_'));
        mkdir($this->baseDirectory . '/targetFolder');
        $subject = $this->getDefaultInitializedSubject();
        $subject->copyFolderWithinStorage('/sourceFolder/', '/targetFolder/', 'newFolderName');
        self::assertTrue(is_file($this->baseDirectory . '/targetFolder/newFolderName/subFolder/file'));
    }

    /**
     * Every array splits into:
     * - String value fileName
     * - String value charset (none = '', utf-8, latin1, etc.)
     * - Expected result (cleaned fileName)
     */
    public static function sanitizeFileNameDataProvider(): array
    {
        // Generate string containing all characters for the utf-8 Latin-1 Supplement (U+0080 to U+00FF)
        // without U+0080 to U+009F: control characters
        // Based on http://www.utf8-chartable.de/unicode-utf8-table.pl
        $utf8Latin1Supplement = '';
        for ($i = 0xA0; $i <= 0xBF; $i++) {
            $utf8Latin1Supplement .= chr(0xC2) . chr($i);
        }
        for ($i = 0x80; $i <= 0xBF; $i++) {
            $utf8Latin1Supplement .= chr(0xC3) . chr($i);
        }
        return [
            // Characters ordered by ASCII table
            'allowed characters utf-8 (ASCII part)' => [
                '-.0123456789@ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz',
                '-.0123456789@ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz',
            ],
            // Characters ordered by ASCII table (except for space-character, because space-character ist trimmed)
            'replace special characters with _ (not allowed characters) utf-8 (ASCII part)' => [
                '! "#$%&\'()*+,/:;<=>?[\\]^`{|}~',
                '_____________________________',
            ],
            'utf-8 (Latin-1 Supplement)' => [
                $utf8Latin1Supplement,
                '________________________________ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ×ØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõö÷øùúûüýþÿ',
            ],
            'utf-8 but not in NFC (Canonical Composition)' => [
                hex2bin('667275cc88686e65757a6569746c696368656e'),
                'frühneuzeitlichen',
            ],
            'trim leading and tailing spaces utf-8' => [
                ' test.txt  ',
                'test.txt',
            ],
            'remove tailing dot' => [
                'test.txt.',
                'test.txt',
            ],
        ];
    }

    #[DataProvider('sanitizeFileNameDataProvider')]
    #[Test]
    public function sanitizeFileNameKeepsUnicodeCharacters(string $fileName, string $expectedResult): void
    {
        $subject = $this->getDefaultInitializedSubject();
        self::assertEquals($expectedResult, $subject->sanitizeFileName($fileName));
    }

    #[Test]
    public function sanitizeFileNameThrowsExceptionOnInvalidFileName(): void
    {
        $this->expectException(InvalidFileNameException::class);
        $this->expectExceptionCode(1320288991);
        $subject = $this->getDefaultInitializedSubject();
        $subject->sanitizeFileName('');
    }

    #[Test]
    public function applyFilterMethodsToDirectoryItemCallsFilterMethodIfClosure(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionCode(1463073434);
        $closure = static function () {
            throw new \Exception('I was called!', 1463073434);
        };
        $filterMethods = [
            $closure,
        ];
        $driverConfiguration = [
            'basePath' => $this->baseDirectory,
            'caseSensitive' => true,
        ];
        $subject = $this->getAccessibleMock(LocalDriver::class, null, [$driverConfiguration]);
        $subject->processConfiguration();
        $subject->_call('applyFilterMethodsToDirectoryItem', $filterMethods, '', '', '');
    }

    #[Test]
    public function filesWithInvisibleCharactersInTheirNameAreAccessible(): void
    {
        // Zero-width joiner, as in emoji sequences of file names created on a desktop
        $fileName = "family-\u{1F468}\u{200D}\u{1F469}.txt";
        file_put_contents($this->baseDirectory . '/' . $fileName, 'content');
        $subject = $this->getDefaultInitializedSubject();

        self::assertTrue($subject->fileExists('/' . $fileName));
        self::assertSame('content', $subject->getFileContents('/' . $fileName));
        self::assertSame(sha1('content'), $subject->hash('/' . $fileName, 'sha1'));
        self::assertSame(7, $subject->setFileContents('/' . $fileName, 'changed'));
        $copyIdentifier = $subject->copyFileWithinStorage('/' . $fileName, '/', 'copy-' . $fileName);
        self::assertStringEqualsFile($this->baseDirectory . $copyIdentifier, 'changed');
        self::assertTrue($subject->deleteFile('/' . $fileName));
        self::assertFileDoesNotExist($this->baseDirectory . '/' . $fileName);

        $folderName = "zero\u{200B}width";
        self::assertSame('/' . $folderName . '/', $subject->createFolder($folderName));
        self::assertTrue($subject->folderExists('/' . $folderName . '/'));
        self::assertTrue($subject->deleteFolder('/' . $folderName . '/'));
    }
}
