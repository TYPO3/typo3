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

namespace TYPO3\CMS\Styleguide\TcaDataGenerator\FieldGenerator;

use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Styleguide\TcaDataGenerator\FieldGeneratorInterface;

/**
 * Generate data for type=coordinate fields
 *
 * @internal
 */
final class TypeCoordinate extends AbstractFieldGenerator implements FieldGeneratorInterface
{
    protected array $matchArray = [
        'fieldConfig' => [
            'config' => [
                'type' => 'coordinate',
            ],
        ],
    ];

    /**
     * The value is returned as an array, as the JSON column encodes it on write.
     */
    public function generate(array $data): array
    {
        $latitude = round(mt_rand(-9000, 9000) / 100, 4);
        $longitude = round(mt_rand(-18000, 18000) / 100, 4);
        return new Coordinate($latitude, $longitude)->toArray();
    }
}
