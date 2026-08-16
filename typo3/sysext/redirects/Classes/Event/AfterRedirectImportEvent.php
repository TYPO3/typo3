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

namespace TYPO3\CMS\Redirects\Event;

use TYPO3\CMS\Redirects\Import\RedirectImportItem;
use TYPO3\CMS\Redirects\Import\RedirectImportSettings;

/**
 * Dispatched after a redirect import has been written, with the final state of every line.
 *
 * Read only - the import is done at this point. Meant for logging, reporting or sending
 * out a notification about what an import did.
 */
final readonly class AfterRedirectImportEvent
{
    /**
     * @param list<RedirectImportItem> $items
     */
    public function __construct(
        private array $items,
        private RedirectImportSettings $settings,
    ) {}

    /**
     * @return list<RedirectImportItem>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getSettings(): RedirectImportSettings
    {
        return $this->settings;
    }
}
