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
 * Dispatched for every line of a redirect import, before source and target are analyzed.
 *
 * Allows to rewrite source or target - project specific normalization of trailing slashes,
 * legacy domains or path prefixes - or to discard a line by setting a final state on it.
 */
final class ModifyRedirectImportItemEvent
{
    public function __construct(
        private RedirectImportItem $item,
        private readonly RedirectImportSettings $settings,
    ) {}

    public function getItem(): RedirectImportItem
    {
        return $this->item;
    }

    public function setItem(RedirectImportItem $item): void
    {
        $this->item = $item;
    }

    public function getSettings(): RedirectImportSettings
    {
        return $this->settings;
    }
}
