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

namespace TYPO3\CMS\Install\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ProcessedFileRepository;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Install\Service\Typo3tempFileService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class Typo3tempFileServiceTest extends UnitTestCase
{
    #[Test]
    public function getStatsFromStorageByUidSetsNameOnlyForNonLocalStorage(): void
    {
        $processingFolder = self::createStub(Folder::class);
        $processingFolder->method('getIdentifier')->willReturn('/_processed/');

        $localStorage = self::createStub(ResourceStorage::class);
        $localStorage->method('getProcessingFolder')->willReturn($processingFolder);
        $localStorage->method('getDriverType')->willReturn('Local');

        $s3Storage = self::createStub(ResourceStorage::class);
        $s3Storage->method('getProcessingFolder')->willReturn($processingFolder);
        $s3Storage->method('getDriverType')->willReturn('Aws3');
        $s3Storage->method('getName')->willReturn('My S3 Storage');

        $storageRepositoryMock = self::createStub(StorageRepository::class);
        $storageRepositoryMock->method('findByUid')->willReturnMap([
            [1, $localStorage],
            [2, $s3Storage],
        ]);

        $processedFileRepositoryMock = self::createStub(ProcessedFileRepository::class);
        $subject = new Typo3tempFileService($processedFileRepositoryMock, $storageRepositoryMock);

        self::assertNull($subject->getStatsFromStorageByUid(1)['name']);
        self::assertSame('My S3 Storage', $subject->getStatsFromStorageByUid(2)['name']);
    }

    #[Test]
    public function clearAssetsFolderThrowsWithInvalidPath(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1501781453);
        $processedFileRepositoryMock = $this->getMockBuilder(ProcessedFileRepository::class)->disableOriginalConstructor()->getMock();
        $storageRepositoryMock = $this->getMockBuilder(StorageRepository::class)->disableOriginalConstructor()->getMock();
        $subject = new Typo3tempFileService($processedFileRepositoryMock, $storageRepositoryMock);
        $subject->clearAssetsFolder('../foo');
    }

    #[Test]
    public function clearAssetsFolderThrowsIfPathDoesNotStartWithTypotempAssets(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1501781453);
        $processedFileRepositoryMock = $this->getMockBuilder(ProcessedFileRepository::class)->disableOriginalConstructor()->getMock();
        $storageRepositoryMock = $this->getMockBuilder(StorageRepository::class)->disableOriginalConstructor()->getMock();
        $subject = new Typo3tempFileService($processedFileRepositoryMock, $storageRepositoryMock);
        $subject->clearAssetsFolder('typo3temp/foo');
    }
}
