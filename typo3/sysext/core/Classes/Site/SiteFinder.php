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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\Event\SiteConfigurationChangedEvent;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Domain\Page;
use TYPO3\CMS\Core\Domain\PageAncestry;
use TYPO3\CMS\Core\Exception\Page\PageNotFoundException;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Is used in backend and frontend for all places where to read / identify sites and site languages.
 */
readonly class SiteFinder
{
    private const string CACHE_IDENTIFIER_ROOT_ID_TO_IDENTIFIER = 'sites-root-id-to-identifier';

    public function __construct(
        private SiteConfiguration $siteConfiguration,
        #[Autowire(service: 'cache.runtime')]
        private FrontendInterface $runtimeCache,
    ) {}

    /**
     * Return a list of all configured sites
     *
     * @return Site[]
     */
    public function getAllSites(bool $useCache = true): array
    {
        return $this->siteConfiguration->getAllExistingSites($useCache);
    }

    /**
     * Find a site by given root page id
     *
     * @param int $rootPageId the page ID (default language)
     * @throws SiteNotFoundException
     * @internal only for usage in some places for managing Site Configuration, might be removed without further notice
     */
    public function getSiteByRootPageId(int $rootPageId): Site
    {
        return $this->findSiteByRootPageId($rootPageId)
            ?? throw new SiteNotFoundException('No site found for root page id ' . $rootPageId, 1521668882);
    }

    /**
     * Find a site by given identifier
     *
     * @throws SiteNotFoundException
     */
    public function getSiteByIdentifier(string $identifier): Site
    {
        $sites = $this->siteConfiguration->getAllExistingSites();
        if (isset($sites[$identifier])) {
            return $sites[$identifier];
        }
        throw new SiteNotFoundException('No site found for identifier ' . $identifier, 1521716628);
    }

    /**
     * Traverses the rootline of a page up until a Site was found.
     *
     * The rootline is resolved with RootlineUtility, unless it is handed in: as the ancestry
     * of the page from PageAncestryResolver::resolve(), for example to find the site of a
     * deleted page or of a page in a workspace in the backend, or as rootline array with the
     * rows ordered from the page up to the root level.
     *
     * @param PageAncestry|array<int, array<string, mixed>>|null $rootLine
     * @param string|null $mountPointParameter
     * @throws SiteNotFoundException
     */
    public function getSiteByPageId(int $pageId, PageAncestry|array|null $rootLine = null, ?string $mountPointParameter = null): Site
    {
        if ($pageId === 0) {
            // page uid 0 has no root line. We don't need to ask the root line resolver to know that.
            $rootLine = [];
        }
        if ($rootLine === null && ($mountPointParameter ?? '') === '') {
            // The nearest site in the root line of a site root page is always the page itself
            $site = $this->findSiteByRootPageId($pageId);
            if ($site !== null) {
                return $site;
            }
        }
        if ($rootLine === null) {
            try {
                $rootLine = GeneralUtility::makeInstance(RootlineUtility::class, $pageId, (string)$mountPointParameter)->get();
            } catch (PageNotFoundException) {
                // Usually when a page was hidden or disconnected
                // This could be improved by handing in a Context object and decide whether hidden pages
                // Should be linkable too
                $rootLine = [];
            }
        }
        $sites = $this->siteConfiguration->getAllExistingSites();
        $mapping = $this->getRootPageIdToIdentifierMapping();
        $invalidSites = [];
        foreach ($this->siteConfiguration->getInvalidSites() as $identifier => $invalidSite) {
            if ($invalidSite['rootPageId'] !== null) {
                $invalidSites[$invalidSite['rootPageId']] = $identifier;
            }
        }
        $pageIdsInRootLine = $rootLine instanceof PageAncestry
            ? $rootLine->getPageIds()
            : array_map(static fn(array $pageInRootLine): int => (int)($pageInRootLine['uid'] ?? 0), $rootLine);
        foreach ($pageIdsInRootLine as $pageIdInRootLine) {
            if (isset($mapping[$pageIdInRootLine], $sites[$mapping[$pageIdInRootLine]])) {
                return $sites[$mapping[$pageIdInRootLine]];
            }
            // Pages of an invalid site must not be resolved to a site further up in the root line
            if (isset($invalidSites[$pageIdInRootLine])) {
                throw new SiteNotFoundException(
                    'Site "' . $invalidSites[$pageIdInRootLine] . '" of page ' . $pageId . ' is invalid',
                    1792566786
                );
            }
        }
        throw new SiteNotFoundException('No site found in root line of page ' . $pageId, 1521716622);
    }

    /**
     * Finds the site of an already resolved page. Only the root line of its parent page
     * is needed, which is usually already known when rendering menus or links.
     *
     * @throws SiteNotFoundException
     */
    public function getSiteByPage(Page $page, string $mountPointParameter = ''): Site
    {
        $pageId = $page->getPageId();
        if ($mountPointParameter !== '') {
            return $this->getSiteByPageId($pageId, null, $mountPointParameter);
        }
        $site = $this->findSiteByRootPageId($pageId);
        if ($site !== null) {
            return $site;
        }
        $rootLine = [['uid' => $pageId]];
        if ($page->getPid() > 0) {
            try {
                $rootLine = [...$rootLine, ...GeneralUtility::makeInstance(RootlineUtility::class, $page->getPid())->get()];
            } catch (PageNotFoundException) {
                // Usually when the parent page was hidden or disconnected
            }
        }
        return $this->getSiteByPageId($pageId, $rootLine);
    }

    #[AsEventListener(event: SiteConfigurationChangedEvent::class)]
    public function siteConfigurationChanged(): void
    {
        $this->runtimeCache->remove(self::CACHE_IDENTIFIER_ROOT_ID_TO_IDENTIFIER);
    }

    private function findSiteByRootPageId(int $pageId): ?Site
    {
        if ($pageId <= 0) {
            return null;
        }
        $identifier = $this->getRootPageIdToIdentifierMapping()[$pageId] ?? null;
        return $identifier === null ? null : ($this->siteConfiguration->getAllExistingSites()[$identifier] ?? null);
    }

    private function getRootPageIdToIdentifierMapping(): array
    {
        $mapping = $this->runtimeCache->get(self::CACHE_IDENTIFIER_ROOT_ID_TO_IDENTIFIER);
        if (is_array($mapping)) {
            return $mapping;
        }
        $sites = $this->siteConfiguration->getAllExistingSites();
        $mapping = [];
        foreach ($sites as $identifier => $site) {
            $mapping[$site->getRootPageId()] = $identifier;
        }
        $this->runtimeCache->set(self::CACHE_IDENTIFIER_ROOT_ID_TO_IDENTIFIER, $mapping);
        return $mapping;
    }
}
