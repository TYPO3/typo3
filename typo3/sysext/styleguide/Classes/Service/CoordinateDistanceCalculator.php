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

namespace TYPO3\CMS\Styleguide\Service;

use TYPO3\CMS\Core\Coordinate\Coordinate;

/**
 * Geographic helpers for the coordinate distance demo plugins.
 *
 * @internal
 */
final readonly class CoordinateDistanceCalculator
{
    /**
     * Mean earth radius in kilometers (IUGG)
     */
    private const float EARTH_RADIUS = 6371.0088;

    private const float KILOMETERS_PER_MILE = 1.609344;

    /**
     * Great-circle distance between two coordinates in kilometers, using the haversine formula.
     */
    public function getDistanceInKilometers(Coordinate $origin, Coordinate $target): float
    {
        $originLatitude = deg2rad($origin->latitude);
        $targetLatitude = deg2rad($target->latitude);
        $latitudeDelta = $targetLatitude - $originLatitude;
        $longitudeDelta = deg2rad($target->longitude - $origin->longitude);

        $haversine = sin($latitudeDelta / 2) ** 2
            + cos($originLatitude) * cos($targetLatitude) * sin($longitudeDelta / 2) ** 2;
        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($haversine)));
    }

    public function getDistanceInMiles(Coordinate $origin, Coordinate $target): float
    {
        return $this->getDistanceInKilometers($origin, $target) / self::KILOMETERS_PER_MILE;
    }

    /**
     * Formats a coordinate as geographic position in degrees, minutes and seconds,
     * e.g. 55° 40′ 34.0″ N, 12° 34′ 5.9″ E.
     */
    public function formatAsGeographicPosition(Coordinate $coordinate): string
    {
        return $this->formatAngle($coordinate->latitude, 'N', 'S')
            . ', ' . $this->formatAngle($coordinate->longitude, 'E', 'W');
    }

    private function formatAngle(float $angle, string $positiveHemisphere, string $negativeHemisphere): string
    {
        $tenthsOfSeconds = (int)round(abs($angle) * 36000);
        $degrees = intdiv($tenthsOfSeconds, 36000);
        $minutes = intdiv($tenthsOfSeconds % 36000, 600);
        $seconds = ($tenthsOfSeconds % 600) / 10;
        $hemisphere = $angle < 0 ? $negativeHemisphere : $positiveHemisphere;
        return sprintf('%d° %d′ %.1f″ %s', $degrees, $minutes, $seconds, $hemisphere);
    }
}
