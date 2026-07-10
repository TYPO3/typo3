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

namespace TYPO3\CMS\Core\Coordinate;

use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Immutable value object holding a latitude/longitude pair.
 *
 * Used by the TCA type "coordinate". The pair is persisted as JSON with the
 * short keys "lat" and "lng" in a single database column.
 */
final readonly class Coordinate implements \JsonSerializable, \Stringable
{
    /**
     * Number of decimal digits of latitude and longitude, used if the TCA option
     * "scale" is not set. 6 digits are a precision of about 11 centimeters.
     */
    public const int DEFAULT_SCALE = 6;

    public const int MAXIMUM_SCALE = 10;

    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if (is_nan($latitude) || is_nan($longitude)) {
            throw new \InvalidArgumentException('Latitude and longitude must be numbers, NAN given.', 1797882832);
        }
        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new \InvalidArgumentException(
                'Latitude must be between -90 and 90, "' . $latitude . '" given.',
                1790882106
            );
        }
        if ($longitude < -180.0 || $longitude > 180.0) {
            throw new \InvalidArgumentException(
                'Longitude must be between -180 and 180, "' . $longitude . '" given.',
                1790882107
            );
        }
    }

    /**
     * @param array{lat?: mixed, lng?: mixed} $data
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        if (!is_numeric($data['lat'] ?? null) || !is_numeric($data['lng'] ?? null)) {
            throw new \InvalidArgumentException(
                'A coordinate needs numeric "lat" and "lng" values.',
                1790882109
            );
        }
        return new self((float)$data['lat'], (float)$data['lng']);
    }

    /**
     * Parses a "<latitude>,<longitude>" string.
     *
     * @throws \InvalidArgumentException
     */
    public static function fromString(string $value): self
    {
        $parts = array_map(trim(...), explode(',', $value));
        if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            throw new \InvalidArgumentException(
                'A coordinate string must be "<latitude>,<longitude>", "' . $value . '" given.',
                1790882108
            );
        }
        return new self((float)$parts[0], (float)$parts[1]);
    }

    /**
     * Creates a coordinate from any of its supported representations: a
     * Coordinate, a {"lat":..,"lng":..} array or JSON string, or a
     * "<latitude>,<longitude>" string. Returns null for empty or invalid input,
     * including out-of-range values.
     */
    public static function tryFrom(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }
        try {
            return match (true) {
                is_array($value) => self::fromArray($value),
                is_string($value) => self::fromString($value),
                default => null,
            };
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Returns the coordinate rounded to $scale decimal digits, limited to 0 to MAXIMUM_SCALE.
     */
    public function round(int $scale): self
    {
        $scale = MathUtility::forceIntegerInRange($scale, 0, self::MAXIMUM_SCALE);
        return new self(round($this->latitude, $scale), round($this->longitude, $scale));
    }

    /**
     * @return array{lat: float, lng: float}
     */
    public function toArray(): array
    {
        return ['lat' => $this->latitude, 'lng' => $this->longitude];
    }

    /**
     * @return array{lat: float, lng: float}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Returns "<latitude>, <longitude>" in decimal notation for display, rounded
     * to $scale decimal digits and without trailing zeros.
     */
    public function format(int $scale = self::DEFAULT_SCALE): string
    {
        return $this->formatNumber($this->latitude, $scale) . ', ' . $this->formatNumber($this->longitude, $scale);
    }

    public function __toString(): string
    {
        return $this->formatNumber($this->latitude, self::MAXIMUM_SCALE) . ',' . $this->formatNumber($this->longitude, self::MAXIMUM_SCALE);
    }

    private function formatNumber(float $number, int $scale): string
    {
        $scale = MathUtility::forceIntegerInRange($scale, 0, self::MAXIMUM_SCALE);
        $formatted = number_format($number, $scale, '.', '');
        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }
        return $formatted === '-0' ? '0' : $formatted;
    }
}
