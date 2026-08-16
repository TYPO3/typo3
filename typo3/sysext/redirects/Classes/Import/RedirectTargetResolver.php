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

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Redirects\Import\Exception\UnresolvableRedirectTargetException;

/**
 * Resolves the target of an imported redirect against the routing, so that a real URL like
 * "https://example.com/products/shoes" is stored as "t3://page?uid=42&_language=1".
 *
 * This is what makes an imported redirect survive later slug changes of the target page.
 * A target that already names the page by its id or as a page link is taken as is.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectTargetResolver
{
    public function __construct(
        private SiteMatcher $siteMatcher,
        private SiteFinder $siteFinder,
        private LinkService $linkService,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @throws UnresolvableRedirectTargetException
     */
    public function resolve(RedirectImportItem $item, RedirectImportSettings $settings): RedirectImportItem
    {
        $target = trim($item->getTarget());
        if ($target === '') {
            throw new UnresolvableRedirectTargetException($this->label('error.targetEmpty'), 1797411987);
        }

        $pageReference = $this->parsePageReference($target);
        if ($pageReference !== null) {
            return $this->resolvePageReference($item, $target, ...$pageReference);
        }

        $url = $this->makeAbsolute($target, $settings);
        $request = new ServerRequest($url, 'GET');
        $routeResult = $this->siteMatcher->matchRequest($request);
        $site = $routeResult instanceof SiteRouteResult ? $routeResult->getSite() : null;

        // Only a target that belongs to no site of this installation may be stored as an
        // external URL. A target on one of our own domains that does not resolve to a page
        // is an error - storing it as an external URL would hide a broken import line.
        if (!$routeResult instanceof SiteRouteResult || !$site instanceof Site) {
            if ($this->isExternalUrl($target)) {
                return $item->withResolvedTarget($target, null, null);
            }

            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetWithoutSite', ['target' => $target]),
                1797411988
            );
        }

        try {
            $pageArguments = $site->getRouter()->matchRequest($request, $routeResult);
        } catch (RouteNotFoundException $e) {
            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetWithoutPage', ['target' => $target, 'site' => $site->getIdentifier()]),
                1797411990,
                $e
            );
        }
        if (!$pageArguments instanceof PageArguments) {
            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetWithoutPage', ['target' => $target, 'site' => $site->getIdentifier()]),
                1797411991
            );
        }
        $languageId = $routeResult->getLanguage()?->getLanguageId() ?? LanguageMarker::DEFAULT_LANGUAGE;

        // Built the same way SlugService builds the target of an auto created redirect, so
        // imported and auto created redirects are indistinguishable in the database.
        $targetLink = $this->linkService->asString([
            'type' => 'page',
            'pageuid' => $pageArguments->getPageId(),
            'parameters' => HttpUtility::buildQueryString(
                array_replace(['_language' => $languageId], $pageArguments->getRouteArguments())
            ),
        ]);

        return $item->withResolvedTarget($targetLink, $pageArguments->getPageId(), $languageId);
    }

    /**
     * A page id ("42") or a page link ("t3://page?uid=42&_language=1") already names the page,
     * so it is taken as is instead of being turned into a URL and routed. Routing it would
     * resolve a slug, and the id is what stays stable when that slug changes.
     *
     * @return array{0: int, 1: ?int, 2: array<string, mixed>, 3: ?string}|null page id, language id, further parameters, fragment
     */
    private function parsePageReference(string $target): ?array
    {
        if (MathUtility::canBeInterpretedAsInteger($target) && (int)$target > 0) {
            return [(int)$target, null, [], null];
        }
        if (!str_starts_with($target, 't3://page')) {
            return null;
        }

        $linkDetails = $this->linkService->resolve($target);
        if (($linkDetails['type'] ?? '') !== LinkService::TYPE_PAGE
            || !MathUtility::canBeInterpretedAsInteger($linkDetails['pageuid'] ?? null)
        ) {
            return null;
        }
        parse_str((string)($linkDetails['parameters'] ?? ''), $parameters);
        $languageId = isset($parameters['_language']) ? (int)$parameters['_language'] : null;
        unset($parameters['_language']);

        return [(int)$linkDetails['pageuid'], $languageId, $parameters, $linkDetails['fragment'] ?? null];
    }

    /**
     * @param array<string, mixed> $parameters
     * @throws UnresolvableRedirectTargetException
     */
    private function resolvePageReference(
        RedirectImportItem $item,
        string $target,
        int $pageId,
        ?int $languageId,
        array $parameters,
        ?string $fragment,
    ): RedirectImportItem {
        $page = $this->findPage($pageId);
        if ($page === null) {
            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetPageNotFound', ['page' => $pageId, 'target' => $target]),
                1797411984
            );
        }
        // A page translation is referenced by its default language page and the language.
        if ((int)$page['sys_language_uid'] > 0 && (int)$page['l10n_parent'] > 0) {
            $languageId ??= (int)$page['sys_language_uid'];
            $pageId = (int)$page['l10n_parent'];
        }
        $languageId ??= LanguageMarker::DEFAULT_LANGUAGE;

        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetPageWithoutSite', ['page' => $pageId, 'target' => $target]),
                1797411985
            );
        }
        try {
            $site->getLanguageById($languageId);
        } catch (\InvalidArgumentException) {
            throw new UnresolvableRedirectTargetException(
                $this->label('error.targetLanguageNotAvailable', ['language' => $languageId, 'target' => $target, 'site' => $site->getIdentifier()]),
                1797411986
            );
        }

        $linkDetails = [
            'type' => LinkService::TYPE_PAGE,
            'pageuid' => $pageId,
            'parameters' => HttpUtility::buildQueryString(array_replace(['_language' => $languageId], $parameters)),
        ];
        if ($fragment !== null && $fragment !== '') {
            $linkDetails['fragment'] = $fragment;
        }

        return $item->withResolvedTarget($this->linkService->asString($linkDetails), $pageId, $languageId);
    }

    /**
     * @return array{sys_language_uid: int, l10n_parent: int}|null
     */
    private function findPage(int $pageId): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $page = $queryBuilder
            ->select('sys_language_uid', 'l10n_parent')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return $page === false ? null : $page;
    }

    /**
     * A relative target such as "/new-page" carries no host, so it cannot be matched against
     * a site on its own. It is completed with the source host of the import, or - when that
     * is the wildcard - with the only site of the installation. Anything else stays ambiguous
     * and is rejected rather than guessed.
     */
    private function makeAbsolute(string $target, RedirectImportSettings $settings): string
    {
        if ($this->isExternalUrl($target)) {
            return $target;
        }

        $path = '/' . ltrim($target, '/');

        if ($settings->getSourceHost() !== '*') {
            return 'https://' . $settings->getSourceHost() . $path;
        }

        $sites = $this->siteFinder->getAllSites();
        if (count($sites) === 1) {
            $base = reset($sites)->getBase();
            return rtrim((string)$base, '/') . $path;
        }

        throw new UnresolvableRedirectTargetException(
            $this->label('error.targetAmbiguous', ['target' => $target]),
            1797411989
        );
    }

    private function isExternalUrl(string $target): bool
    {
        return str_starts_with($target, 'http://') || str_starts_with($target, 'https://');
    }

    private function label(string $key, array $arguments = []): string
    {
        return $this->getLanguageService()->label('redirects.modules.redirects_import:' . $key, $arguments);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
