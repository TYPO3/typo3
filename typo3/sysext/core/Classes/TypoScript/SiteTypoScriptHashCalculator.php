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

namespace TYPO3\CMS\Core\TypoScript;

use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\Entity\SiteTypoScript;

/**
 * Calculates a hash of everything a site contributes to frontend TypoScript: its settings,
 * its TypoScript files and its sets. Identifiers of cache entries that contain TypoScript
 * of a site, or content rendered with it, need to include this hash.
 *
 * @internal
 */
final readonly class SiteTypoScriptHashCalculator
{
    /**
     * Sites created from the cached site configuration carry the hash already, it is only
     * calculated for sites that have been created in a different way. Returns an empty string
     * if the site can not contribute TypoScript, for example a NullSite.
     */
    public function getHash(SiteInterface $site): string
    {
        if (!$site instanceof Site) {
            return '';
        }
        return $site->getTypoScriptHash() ?? $this->calculate($site->getSettings(), $site->getTypoScript(), $site->getSets());
    }

    /**
     * @param list<string> $sets
     */
    public function calculate(SiteSettings $settings, ?SiteTypoScript $typoScript, array $sets): string
    {
        return HashAlgo::canonicalize()->hash(serialize([
            $settings->getAll(),
            $typoScript?->constants,
            $typoScript?->setup,
            $sets,
        ]));
    }
}
