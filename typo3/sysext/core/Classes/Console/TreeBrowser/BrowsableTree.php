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
 * What the interactive browser shows: a top level of named entries, each holding
 * data that is loaded when the entry is needed. The browser turns objects into
 * arrays and translates label references itself.
 *
 * @internal
 */
interface BrowsableTree
{
    /**
     * Heading of the top level, e.g. "Providers" or "Backend routes".
     */
    public function getTitle(): string;

    /**
     * @return list<BrowsableEntry> the top level in display order
     */
    public function getEntries(): array;

    /**
     * The data of one top-level entry, any value. Throws if the entry cannot be shown,
     * the message of the exception is shown to the user.
     */
    public function load(string $identifier): mixed;

    /**
     * Whether the data holds label references that "L" can switch to their translation.
     */
    public function supportsLabels(): bool;
}
