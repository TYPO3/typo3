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
 * Where the interactive browser was left with "q".
 *
 * @internal
 */
final readonly class BrowserResult
{
    /**
     * @param list<string|int> $path top-level identifier first, then the keys down to the selected entry
     * @param bool $labels whether labels were translated when leaving
     */
    public function __construct(
        public array $path,
        public bool $labels,
    ) {}
}
