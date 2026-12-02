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

namespace TYPO3\CMS\Redirects\Service;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\Page\PageNotFoundException;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\Exception\InvalidPathException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScriptFactory;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use TYPO3\CMS\Frontend\Aspect\PreviewAspect;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageInformationFactory;
use TYPO3\CMS\Frontend\Typolink\AbstractTypolinkBuilder;
use TYPO3\CMS\Frontend\Typolink\TypolinkBuilderInterface;
use TYPO3\CMS\Frontend\Typolink\UnableToLinkException;
use TYPO3\CMS\Redirects\Event\BeforeRedirectMatchDomainEvent;

/**
 * Creates a proper URL to redirect from a matched redirect of a request
 *
 * @internal due to some possible refactorings
 */
readonly class RedirectService
{
    public function __construct(
        private RedirectCacheService $redirectCacheService,
        private LinkService $linkService,
        private SiteFinder $siteFinder,
        private EventDispatcherInterface $eventDispatcher,
        private PageInformationFactory $pageInformationFactory,
        private FrontendTypoScriptFactory $frontendTypoScriptFactory,
        #[Autowire(service: 'cache.typoscript')]
        private PhpFrontend $typoScriptCache,
        private LoggerInterface $logger,
        private TypoLinkCodecService $typoLinkCodecService,
        private PageTsConfigFactory $pageTsConfigFactory,
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Checks against all available redirects "flat" or "regexp", and against starttime/endtime
     */
    public function matchRedirect(string $domain, string $path, string $query = ''): ?array
    {
        $path = rawurldecode($path);
        // Check if the domain matches, or if there is a
        // redirect fitting for any domain
        foreach ([$domain, '*'] as $domainName) {
            $matchedRedirect = $this->eventDispatcher->dispatch(
                new BeforeRedirectMatchDomainEvent(
                    $domain,
                    $path,
                    $query,
                    $domainName,
                )
            )->getMatchedRedirect();
            if ($matchedRedirect !== null && $matchedRedirect !== []) {
                return $matchedRedirect;
            }
            $redirects = $this->fetchRedirects($domainName);
            if (empty($redirects)) {
                continue;
            }

            // check if a flat redirect matches with the Query applied
            if (!empty($query)) {
                // Brackets in query parameters (e.g. "tx_ext[action]") are percent-encoded in the request,
                // while redirect records may contain them literally.
                $queryVariants = array_unique([
                    ltrim($query, '?'),
                    str_ireplace(['%5B', '%5D'], ['[', ']'], ltrim($query, '?')),
                ]);
                foreach ($queryVariants as $queryVariant) {
                    $pathWithQuery = rtrim($path, '/') . '?' . $queryVariant;
                    if (!empty($redirects['respect_query_parameters'][$pathWithQuery])) {
                        if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['respect_query_parameters'][$pathWithQuery])) {
                            return $matchedRedirect;
                        }
                    } else {
                        $pathWithQueryAndSlash = rtrim($path, '/') . '/?' . $queryVariant;
                        if (!empty($redirects['respect_query_parameters'][$pathWithQueryAndSlash])) {
                            if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['respect_query_parameters'][$pathWithQueryAndSlash])) {
                                return $matchedRedirect;
                            }
                        }
                    }
                }
            }

            // check if a flat redirect matches
            if (!empty($redirects['flat'][rtrim($path, '/') . '/'])) {
                if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['flat'][rtrim($path, '/') . '/'])) {
                    return $matchedRedirect;
                }
            }

            // @todo Evaluate if regexp patterns could be validated on creation/edit to give feedback on creation.
            // check all regex redirects respecting query arguments
            if (!empty($redirects['regexp_query_parameters'])) {
                $allRegexps = array_keys($redirects['regexp_query_parameters']);
                $regExpPath = $path;
                if (!empty($query)) {
                    $regExpPath .= '?' . ltrim($query, '?');
                }
                foreach ($allRegexps as $regexp) {
                    $matchResult = @preg_match((string)$regexp, $regExpPath);
                    if ($matchResult > 0) {
                        if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['regexp_query_parameters'][$regexp])) {
                            return $matchedRedirect;
                        }
                        continue;
                    }

                    // Log invalid regular expression
                    if ($matchResult === false) {
                        $this->logger->warning('Invalid regex in redirect', ['regex' => $regexp]);
                    }
                }
            }

            // @todo Evaluate if regexp patterns could be validated on creation/edit to give feedback on creation.
            // check all redirects that are registered as regex
            if (!empty($redirects['regexp_flat'])) {
                $allRegexps = array_keys($redirects['regexp_flat']);
                $regExpPath = $path;
                if (!empty($query)) {
                    $regExpPath .= '?' . ltrim($query, '?');
                }
                foreach ($allRegexps as $regexp) {
                    $matchResult = @preg_match((string)$regexp, $regExpPath);
                    if ($matchResult > 0) {
                        if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['regexp_flat'][$regexp])) {
                            return $matchedRedirect;
                        }
                        continue;
                    }

                    // Log invalid regular expression
                    if ($matchResult === false) {
                        $this->logger->warning('Invalid regex in redirect', ['regex' => $regexp]);
                    }
                }

                // We need a second match run to evaluate against path only, even when query parameters where
                // provided to ensure regexp without query parameters in mind are still processed.
                // We need to do this only if there are query parameters in the request, otherwise first
                // preg_match would have found it.
                if (!empty($query)) {
                    foreach ($allRegexps as $regexp) {
                        $matchResult = @preg_match((string)$regexp, $path);
                        if ($matchResult > 0) {
                            if ($matchedRedirect = $this->getFirstActiveRedirectFromPossibleRedirects($redirects['regexp_flat'][$regexp])) {
                                return $matchedRedirect;
                            }
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Check if a redirect record matches the starttime and endtime and disable restrictions
     *
     * @return bool whether the redirect is active and should be used for redirecting the current request
     */
    protected function isRedirectActive(array $redirectRecord): bool
    {
        return !$redirectRecord['disabled'] && $redirectRecord['starttime'] <= $GLOBALS['SIM_ACCESS_TIME']
               && (!$redirectRecord['endtime'] || $redirectRecord['endtime'] >= $GLOBALS['SIM_ACCESS_TIME']);
    }

    /**
     * Fetches all redirects from cache, with fallback to rebuild cache from the DB if caches was empty,
     * grouped by the domain does NOT take starttime/endtime into account, as it is cached.
     */
    protected function fetchRedirects(string $sourceHost): array
    {
        return $this->redirectCacheService->getRedirects($sourceHost);
    }

    /**
     * Check if the current request is actually a redirect, and then process the redirect.
     *
     * @return array the link details from the linkService
     */
    protected function resolveLinkDetailsFromLinkTarget(string $redirectTarget): array
    {
        try {
            $linkDetails = $this->linkService->resolve($redirectTarget);
            // Having the `typoLinkParameter` in the linkDetails is required, if the linkDetails are used to generate
            // an url out of it. Therefore, this should be set in `getUriFromCustomLinkDetails()` before calling the
            // LinkBuilder->build() method. We have a really tight execution context here, so we can safely set it here
            // for now.
            // @todo This simply reflects the used value to resolve the details. Other places in core set this to the
            //       array before building an url. This looks kind of unfinished. We should check, if we should not set
            //       that linkDetail value directly in the LinkService()->resolve() method generally.
            $linkDetails['typoLinkParameter'] = $redirectTarget;
            switch ($linkDetails['type']) {
                case LinkService::TYPE_URL:
                    // all set up, nothing to do
                    break;
                case LinkService::TYPE_FILE:
                    $file = $linkDetails['file'];
                    if ($file instanceof File) {
                        $linkDetails['url'] = $file->getPublicUrl();
                    }
                    break;
                case LinkService::TYPE_FOLDER:
                    $folder = $linkDetails['folder'];
                    if ($folder instanceof Folder) {
                        $linkDetails['url'] = $folder->getPublicUrl();
                    }
                    break;
                case LinkService::TYPE_UNKNOWN:
                    // If $redirectTarget could not be resolved, we can only assume $redirectTarget with leading '/'
                    // as relative redirect and try to resolve it with enriched information from current request.
                    // That ensures that regexp redirects ending in replaceRegExpCaptureGroup(), but also ensures
                    // that relative urls are not left as unknown file here.
                    if (str_starts_with($redirectTarget, '/')) {
                        $linkDetails = [
                            'type' => LinkService::TYPE_URL,
                            'url' => $redirectTarget,
                        ];
                    }
                    break;
                default:
                    // we have to return the link details without having a "URL" parameter
            }
        } catch (InvalidPathException $e) {
            return [];
        }

        return $linkDetails;
    }

    public function getTargetUrl(array $matchedRedirect, ServerRequestInterface $request): ?UriInterface
    {
        $site = $request->getAttribute('site');
        $uri = $request->getUri();
        $keepQueryParameters = (bool)($matchedRedirect['keep_query_parameters'] ?? false);
        $this->logger->debug('Found a redirect to process', ['redirect' => $matchedRedirect]);
        $linkParameterParts = $this->typoLinkCodecService->decode((string)$matchedRedirect['target']);
        $redirectTarget = $linkParameterParts['url'];
        $linkDetails = $this->resolveLinkDetailsFromLinkTarget($redirectTarget);
        $this->logger->debug('Resolved link details for redirect', ['details' => $linkDetails]);
        $additionalParams = trim((string)($linkParameterParts['additionalParams'] ?? ''), '?&');
        // Do this for files, folders, external URLs or relative urls
        if (!empty($linkDetails['url'])) {
            if ($matchedRedirect['is_regexp'] ?? false) {
                $linkDetails = $this->replaceRegExpCaptureGroup($matchedRedirect, $uri, $linkDetails);
            }

            $url = new Uri($linkDetails['url']);
            if ($matchedRedirect['force_https']) {
                $url = $url->withScheme('https');
            }
            $url = $this->addQueryParams($keepQueryParameters ? $uri->getQuery() : '', $additionalParams, $url);

            if (!$url->getHost()) {
                $url = $url->withHost($uri->getHost());
            }
            return $url;
        }
        $queryParams = $keepQueryParameters ? $request->getQueryParams() : [];
        parse_str($additionalParams, $additionalQueryParams);
        $queryParams = array_replace_recursive($queryParams, $additionalQueryParams);
        $site = $this->resolveSite($linkDetails, $site);
        // If it's a record or page, then boot up and use typolink
        return $this->getUriFromCustomLinkDetails(
            $matchedRedirect,
            $site,
            $linkDetails,
            $queryParams,
            $request
        );
    }

    /**
     * If no site is given, try to find a valid site for the target page or record
     */
    protected function resolveSite(array $linkDetails, ?SiteInterface $site): ?SiteInterface
    {
        if ($site !== null && !$site instanceof NullSite) {
            return $site;
        }
        $linkType = $linkDetails['type'] ?? '';
        if ($linkType === LinkService::TYPE_PAGE) {
            try {
                return $this->siteFinder->getSiteByPageId((int)$linkDetails['pageuid']);
            } catch (SiteNotFoundException $e) {
                return new NullSite();
            }
        }
        if ($linkType === LinkService::TYPE_RECORD) {
            return $this->resolveSiteOfRecord((string)($linkDetails['identifier'] ?? ''), (int)($linkDetails['uid'] ?? 0));
        }
        return $site;
    }

    /**
     * The frontend for the redirect is booted on the site root page, so DatabaseRecordLinkBuilder
     * resolves the table of a record link with the page TSconfig of that page. A site qualifies
     * if its linkHandler configuration points to a table containing the record within that site.
     * A record outside of any site, like in a shared storage folder, is linked by the only site
     * mapping the identifier to its table, and by none if several sites do.
     */
    private function resolveSiteOfRecord(string $identifier, int $uid): SiteInterface
    {
        if ($identifier === '' || $uid <= 0) {
            return new NullSite();
        }
        $recordPidsByTable = [];
        $sitesMappingRecordOutsideOfSites = [];
        foreach ($this->siteFinder->getAllSites() as $candidateSite) {
            $table = $this->getRecordLinkTable($candidateSite, $identifier);
            if ($table === null) {
                continue;
            }
            if (!array_key_exists($table, $recordPidsByTable)) {
                $recordPidsByTable[$table] = $this->getPidOfRecord($table, $uid);
            }
            if ($recordPidsByTable[$table] === null) {
                continue;
            }
            try {
                $recordSite = $this->siteFinder->getSiteByPageId($recordPidsByTable[$table]);
            } catch (SiteNotFoundException) {
                $sitesMappingRecordOutsideOfSites[] = $candidateSite;
                continue;
            }
            if ($recordSite->getIdentifier() === $candidateSite->getIdentifier()) {
                return $recordSite;
            }
        }
        if (count($sitesMappingRecordOutsideOfSites) === 1) {
            return $sitesMappingRecordOutsideOfSites[0];
        }
        return new NullSite();
    }

    private function getRecordLinkTable(SiteInterface $site, string $identifier): ?string
    {
        try {
            $rootLine = GeneralUtility::makeInstance(RootlineUtility::class, $site->getRootPageId())->get();
        } catch (PageNotFoundException) {
            return null;
        }
        ksort($rootLine);
        $pageTsConfig = $this->pageTsConfigFactory->create($rootLine, $site)->getPageTsConfigArray();
        $table = (string)($pageTsConfig['TCEMAIN.']['linkHandler.'][$identifier . '.']['configuration.']['table'] ?? '');
        if ($table === '' || !$this->tcaSchemaFactory->has($table)) {
            return null;
        }
        return $table;
    }

    private function getPidOfRecord(string $table, int $uid): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $pid = $queryBuilder
            ->select('pid')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
        return $pid === false ? null : (int)$pid;
    }

    /**
     * Adds query parameters to a Uri object. A parameter that is overruled is
     * replaced at its position, so that no application reads it instead, and
     * every other pair of the kept query stays as it is written.
     */
    protected function addQueryParams(string $keptQuery, string $additionalParams, Uri $url): UriInterface
    {
        // New query parameters overrule the ones that should be kept
        $newPairs = [...explode('&', $additionalParams), ...explode('&', $url->getQuery())];
        $url = $url->withQuery($keptQuery);
        foreach ($newPairs as $pair) {
            if ($pair === '') {
                continue;
            }
            $nameAndValue = explode('=', $pair, 2);
            try {
                $url = HttpUtility::withQueryParameter($url, urldecode($nameAndValue[0]), urldecode($nameAndValue[1] ?? ''));
            } catch (\InvalidArgumentException) {
                // PHP does not read the name, so the pair overrules nothing and is kept as it is written
                $pair = str_replace('#', '%23', $pair);
                $url = $url->withQuery($url->getQuery() === '' ? $pair : $url->getQuery() . '&' . $pair);
            }
        }
        return $url;
    }

    /**
     * Called when TypoScriptis available, so typolink is used to generate the URL
     */
    protected function getUriFromCustomLinkDetails(array $redirectRecord, ?SiteInterface $site, array $linkDetails, array $queryParams, ServerRequestInterface $originalRequest): ?UriInterface
    {
        if (!isset($linkDetails['type'], $GLOBALS['TYPO3_CONF_VARS']['FE']['typolinkBuilder'][$linkDetails['type']])) {
            return null;
        }
        if ($site === null || $site instanceof NullSite) {
            return null;
        }
        $builderType = $GLOBALS['TYPO3_CONF_VARS']['FE']['typolinkBuilder'][$linkDetails['type']];
        $contentObjectRenderer = $this->bootFrontendController($site, $queryParams, $originalRequest);
        if ($builderType && is_subclass_of($builderType, TypolinkBuilderInterface::class)) {
            /** @var TypolinkBuilderInterface $linkBuilder */
            $linkBuilder = GeneralUtility::makeInstance($builderType);
            $configuration = [
                'parameter' => (string)$redirectRecord['target'],
                'forceAbsoluteUrl' => true,
                'linkAccessRestrictedPages' => true,
            ];
            if ($redirectRecord['force_https']) {
                $configuration['forceAbsoluteUrl.']['scheme'] = 'https';
            }
            if ($queryParams !== []) {
                $configuration['additionalParams'] = HttpUtility::buildQueryString($queryParams, '&');
            }
            // bootFrontendController() attached page information and TypoScript to a clone of the
            // request and handed that clone to the ContentObjectRenderer. Link builders need those
            // attributes as well, so the enriched request is taken from there instead of using the
            // untouched $originalRequest.
            $request = $contentObjectRenderer->getRequest()->withAttribute('currentContentObject', $contentObjectRenderer);
            try {
                $result = $linkBuilder->buildLink($linkDetails, $configuration, $request);
                $this->cleanupContext();
                return new Uri($result->getUrl());
            } catch (UnableToLinkException $e) {
                $this->cleanupContext();
                return null;
            }
        } else {
            // @deprecated since TYPO3 v14.0, will be removed in TYPO3 v15.0 - however this code is kept without
            // a trigger_error() to not SPAM deprecation logs via redirects.
            if (!is_subclass_of($builderType, AbstractTypolinkBuilder::class)) {
                throw new \RuntimeException('Single link builder must extend AbstractTypolinkBuilder', 1646504471);
            }
            $linkBuilder = GeneralUtility::makeInstance($builderType);
            try {
                $configuration = [
                    'parameter' => (string)$redirectRecord['target'],
                    'forceAbsoluteUrl' => true,
                    'linkAccessRestrictedPages' => true,
                ];
                if ($redirectRecord['force_https']) {
                    $configuration['forceAbsoluteUrl.']['scheme'] = 'https';
                }
                if ($queryParams !== []) {
                    $configuration['additionalParams'] = HttpUtility::buildQueryString($queryParams, '&');
                }
                $result = $linkBuilder->_build($linkDetails, '', '', $configuration, $originalRequest, $contentObjectRenderer);
                $this->cleanupContext();
                return new Uri($result->getUrl());
            } catch (UnableToLinkException) {
                $this->cleanupContext();
                return null;
            }
        }
    }

    /**
     * Finishing booting up, after that the following properties are available.
     *
     * Instantiating is done by the middleware stack (see Configuration/RequestMiddlewares.php)
     * so a link to a page can be generated.
     *
     * @todo: This messes quite a bit with dependencies here. RedirectService is called by an early middleware
     *        *before* state has been set up at all. The code thus has to hop through various loops later middlewares
     *        would usually do.
     */
    protected function bootFrontendController(SiteInterface $site, array $queryParams, ServerRequestInterface $originalRequest): ContentObjectRenderer
    {
        $context = GeneralUtility::makeInstance(Context::class);
        $context->setAspect('frontend.preview', new PreviewAspect());
        $cacheInstruction = $originalRequest->getAttribute('frontend.cache.instruction', new CacheInstruction());
        $originalRequest = $originalRequest->withAttribute('frontend.cache.instruction', $cacheInstruction);
        $queryParamsFromRequest = $originalRequest->getQueryParams();
        $mergedQueryParams = array_merge($queryParams, $queryParamsFromRequest);
        $originalRequest = $originalRequest->withQueryParams($mergedQueryParams);
        $pageArguments = new PageArguments($site->getRootPageId(), '0', []);
        $originalRequest = $originalRequest->withAttribute('routing', $pageArguments)->withAttribute('site', $site);
        $pageInformation = $this->pageInformationFactory->create($originalRequest);
        $originalRequest = $originalRequest->withAttribute('frontend.page.information', $pageInformation);
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $language = $originalRequest->getAttribute('language') ?? $originalRequest->getAttribute('site')->getDefaultLanguage();
        if ($language->hasCustomTypo3Language()) {
            $locale = GeneralUtility::makeInstance(Locales::class)->createLocale($language->getTypo3Language());
        } else {
            $locale = $language->getLocale();
        }
        $pageRenderer->setLanguage($locale, $originalRequest);
        $expressionMatcherVariables = $this->getExpressionMatcherVariables($site, $originalRequest);
        $frontendTypoScript = $this->frontendTypoScriptFactory->createSettingsAndSetupConditions(
            $site,
            $pageInformation->getSysTemplateRows(),
            // $originalRequest does not contain site ...
            $expressionMatcherVariables,
            $this->typoScriptCache,
        );
        // Note, that we need the full TypoScript setup array, which is required for links created by
        // DatabaseRecordLinkBuilder.
        $frontendTypoScript = $this->frontendTypoScriptFactory->createSetupConfigOrFullSetup(
            true,
            $frontendTypoScript,
            $site,
            $pageInformation->getSysTemplateRows(),
            $expressionMatcherVariables,
            '0',
            $this->typoScriptCache,
            null
        );
        $newRequest = $originalRequest->withAttribute('frontend.typoscript', $frontendTypoScript);
        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($newRequest);
        $contentObjectRenderer->start($newRequest->getAttribute('frontend.page.information')->getPageRecord(), 'pages');
        return $contentObjectRenderer;
    }

    private function getExpressionMatcherVariables(SiteInterface $site, ServerRequestInterface $request): array
    {
        $pageInformation = $request->getAttribute('frontend.page.information');
        $topDownRootLine = $pageInformation->getRootLine();
        $localRootline = $pageInformation->getLocalRootLine();
        ksort($topDownRootLine);
        return [
            'request' => $request,
            'pageId' => $pageInformation->getId(),
            'page' => $pageInformation->getPageRecord(),
            'fullRootLine' => $topDownRootLine,
            'localRootLine' => $localRootline,
            'site' => $site,
            'siteLanguage' => $request->getAttribute('language'),
        ];
    }

    protected function replaceRegExpCaptureGroup(array $matchedRedirect, UriInterface $uri, array $linkDetails): array
    {
        $uriToCheck = rawurldecode($uri->getPath());
        if (($matchedRedirect['respect_query_parameters'] ?? false) && $uri->getQuery()) {
            $uriToCheck .= '?' . rawurldecode($uri->getQuery());
        }
        $matchResult = @preg_match($matchedRedirect['source_path'], $uriToCheck, $matches);
        if ($matchResult > 0) {
            foreach ($matches as $key => $val) {
                if (!str_contains($linkDetails['url'], '$' . $key)) {
                    continue;
                }
                // Unsafe regexp captching group may lead to adding query parameters to result url, which we need
                // to prevent here, thus throwing everything beginning with ? away
                if (str_contains($val, '?')) {
                    $val = explode('?', $val, 2)[0];
                    $this->logger->warning(
                        sprintf(
                            'Unsafe captching group regex in redirect #%s, including query parameters in matched group',
                            $matchedRedirect['uid'] ?? 0
                        ),
                        ['regex' => $matchedRedirect['source_path']]
                    );
                }
                $linkDetails['url'] = str_replace('$' . $key, $val, $linkDetails['url']);
            }
        }
        return $linkDetails;
    }

    /**
     * Checks all possible redirects and return the first possible and active redirect if available.
     */
    protected function getFirstActiveRedirectFromPossibleRedirects(array $possibleRedirects): ?array
    {
        foreach ($possibleRedirects as $possibleRedirect) {
            if ($this->isRedirectActive($possibleRedirect)) {
                return $possibleRedirect;
            }
        }

        return null;
    }

    /**
     * @todo: Needs to vanish. The existence of this method is a side-effect of the technical debt that
     *        a context has to be set up for link generation, see the comment on bootFrontendController()
     *        for more details.
     */
    private function cleanupContext(): void
    {
        $context = GeneralUtility::makeInstance(Context::class);
        $context->unsetAspect('language');
        $context->unsetAspect('typoscript');
        $context->unsetAspect('frontend.preview');
    }
}
