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

namespace TYPO3\CMS\Extbase\Tests\Unit\Utility;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Extbase\Utility\TypeHandlingUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TypeHandlingUtilityTest extends UnitTestCase
{
    public static function parseTypeReturnsCoordinateClassNamesDataProvider(): array
    {
        return [
            'value object' => ['\\' . Coordinate::class, Coordinate::class],
            'class name starting with Coordinate' => ['CoordinateSystem', 'CoordinateSystem'],
            'vendor name starting with Coordinate' => ['\\CoordinateVendor\\Domain\\Model\\Place', 'CoordinateVendor\\Domain\\Model\\Place'],
        ];
    }

    #[DataProvider('parseTypeReturnsCoordinateClassNamesDataProvider')]
    #[Test]
    public function parseTypeReturnsCoordinateClassNames(string $type, string $expected): void
    {
        self::assertSame(['type' => $expected, 'elementType' => null], TypeHandlingUtility::parseType($type));
    }
}
