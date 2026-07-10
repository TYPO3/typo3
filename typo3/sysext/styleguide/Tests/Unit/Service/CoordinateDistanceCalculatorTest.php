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

namespace TYPO3\CMS\Styleguide\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Styleguide\Service\CoordinateDistanceCalculator;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CoordinateDistanceCalculatorTest extends UnitTestCase
{
    public static function getDistanceInKilometersDataProvider(): array
    {
        return [
            'Copenhagen to Düsseldorf' => [new Coordinate(55.6761, 12.5683), new Coordinate(51.2277, 6.7735), 625.575],
            'same place' => [new Coordinate(47.0707, 15.4395), new Coordinate(47.0707, 15.4395), 0.0],
            'half the equator' => [new Coordinate(0.0, 0.0), new Coordinate(0.0, 180.0), 20015.114],
            'pole to pole' => [new Coordinate(90.0, 0.0), new Coordinate(-90.0, 0.0), 20015.114],
        ];
    }

    #[DataProvider('getDistanceInKilometersDataProvider')]
    #[Test]
    public function getDistanceInKilometersReturnsGreatCircleDistance(Coordinate $origin, Coordinate $target, float $expected): void
    {
        $subject = new CoordinateDistanceCalculator();
        self::assertEqualsWithDelta($expected, $subject->getDistanceInKilometers($origin, $target), 0.001);
        self::assertEqualsWithDelta($expected, $subject->getDistanceInKilometers($target, $origin), 0.001);
    }

    #[Test]
    public function getDistanceInMilesConvertsKilometers(): void
    {
        $distance = new CoordinateDistanceCalculator()->getDistanceInMiles(new Coordinate(55.6761, 12.5683), new Coordinate(51.2277, 6.7735));
        self::assertEqualsWithDelta(388.714, $distance, 0.001);
    }

    public static function formatAsGeographicPositionDataProvider(): array
    {
        return [
            'north east' => [new Coordinate(55.6761, 12.5683), '55° 40′ 34.0″ N, 12° 34′ 5.9″ E'],
            'south east' => [new Coordinate(-33.8688, 151.2093), '33° 52′ 7.7″ S, 151° 12′ 33.5″ E'],
            'north west' => [new Coordinate(40.7128, -74.006), '40° 42′ 46.1″ N, 74° 0′ 21.6″ W'],
            'origin' => [new Coordinate(0.0, 0.0), '0° 0′ 0.0″ N, 0° 0′ 0.0″ E'],
            'seconds rounded up to the next degree' => [new Coordinate(47.99999999, -0.99999999), '48° 0′ 0.0″ N, 1° 0′ 0.0″ W'],
        ];
    }

    #[DataProvider('formatAsGeographicPositionDataProvider')]
    #[Test]
    public function formatAsGeographicPositionReturnsDegreesMinutesSeconds(Coordinate $coordinate, string $expected): void
    {
        self::assertSame($expected, new CoordinateDistanceCalculator()->formatAsGeographicPosition($coordinate));
    }
}
