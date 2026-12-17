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

namespace TYPO3\CMS\Core\Error\PageErrorHandler;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Controller\ErrorPageController;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Http\Application;
use TYPO3\CMS\Frontend\Middleware\ContentSecurityPolicyHeaders;

/**
 * Renders the content of a page to be displayed (also in relation to language etc)
 * This is typically configured via the "Sites configuration" module in the backend.
 */
class PageContentErrorHandler implements PageErrorHandlerInterface
{
    protected const MAX_REDIRECTS = 5;

    protected int $statusCode;
    protected array $errorHandlerConfiguration;
    protected int $pageUid = 0;
    protected Application $application;
    protected ResponseFactoryInterface $responseFactory;
    protected SiteFinder $siteFinder;
    protected LinkService $link;
    protected RequestFactoryInterface $requestFactory;
    protected GuzzleClientFactory $guzzleClientFactory;
    protected PageRenderer $pageRenderer;
    protected LoggerInterface $logger;
    protected SiteMatcher $siteMatcher;

    /**
     * PageContentErrorHandler constructor.
     * @throws \InvalidArgumentException
     */
    public function __construct(int $statusCode, array $configuration)
    {
        $this->statusCode = $statusCode;
        if (empty($configuration['errorContentSource'])) {
            throw new \InvalidArgumentException('PageContentErrorHandler needs to have a proper link set.', 1522826413);
        }
        $this->errorHandlerConfiguration = $configuration;

        // @todo Convert this to DI once this class can be injected properly.
        $container = GeneralUtility::getContainer();
        $this->application = $container->get(Application::class);
        $this->responseFactory = $container->get(ResponseFactoryInterface::class);
        $this->siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $this->link = $container->get(LinkService::class);
        $this->requestFactory = $container->get(RequestFactoryInterface::class);
        $this->guzzleClientFactory = $container->get(GuzzleClientFactory::class);
        $this->pageRenderer = $container->get(PageRenderer::class);
        $this->logger = $container->get(LogManager::class)->getLogger(self::class);
        $this->siteMatcher = $container->get(SiteMatcher::class);
    }

    public function handlePageError(ServerRequestInterface $request, string $message, array $reasons = []): ResponseInterface
    {
        try {
            $urlParams = $this->link->resolve($this->errorHandlerConfiguration['errorContentSource']);
            $urlParams['pageuid'] = (int)($urlParams['pageuid'] ?? 0);
            $urlType = $urlParams['type'] ?? LinkService::TYPE_UNKNOWN;
            $resolvedUrl = $this->resolveUrl($request, $urlParams);

            // avoid denial-of-service amplification scenario
            if ($resolvedUrl === (string)$request->getUri()) {
                return $this->createErrorPageNotAccessibleResponse($request);
            }
            // External URL most likely pointing to additional hosts or pages not contained in the current instance,
            // and using internal sub requests would never receive a valid page. Send an external request instead.
            if ($urlType === LinkService::TYPE_URL) {
                return $this->sendExternalRequest($resolvedUrl, $request);
            }
            // The error page is part of the previewed site, so it must use the same simulated date and
            // frontend user group as the requested page. The sub-request starts with a new context, so it
            // keeps the two query parameters that set this simulation.
            $previewParameters = array_intersect_key($request->getQueryParams(), ['ADMCMD_simTime' => true, 'ADMCMD_simUser' => true]);
            $subRequest = $request->withoutAttribute('extbase')->withQueryParams($previewParameters)->withUri(new Uri($resolvedUrl))->withMethod('GET');
            $subResponse = $this->sendSubRequest($subRequest, $urlParams['pageuid'], $request);
            $subResponse = $this->followRedirects($subRequest, $subResponse, $request, $previewParameters);

            if ($subResponse->getStatusCode() >= 300) {
                // The handler does not throw an exception here, because the exception handler then answers
                // with the status 500. The handler sends the TYPO3 error page with the original status code.
                // The log tells the integrator which page failed.
                $this->logger->warning(
                    'Error handler could not fetch error page "{uri}", status code: {statusCode}',
                    ['uri' => $resolvedUrl, 'statusCode' => $subResponse->getStatusCode()]
                );
                return $this->createErrorPageNotAccessibleResponse($request);
            }

            $response = $this->responseFactory->createResponse($this->statusCode)
                ->withHeader('content-type', $subResponse->getHeader('content-type'))
                ->withBody($subResponse->getBody());

            foreach (['Content-Security-Policy', 'Content-Security-Policy-Report-Only', 'Content-Encoding'] as $header) {
                if ($subResponse->hasHeader($header)) {
                    $response = $response->withHeader($header, $subResponse->getHeader($header));
                }
            }
            return $response;
        } catch (InvalidRouteArgumentsException|SiteNotFoundException $e) {
            $this->logger->warning(
                'Error handler could not resolve error page "{uri}", error: {error}',
                ['uri' => $this->errorHandlerConfiguration['errorContentSource'], 'error' => $e->getMessage()]
            );
            return $this->createErrorPageNotAccessibleResponse($request);
        }
    }

    /**
     * Follows redirects of the error page (shortcut pages, mount points, redirect
     * records, custom middlewares) with further sub-requests, as long as the target
     * is served by a site of this instance and has not been requested before.
     */
    protected function followRedirects(ServerRequestInterface $subRequest, ResponseInterface $subResponse, ServerRequestInterface $originalRequest, array $previewParameters): ResponseInterface
    {
        $requestedUrls = [(string)$originalRequest->getUri(), (string)$subRequest->getUri()];
        for ($redirects = 0; $redirects < self::MAX_REDIRECTS; $redirects++) {
            $statusCode = $subResponse->getStatusCode();
            if ($statusCode < 300 || $statusCode >= 400 || !$subResponse->hasHeader('Location')) {
                return $subResponse;
            }
            $uri = UriResolver::resolve($subRequest->getUri(), new Uri($subResponse->getHeaderLine('Location')));
            if (in_array((string)$uri, $requestedUrls, true)) {
                return $subResponse;
            }
            $routeResult = $this->siteMatcher->matchRequest($subRequest->withUri($uri));
            $site = $routeResult instanceof SiteRouteResult ? $routeResult->getSite() : null;
            if (!$site instanceof Site) {
                return $subResponse;
            }
            $requestedUrls[] = (string)$uri;
            parse_str($uri->getQuery(), $queryParams);
            $subRequest = $subRequest->withUri($uri)->withQueryParams($previewParameters + $queryParams)->withAttribute('site', $site);
            $subResponse = $this->sendSubRequest($subRequest, $site->getRootPageId(), $originalRequest);
        }
        return $subResponse;
    }

    /**
     * Sends an in-process subrequest.
     *
     * The $pageId is used to ensure the correct site is accessed.
     */
    protected function sendSubRequest(ServerRequestInterface $request, int $pageId, ServerRequestInterface $originalRequest): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            $site = $this->siteFinder->getSiteByPageId($pageId);
            $request = $request->withAttribute('site', $site);
        }

        $request = $request
            ->withAttribute('originalRequest', $originalRequest)
            // Internal attribute. It marks the sub-request for the error page.
            ->withAttribute('frontend.errorPage.subRequest', true);

        // Reset page renderer as it might contain content from current rendering request.
        $this->pageRenderer->reset($request);

        return $this->application->handle($request);
    }

    /**
     * Sends an external request to fetch the error page from a remote resource.
     *
     * A custom header is added and checked to mitigate request loops, which
     * indicates additional configuration error in the error handler config.
     */
    protected function sendExternalRequest(string $url, ServerRequestInterface $originalRequest): ResponseInterface
    {
        if ($originalRequest->hasHeader('Requested-By')
            && in_array('TYPO3 Error Handler', $originalRequest->getHeader('Requested-By'), true)
        ) {
            // If the header is set here, it is a recursive call within the same instance where an
            // outer error handler called a page that results in another error handler call. To break
            // the loop, we except here.
            return $this->createErrorPageNotAccessibleResponse($originalRequest);
        }
        try {
            $request = $this->requestFactory->createRequest('GET', $url)
                ->withHeader('Content-Type', 'text/html')
                ->withHeader('Requested-By', 'TYPO3 Error Handler');
            $response = $this->guzzleClientFactory->getClient()->send($request);
            // In case global guzzle configuration has been changed to not throw an exception
            // for error status codes, the response status code is checked here.
            if ($response->getStatusCode() >= 300) {
                $this->logger->warning(
                    'Error handler could not fetch error page "{uri}", status code: {statusCode}',
                    ['uri' => $url, 'statusCode' => $response->getStatusCode()]
                );
                return $this->createErrorPageNotAccessibleResponse($originalRequest);
            }
            return $this->responseFactory
                ->createResponse($this->statusCode)
                ->withHeader('Content-Type', $response->getHeader('Content-Type'))
                ->withBody($response->getBody());
        } catch (GuzzleException $e) {
            $this->logger->warning(
                'Error handler could not fetch error page "{uri}", error: {error}',
                ['uri' => $url, 'error' => $e->getMessage()]
            );
            return $this->createErrorPageNotAccessibleResponse($originalRequest);
        }
    }

    /**
     * The handler uses this response when it cannot get the content of the error page. The
     * visitor gets the TYPO3 error page with the original status code. The title is the reason
     * phrase of the status code, because a site can use this handler for any status code.
     */
    private function createErrorPageNotAccessibleResponse(ServerRequestInterface $request): ResponseInterface
    {
        $content = GeneralUtility::makeInstance(ErrorPageController::class)->errorAction(
            $this->responseFactory->createResponse($this->statusCode)->getReasonPhrase(),
            'The error page could not be resolved, as the error page itself is not accessible',
            0,
            $this->statusCode
        );
        // The handler adds the Content-Security-Policy headers here, as ErrorController does. The
        // middleware for these headers can prepare the policy during the page rendering. When the error
        // occurs after that, the policy does not allow the inline style of the TYPO3 error page.
        return GeneralUtility::makeInstance(ContentSecurityPolicyHeaders::class)
            ->applyToResponse($request, new HtmlResponse($content, $this->statusCode));
    }

    /**
     * A disabled language is available to a backend user with access to it, as for the
     * requested page, so a preview shows the error page in the previewed language.
     */
    private function isLanguageAvailable(SiteLanguage $language): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        return $language->isEnabled()
            || ($backendUser instanceof BackendUserAuthentication && $backendUser->checkLanguageAccess($language));
    }

    /**
     * Resolve the URL (currently only page and external URL are supported)
     */
    protected function resolveUrl(ServerRequestInterface $request, array $urlParams): string
    {
        if (!in_array($urlParams['type'], ['page', 'url'])) {
            throw new \InvalidArgumentException('PageContentErrorHandler can only handle TYPO3 URLs of types "page" or "url"', 1522826609);
        }
        if ($urlParams['type'] === 'url') {
            return $urlParams['url'];
        }

        // Get the site related to the configured error page
        $site = $this->siteFinder->getSiteByPageId($urlParams['pageuid']);
        $requestLanguage = $request->getAttribute('language');
        // Try to get the current request language from the site that was found above
        if ($requestLanguage instanceof SiteLanguage && $this->isLanguageAvailable($requestLanguage)) {
            try {
                $language = $site->getLanguageById($requestLanguage->getLanguageId());
            } catch (\InvalidArgumentException $e) {
                $language = $site->getDefaultLanguage();
            }
        } else {
            $language = $site->getDefaultLanguage();
        }

        // Requested language or default language is disabled in current site => Fetch first "enabled" language
        if (!$this->isLanguageAvailable($language)) {
            $enabledLanguages = $site->getLanguages();
            if ($enabledLanguages === []) {
                throw new \RuntimeException(
                    'Site ' . $site->getIdentifier() . ' does not define any enabled language.',
                    1674487171
                );
            }
            $language = reset($enabledLanguages);
        }

        // With the visibility of the request, PageRouter finds no page record for an error page that
        // is hidden or outside its start and end time. Then PageRouter builds the URI "/", and the
        // handler shows the root page. Thus PageRouter gets a context that also includes such pages.
        // The sub-request still checks if the visitor or the backend user can see the error page.
        $context = clone GeneralUtility::makeInstance(Context::class);
        $context->setAspect('visibility', VisibilityAspect::create()->withIncludeHiddenPages(true)->withIncludeScheduledRecords(true));
        $uri = $site->getRouter($context)->generateUri(
            (int)$urlParams['pageuid'],
            ['_language' => $language]
        );

        // Fallback to the current URL if the site is not having a proper scheme and host
        $currentUri = $request->getUri();
        if (empty($uri->getScheme())) {
            $uri = $uri->withScheme($currentUri->getScheme());
        }
        if (empty($uri->getUserInfo())) {
            $uri = $uri->withUserInfo($currentUri->getUserInfo());
        }
        if (empty($uri->getHost())) {
            $uri = $uri->withHost($currentUri->getHost());
        }
        if ($uri->getPort() === null) {
            $uri = $uri->withPort($currentUri->getPort());
        }

        return (string)$uri;
    }
}
