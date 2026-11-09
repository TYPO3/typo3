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

namespace TYPO3\CMS\Lowlevel\Tests\Unit\Inspector\Tui\Fixtures;

use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableTree;

final readonly class TestTree implements BrowsableTree
{
    /**
     * @param list<BrowsableEntry> $entries
     * @param \Closure(string): mixed $load
     */
    public function __construct(
        private string $title,
        private array $entries,
        private \Closure $load,
        private bool $supportsLabels = true,
    ) {}

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getEntries(): array
    {
        return $this->entries;
    }

    public function load(string $identifier): mixed
    {
        return ($this->load)($identifier);
    }

    public function supportsLabels(): bool
    {
        return $this->supportsLabels;
    }
}
