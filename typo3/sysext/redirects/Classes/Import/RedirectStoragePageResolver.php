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

namespace TYPO3\CMS\Redirects\Import;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Resolves the page an imported redirect is stored on.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectStoragePageResolver
{
    public function __construct(
        private SiteFinder $siteFinder,
    ) {}

    /**
     * Redirects are stored on the root page of their site, the same way SlugService does it
     * for auto created redirects. Falls back to the site of the source host, and finally to
     * the root level for an external target on the wildcard host.
     */
    public function resolve(RedirectImportItem $item): int
    {
        if ($item->getPageId() !== null) {
            try {
                return $this->siteFinder->getSiteByPageId($item->getPageId())->getRootPageId();
            } catch (SiteNotFoundException) {
                // Fall through to the source host below.
            }
        }

        $host = $item->getSourceHost();
        if ($host !== '' && $host !== '*') {
            foreach ($this->siteFinder->getAllSites() as $site) {
                foreach ($site->getAllLanguages() as $language) {
                    if ($language->getBase()->getHost() === $host) {
                        return $site->getRootPageId();
                    }
                }
            }
        }

        return 0;
    }
}
