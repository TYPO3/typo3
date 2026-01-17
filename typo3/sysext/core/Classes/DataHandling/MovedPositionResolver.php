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

namespace TYPO3\CMS\Core\DataHandling;

/**
 * Tells the records of a sorted list that were moved from those that are only renumbered.
 *
 * @internal not part of TYPO3 Core API.
 */
final class MovedPositionResolver
{
    /**
     * The records that keep their order relative to each other form the longest non-decreasing
     * subsequence of the former sorting values. All other records were moved. Records with equal
     * former sorting values count as unmoved, because their former order is unknown.
     *
     * @param array<int, int> $formerSortingValues Former sorting values in the new order, keyed by new position
     * @return array<int, true> New positions of the moved records
     */
    public static function resolve(array $formerSortingValues): array
    {
        $positions = array_keys($formerSortingValues);
        $values = array_values($formerSortingValues);
        // Index of the smallest last value of a subsequence, keyed by the length of the subsequence - 1
        $tails = [];
        $predecessors = [];
        foreach ($values as $index => $value) {
            $low = 0;
            $high = count($tails);
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                if ($values[$tails[$middle]] <= $value) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            $predecessors[$index] = $low > 0 ? $tails[$low - 1] : null;
            $tails[$low] = $index;
        }
        $moved = array_fill_keys($positions, true);
        $index = $tails === [] ? null : $tails[count($tails) - 1];
        while ($index !== null) {
            unset($moved[$positions[$index]]);
            $index = $predecessors[$index];
        }
        return $moved;
    }
}
