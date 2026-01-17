<?php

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

namespace TYPO3\CMS\Core\Tests\Unit\DataHandling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\MovedPositionResolver;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MovedPositionResolverTest extends UnitTestCase
{
    public static function resolveReturnsMovedPositionsDataProvider(): array
    {
        return [
            'no records' => [[], []],
            'single record' => [[5], []],
            'unchanged order' => [[1, 2, 3], []],
            'unchanged order with gaps' => [[2, 7, 9], []],
            'first record moved to the end' => [[2, 3, 1], [2 => true]],
            'last record moved to the top' => [[3, 1, 2], [0 => true]],
            'record moved in the middle of a longer list' => [[1, 4, 2, 3, 5], [1 => true]],
            'neighbours swapped' => [[2, 1, 3], [0 => true]],
            'reversed order keeps one record' => [[3, 2, 1], [0 => true, 1 => true]],
            'equal former values count as unmoved' => [[0, 0, 0], []],
            'keys are kept' => [[1 => 2, 4 => 3, 6 => 1], [6 => true]],
        ];
    }

    #[Test]
    #[DataProvider('resolveReturnsMovedPositionsDataProvider')]
    public function resolveReturnsMovedPositions(array $formerSortingValues, array $expected): void
    {
        self::assertSame($expected, MovedPositionResolver::resolve($formerSortingValues));
    }
}
