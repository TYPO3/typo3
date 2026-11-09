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

namespace TYPO3\CMS\Core\Console\TreeBrowser;

/**
 * One entry of the top level of a BrowsableTree.
 *
 * @internal
 */
final readonly class BrowsableEntry
{
    /**
     * @param string $label shown above the preview of the entry, empty for none
     * @param string $groupLabel heading above the entry, entries of one group follow each other
     */
    public function __construct(
        public string $identifier,
        public string $label = '',
        public string $groupLabel = '',
    ) {}
}
