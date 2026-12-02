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

namespace TYPO3\CMS\Core\DataHandling\ItemTree;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The "treeConfig" of a field, after page TSconfig, site settings and markers
 * of the starting points were applied.
 */
final readonly class ItemTreeConfiguration
{
    public const int DEFAULT_MAX_LEVELS = 4;

    /**
     * @param list<string> $startingPoints Identifiers of the nodes shown as roots, all top-level nodes if empty
     * @param int $maxLevels Number of levels shown below the roots
     * @param list<int> $nonSelectableLevels Levels whose nodes cannot be selected, 0 for the roots
     */
    public function __construct(
        public array $startingPoints = [],
        public int $maxLevels = self::DEFAULT_MAX_LEVELS,
        public array $nonSelectableLevels = [],
        public bool $expandAll = false,
        public bool $showHeader = false,
        public string $parentField = '',
        public string $childrenField = '',
    ) {}

    public static function fromArray(array $treeConfig): self
    {
        $appearance = $treeConfig['appearance'] ?? [];
        return new self(
            startingPoints: array_values(array_unique(GeneralUtility::trimExplode(',', (string)($treeConfig['startingPoints'] ?? ''), true))),
            maxLevels: isset($appearance['maxLevels']) ? (int)$appearance['maxLevels'] : self::DEFAULT_MAX_LEVELS,
            nonSelectableLevels: GeneralUtility::intExplode(',', (string)($appearance['nonSelectableLevels'] ?? ''), true),
            expandAll: (bool)($appearance['expandAll'] ?? false),
            showHeader: (bool)($appearance['showHeader'] ?? false),
            parentField: (string)($treeConfig['parentField'] ?? ''),
            childrenField: (string)($treeConfig['childrenField'] ?? ''),
        );
    }
}
