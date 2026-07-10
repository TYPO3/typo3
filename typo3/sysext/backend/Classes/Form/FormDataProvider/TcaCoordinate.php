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

namespace TYPO3\CMS\Backend\Form\FormDataProvider;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Core\Coordinate\Coordinate;

/**
 * Decode the stored JSON value of type=coordinate columns into a lat/lng pair
 * that CoordinateElement can render into its two number inputs.
 */
#[Autoconfigure(public: true)]
final class TcaCoordinate implements FormDataProviderInterface
{
    public function addData(array $result): array
    {
        foreach ($result['processedTca']['columns'] as $fieldName => $fieldConfig) {
            if (($fieldConfig['config']['type'] ?? '') !== 'coordinate') {
                continue;
            }
            $coordinate = Coordinate::tryFrom($result['databaseRow'][$fieldName] ?? null);
            $result['processedTca']['columns'][$fieldName]['config']['coordinate'] = $coordinate?->toArray()
                ?? ['lat' => null, 'lng' => null];
        }
        return $result;
    }
}
