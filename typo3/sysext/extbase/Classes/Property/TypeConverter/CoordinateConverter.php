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

namespace TYPO3\CMS\Extbase\Property\TypeConverter;

use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfigurationInterface;

/**
 * Converter which transforms a JSON string or "lat,lng" string to a Coordinate object.
 */
class CoordinateConverter extends AbstractTypeConverter
{
    /**
     * @param string $source
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function convertFrom(
        $source,
        string $targetType,
        array $convertedChildProperties = [],
        ?PropertyMappingConfigurationInterface $configuration = null
    ): Coordinate|Error|null {
        $source = trim((string)$source);
        if ($source === '') {
            return null;
        }
        return Coordinate::tryFrom($source)
            ?? new Error('"%s" is not a valid coordinate.', 1790882110, [$source]);
    }
}
