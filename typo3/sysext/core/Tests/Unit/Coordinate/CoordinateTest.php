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

namespace TYPO3\CMS\Core\Tests\Unit\Coordinate;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CoordinateTest extends UnitTestCase
{
    #[Test]
    public function constructorStoresLatitudeAndLongitude(): void
    {
        $coordinate = new Coordinate(47.0707, 15.4395);
        self::assertSame(47.0707, $coordinate->latitude);
        self::assertSame(15.4395, $coordinate->longitude);
    }

    #[Test]
    public function fromArrayReadsShortKeys(): void
    {
        $coordinate = Coordinate::fromArray(['lat' => 47.0707, 'lng' => 15.4395]);
        self::assertSame(47.0707, $coordinate->latitude);
        self::assertSame(15.4395, $coordinate->longitude);
    }

    #[Test]
    public function fromStringParsesCommaSeparatedValue(): void
    {
        $coordinate = Coordinate::fromString('47.0707,15.4395');
        self::assertSame(47.0707, $coordinate->latitude);
        self::assertSame(15.4395, $coordinate->longitude);
    }

    public static function invalidStringDataProvider(): array
    {
        return [
            'non-numeric parts' => ['foo,bar'],
            'missing longitude' => ['47.0707'],
            'empty longitude' => ['47.0707,'],
            'too many parts' => ['47.0707,15.4395,3'],
        ];
    }

    #[DataProvider('invalidStringDataProvider')]
    #[Test]
    public function fromStringThrowsOnInvalidValue(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1790882108);
        Coordinate::fromString($value);
    }

    public static function invalidArrayDataProvider(): array
    {
        return [
            'missing lat' => [['lng' => 15.4395]],
            'missing lng' => [['lat' => 47.0707]],
            'non-numeric lat' => [['lat' => 'foo', 'lng' => 15.4395]],
            'null lng' => [['lat' => 47.0707, 'lng' => null]],
        ];
    }

    #[DataProvider('invalidArrayDataProvider')]
    #[Test]
    public function fromArrayThrowsOnInvalidValue(array $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1790882109);
        Coordinate::fromArray($value);
    }

    public static function tryFromDataProvider(): array
    {
        return [
            'json string' => ['{"lat":47.0707,"lng":15.4395}', [47.0707, 15.4395]],
            'json string with numeric strings' => ['{"lat":"47.0707","lng":"15.4395"}', [47.0707, 15.4395]],
            'comma string' => ['47.0707, 15.4395', [47.0707, 15.4395]],
            'array' => [['lat' => 47.0707, 'lng' => 15.4395], [47.0707, 15.4395]],
            'coordinate' => [new Coordinate(47.0707, 15.4395), [47.0707, 15.4395]],
            'null' => [null, null],
            'empty string' => ['', null],
            'whitespace' => ['  ', null],
            'garbage' => ['not-a-coordinate', null],
            'json without keys' => ['{"foo":1}', null],
            'json scalar' => ['47', null],
            'out of range json' => ['{"lat":200,"lng":0}', null],
            'out of range comma string' => ['0,181', null],
            'integer' => [47, null],
        ];
    }

    #[DataProvider('tryFromDataProvider')]
    #[Test]
    public function tryFromReturnsCoordinateOrNull(mixed $value, ?array $expected): void
    {
        $coordinate = Coordinate::tryFrom($value);
        if ($expected === null) {
            self::assertNull($coordinate);
            return;
        }
        self::assertInstanceOf(Coordinate::class, $coordinate);
        self::assertSame($expected, [$coordinate->latitude, $coordinate->longitude]);
    }

    public static function roundDataProvider(): array
    {
        return [
            'scale 6' => [6, [47.070712, -15.439501]],
            'scale 2' => [2, [47.07, -15.44]],
            'scale 0' => [0, [47.0, -15.0]],
            'negative scale is treated as 0' => [-1, [47.0, -15.0]],
            'scale is limited to 10' => [15, [47.0707123457, -15.4395005]],
        ];
    }

    #[DataProvider('roundDataProvider')]
    #[Test]
    public function roundRoundsToScale(int $scale, array $expected): void
    {
        $coordinate = new Coordinate(47.07071234567, -15.4395005)->round($scale);
        self::assertSame($expected, [$coordinate->latitude, $coordinate->longitude]);
    }

    #[Test]
    public function toArrayReturnsShortKeys(): void
    {
        self::assertSame(
            ['lat' => 47.0707, 'lng' => 15.4395],
            new Coordinate(47.0707, 15.4395)->toArray()
        );
    }

    #[Test]
    public function jsonEncodeUsesShortKeys(): void
    {
        self::assertSame(
            '{"lat":47.0707,"lng":15.4395}',
            json_encode(new Coordinate(47.0707, 15.4395))
        );
    }

    #[Test]
    public function toStringReturnsCommaSeparatedValue(): void
    {
        self::assertSame('47.0707,15.4395', (string)(new Coordinate(47.0707, 15.4395)));
    }

    public static function formatDataProvider(): array
    {
        return [
            'trailing zeros are removed' => [new Coordinate(48.2082, 16.3738), 6, '48.2082, 16.3738'],
            'whole numbers' => [new Coordinate(47.0, -15.0), 6, '47, -15'],
            'small values are not written as exponent' => [new Coordinate(0.00005, -0.00005), 6, '0.00005, -0.00005'],
            'values are rounded to the scale' => [new Coordinate(47.0757, 15.4344), 2, '47.08, 15.43'],
            'negative zero is written as zero' => [new Coordinate(-0.0000001, 0.0), 6, '0, 0'],
        ];
    }

    #[DataProvider('formatDataProvider')]
    #[Test]
    public function formatReturnsDecimalNotation(Coordinate $coordinate, int $scale, string $expected): void
    {
        self::assertSame($expected, $coordinate->format($scale));
    }

    #[Test]
    public function toStringDoesNotUseExponent(): void
    {
        self::assertSame('0.00005,-15', (string)(new Coordinate(0.00005, -15.0)));
    }

    #[Test]
    public function constructorThrowsOnOutOfRangeLatitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1790882106);
        new Coordinate(91.0, 0.0);
    }

    #[Test]
    public function constructorThrowsOnOutOfRangeLongitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1790882107);
        new Coordinate(0.0, 181.0);
    }

    public static function constructorThrowsOnNotANumberDataProvider(): array
    {
        return [
            'latitude' => [NAN, 0.0],
            'longitude' => [0.0, NAN],
        ];
    }

    #[DataProvider('constructorThrowsOnNotANumberDataProvider')]
    #[Test]
    public function constructorThrowsOnNotANumber(float $latitude, float $longitude): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797882832);
        new Coordinate($latitude, $longitude);
    }
}
