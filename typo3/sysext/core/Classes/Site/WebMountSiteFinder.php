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

namespace TYPO3\CMS\Core\Site;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * This class finds the sites that a backend user has access to through the web mounts.
 * A non-admin backend user has access to a site if one of these conditions is true:
 *
 * - The site root page is a web mount or is below a web mount.
 * - The site contains a web mount.
 *
 * A page belongs to the nearest site root page in its root line. Thus, a web mount in
 * a nested site does not give access to the outer site.
 *
 * @internal
 */
final readonly class WebMountSiteFinder
{
    public function __construct(
        private SiteFinder $siteFinder,
        private PageAncestryResolver $pageAncestryResolver,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @return array<string, Site>
     */
    public function getSitesForBackendUser(BackendUserAuthentication $backendUser): array
    {
        $sites = $this->siteFinder->getAllSites();
        if ($backendUser->isAdmin()) {
            return $sites;
        }
        $webMounts = $backendUser->getWebmounts();
        if ($webMounts === []) {
            return [];
        }
        $identifiersOfSitesContainingWebMounts = array_filter(array_map($this->findSiteIdentifier(...), $webMounts), is_string(...));
        $sitesContainingWebMounts = array_intersect_key($sites, array_flip($identifiersOfSitesContainingWebMounts));
        $otherSites = array_diff_key($sites, $sitesContainingWebMounts);
        $rootPages = $this->findRootPages($otherSites);
        // isInWebMount() then gets the ancestries of the site root pages from the cache
        $this->pageAncestryResolver->preload(array_keys($rootPages), (int)$backendUser->workspace);
        return $sitesContainingWebMounts + array_filter(
            $otherSites,
            static fn(Site $site): bool => isset($rootPages[$site->getRootPageId()])
                && $backendUser->isInWebMount($rootPages[$site->getRootPageId()]) !== null,
        );
    }

    private function findSiteIdentifier(int $pageId): ?string
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier();
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    /**
     * Finds the site root pages with the fields that isInWebMount() needs.
     *
     * @param array<string, Site> $sites
     * @return array<int, array<string, mixed>> The pages with the page ID as key
     */
    private function findRootPages(array $sites): array
    {
        $rootPageIds = array_map(static fn(Site $site): int => $site->getRootPageId(), array_values($sites));
        if ($rootPageIds === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $queryBuilder
            ->select('uid', 't3ver_oid', 'sys_language_uid', 'l10n_parent')
            ->from('pages')
            ->where($queryBuilder->expr()->in(
                'uid',
                $queryBuilder->createNamedParameter($rootPageIds, Connection::PARAM_INT_ARRAY)
            ))
            ->executeQuery()
            ->fetchAllAssociative();
        return array_column($rows, null, 'uid');
    }
}
