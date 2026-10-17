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

namespace TYPO3\CMS\Core\Tests\Unit\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\MimeTypeCollection;
use TYPO3\CMS\Core\Resource\MimeTypeDetector;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MimeTypeDetectorTest extends UnitTestCase
{
    #[Test]
    public function extensionLookupsMatchTheMimeTypeMap(): void
    {
        $map = new MimeTypeCollection()->getMap();
        $extensions = [];
        foreach ($map as $availableExtensions) {
            foreach ($availableExtensions as $extension) {
                $extensions[$extension] = true;
            }
        }

        $subject = new MimeTypeDetector();
        foreach ($extensions as $extension => $_) {
            $extension = (string)$extension;
            $expectedMimeTypes = [];
            foreach ($map as $mimeType => $availableExtensions) {
                if (in_array($extension, $availableExtensions, true)) {
                    $expectedMimeTypes[] = $mimeType;
                }
            }
            self::assertSame($expectedMimeTypes, $subject->getMimeTypesForFileExtension($extension), $extension);
            self::assertSame($expectedMimeTypes, $subject->getMimeTypesForFileExtension(strtoupper($extension)), $extension);
        }
    }

    public static function unknownExtensionsDataProvider(): array
    {
        return [
            'empty' => [''],
            'unknown' => ['unknown-extension'],
            'leading dot' => ['.pdf'],
            'leading space' => [' pdf'],
            'trailing space' => ['pdf '],
            'MIME type' => ['application/pdf'],
            'null byte' => ["pdf\0"],
            'non-ASCII' => ['pďf'],
        ];
    }

    #[DataProvider('unknownExtensionsDataProvider')]
    #[Test]
    public function unknownExtensionsReturnAnEmptyArray(string $extension): void
    {
        self::assertSame([], new MimeTypeDetector()->getMimeTypesForFileExtension($extension));
    }

    #[Test]
    public function mimeTypeLookupsMatchTheMimeTypeMap(): void
    {
        $subject = new MimeTypeDetector();
        foreach (new MimeTypeCollection()->getMap() as $mimeType => $extensions) {
            self::assertSame($extensions, $subject->getFileExtensionsForMimeType($mimeType), $mimeType);
            self::assertSame($extensions, $subject->getFileExtensionsForMimeType(strtoupper($mimeType)), $mimeType);
        }
        self::assertSame([], $subject->getFileExtensionsForMimeType(''));
        self::assertSame([], $subject->getFileExtensionsForMimeType('application/unknown-type'));
    }
}
