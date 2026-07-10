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

namespace TYPO3\CMS\Extbase\Tests\Unit\Property\TypeConverter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Property\TypeConverter\CoordinateConverter;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CoordinateConverterTest extends UnitTestCase
{
    #[Test]
    public function convertFromJsonStringReturnsCoordinate(): void
    {
        $result = new CoordinateConverter()->convertFrom('{"lat":47.0707,"lng":15.4395}', Coordinate::class);
        self::assertInstanceOf(Coordinate::class, $result);
        self::assertSame(47.0707, $result->latitude);
    }

    #[Test]
    public function convertFromCommaStringReturnsCoordinate(): void
    {
        $result = new CoordinateConverter()->convertFrom('47.0707,15.4395', Coordinate::class);
        self::assertInstanceOf(Coordinate::class, $result);
        self::assertSame(15.4395, $result->longitude);
    }

    #[Test]
    public function convertFromEmptyStringReturnsNull(): void
    {
        self::assertNull(new CoordinateConverter()->convertFrom('', Coordinate::class));
    }

    public static function invalidSourceDataProvider(): array
    {
        return [
            'non-numeric comma string' => ['foo,bar'],
            'garbage' => ['not-a-coordinate'],
            'out of range json' => ['{"lat":200,"lng":0}'],
            'out of range comma string' => ['0,181'],
        ];
    }

    #[DataProvider('invalidSourceDataProvider')]
    #[Test]
    public function convertFromInvalidSourceReturnsError(string $source): void
    {
        $result = new CoordinateConverter()->convertFrom($source, Coordinate::class);
        self::assertInstanceOf(Error::class, $result);
        self::assertSame(1790882110, $result->getCode());
    }
}
