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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Frontend\Event\AfterTypoScriptDeterminedEvent;
use TYPO3\CMS\Workspaces\Middleware\WorkspacePreview;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WorkspacePreviewTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en-US'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspacePreview.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')],
            $this->buildErrorHandlingConfiguration('Page', [404])
        );
        $this->setUpFrontendRootPage(1, ['EXT:workspaces/Tests/Functional/Middleware/Fixtures/WorkspacePreview.typoscript']);
    }

    public static function previewInfoIsAddedOnceDataProvider(): array
    {
        return [
            'page' => ['https://acme.com/', 200, 'Root', 'https://acme.com/?ADMCMD_prev=LIVE'],
            'error page of a URI that does not exist' => ['https://acme.com/does-not-exist', 404, 'Not found', 'https://acme.com/does-not-exist?ADMCMD_prev=LIVE'],
        ];
    }

    #[DataProvider('previewInfoIsAddedOnceDataProvider')]
    #[Test]
    public function previewInfoIsAddedOnce(string $uri, int $expectedStatusCode, string $expectedContent, string $expectedLiveUrl): void
    {
        $context = new InternalRequestContext();
        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            $context->withBackendUserId(1)->withWorkspaceId(91)
        );
        $body = (string)$response->getBody();

        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertStringContainsString($expectedContent, $body);
        self::assertSame(1, substr_count($body, 'id="typo3-preview-info"'));
        self::assertStringContainsString('data-live-url="' . $expectedLiveUrl . '"', $body);
    }

    #[Test]
    public function previewInfoIsAddedIfOnlyOriginalRequestAttributeIsSet(): void
    {
        $context = new InternalRequestContext();
        $request = new InternalRequest('https://acme.com/')
            ->withAttribute('originalRequest', new ServerRequest('https://acme.com/'));
        $response = $this->executeFrontendSubRequest(
            $request,
            $context->withBackendUserId(1)->withWorkspaceId(91)
        );

        self::assertSame(1, substr_count((string)$response->getBody(), 'id="typo3-preview-info"'));
    }

    #[Test]
    public function logoutMessageLinksBackToPercentEncodedUrl(): void
    {
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com/%E3%81%8A%E5%AE%A2/?ADMCMD_prev=LOGOUT')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<a href="https://acme.com/%E3%81%8A%E5%AE%A2/">', (string)$response->getBody());
    }

    /**
     * The URI object of the request encodes brackets, but it keeps "+" and repeated names.
     */
    public static function queryOfTheAddressDataProvider(): array
    {
        return [
            'plus sign for a space' => ['q=a+b', 'q=a+b'],
            'encoded plus sign' => ['q=a%2Bb', 'q=a%2Bb'],
            'repeated name' => ['tag=1&tag=2', 'tag=1&tag=2'],
            'list in brackets' => ['tag[]=1&tag[]=2', 'tag%5B%5D=1&tag%5B%5D=2'],
            'name without value' => ['flag&id=1', 'flag&id=1'],
        ];
    }

    #[DataProvider('queryOfTheAddressDataProvider')]
    #[Test]
    public function linkToStopThePreviewKeepsTheQueryOfTheAddress(string $query, string $expectedQuery): void
    {
        $body = $this->processWithMiddleware('https://acme.com/?ADMCMD_prev=preview-keyword&' . $query);

        self::assertStringContainsString('href="' . htmlspecialchars('https://acme.com/?ADMCMD_prev=LOGOUT&' . $expectedQuery) . '"', $body);
    }

    #[DataProvider('queryOfTheAddressDataProvider')]
    #[Test]
    public function linkToTheLiveVersionKeepsTheQueryOfTheAddress(string $query, string $expectedQuery): void
    {
        $body = $this->processWithMiddleware('https://acme.com/?ADMCMD_prev=preview-keyword&' . $query);

        self::assertStringContainsString('data-live-url="' . htmlspecialchars('https://acme.com/?ADMCMD_prev=LIVE&' . $expectedQuery) . '"', $body);
    }

    #[Test]
    public function logoutLinkKeepsTheQueryOfTheAddress(): void
    {
        $body = $this->processWithMiddleware('https://acme.com/?q=a+b&id=1&ADMCMD_prev=LOGOUT&id=2');

        self::assertStringContainsString('href="https://acme.com/?q=a+b&amp;id=1&amp;id=2"', $body);
    }

    /**
     * The middleware gets the request directly. A frontend sub request of the testing
     * framework builds the query again from the parsed parameters, which removes the
     * bytes that these tests are about.
     */
    private function processWithMiddleware(string $uri): string
    {
        $request = new ServerRequest($uri, 'GET', null, [], ['HTTP_HOST' => 'acme.com', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php']);
        parse_str($request->getUri()->getQuery(), $queryParams);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test');
        $request = $request
            ->withQueryParams($queryParams)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request))
            ->withAttribute('site', $site)
            ->withAttribute('routing', new SiteRouteResult($request->getUri(), $site, $site->getDefaultLanguage()));
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new HtmlResponse('<html><body></body></html>');
            }
        };
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setConfigArray([]);
        $subject = $this->get(WorkspacePreview::class);
        $subject->typoScriptDeterminedListener(new AfterTypoScriptDeterminedEvent($frontendTypoScript));
        return (string)$subject->process($request, $handler)->getBody();
    }
}
