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

namespace TYPO3\CMS\Frontend\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Middleware\PageArgumentValidator;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageArgumentValidatorTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private RequestHandlerInterface $responseOutputHandler;

    protected function setUp(): void
    {
        parent::setUp();
        // A request handler which only runs through
        $this->responseOutputHandler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
    }

    #[Test]
    public function givenCacheHashWithoutRequiredParametersTriggersRedirect(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/en/mr-magpie/bloom/?cHash=XYZ';
        $expectedResult = 'https://example.com/lotus-flower/en/mr-magpie/bloom/';
        $pageArguments = new PageArguments(13, '1', ['cHash' => 'XYZ'], ['parameter-from' => 'path']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(308, $response->getStatusCode());
        self::assertEquals($expectedResult, $response->getHeader('Location')[0]);
    }

    #[Test]
    public function redirectWithoutNeedlessCacheHashKeepsTheQueryAsWritten(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/?utm_campaign=a&utm_source=news+letter&utm_content=a%2Bb&&cHash=XYZ&utm_campaign=b';
        $expectedResult = 'https://example.com/lotus-flower/?utm_campaign=a&utm_source=news+letter&utm_content=a%2Bb&&utm_campaign=b';
        $pageArguments = new PageArguments(13, '1', ['utm_source' => 'news letter', 'utm_content' => 'a+b', 'cHash' => 'XYZ', 'utm_campaign' => 'b']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withQueryParams(['utm_campaign' => 'b', 'utm_source' => 'news letter', 'utm_content' => 'a+b', 'cHash' => 'XYZ']);
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(308, $response->getStatusCode());
        self::assertEquals($expectedResult, $response->getHeader('Location')[0]);
    }

    #[Test]
    public function redirectWithoutNeedlessCacheHashRemovesACacheHashThatPhpReadsAsCacheHash(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/?utm_campaign=a&+cHash=XYZ&%20cHash=XYZ';
        $expectedResult = 'https://example.com/lotus-flower/?utm_campaign=a';
        $pageArguments = new PageArguments(13, '1', ['cHash' => 'XYZ', 'utm_campaign' => 'a']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withQueryParams(['utm_campaign' => 'a', 'cHash' => 'XYZ']);
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(308, $response->getStatusCode());
        self::assertEquals($expectedResult, $response->getHeader('Location')[0]);
    }

    #[Test]
    public function needlessCacheHashInAPairThatIsNotSplitByAmpersandIsNotRedirectedInALoop(): void
    {
        // As PHP reads the query with arg_separator.input "&;"
        $incomingUrl = 'https://example.com/lotus-flower/?utm_campaign=a;cHash=XYZ';
        $pageArguments = new PageArguments(13, '1', ['cHash' => 'XYZ', 'utm_campaign' => 'a']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withQueryParams(['utm_campaign' => 'a', 'cHash' => 'XYZ']);
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(200, $response->getStatusCode());
    }

    #[Test]
    public function redirectWithoutNeedlessCacheHashLeavesTheRouteArgumentsInThePath(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/news/my-article/?utm_campaign=a&cHash=XYZ';
        $expectedResult = 'https://example.com/lotus-flower/news/my-article/?utm_campaign=a';
        $routeArguments = ['tx_news_pi1' => ['action' => 'detail', 'controller' => 'News', 'news' => '5']];
        $queryParameters = ['utm_campaign' => 'a', 'cHash' => 'XYZ'];
        $pageArguments = new PageArguments(13, '1', $routeArguments, $routeArguments, $queryParameters);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withQueryParams(array_replace_recursive($queryParameters, $pageArguments->getArguments()));
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(308, $response->getStatusCode());
        self::assertEquals($expectedResult, $response->getHeader('Location')[0]);
    }

    #[Test]
    public function redirectWithoutNeedlessCacheHashLeavesADynamicRouteArgumentInThePath(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/campaign/news/?utm_campaign=a&cHash=XYZ';
        $expectedResult = 'https://example.com/lotus-flower/campaign/news/?utm_campaign=a';
        $routeArguments = ['utm_source' => 'news'];
        $queryParameters = ['utm_campaign' => 'a', 'cHash' => 'XYZ'];
        $pageArguments = new PageArguments(13, '1', $routeArguments, [], $queryParameters);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withQueryParams(array_replace_recursive($queryParameters, $pageArguments->getArguments()));
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(308, $response->getStatusCode());
        self::assertEquals($expectedResult, $response->getHeader('Location')[0]);
    }

    #[Test]
    public function givenCacheHashNotMatchingCalculatedCacheHashTriggers404(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/en/mr-magpie/bloom/?cHash=YAZ';
        $pageArguments = new PageArguments(13, '1', ['cHash' => 'XYZ', 'dynamic' => 'argument'], ['parameter-from' => 'path']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function noPageArgumentsReturnsErrorResponse(): void
    {
        $incomingUrl = 'https://king.com/lotus-flower/en/mr-magpie/bloom/';
        $request = new ServerRequest($incomingUrl, 'GET');
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function staticPageArgumentsSkipProcessingAndReturnsSuccess(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/en/mr-magpie/bloom/';
        $pageArguments = new PageArguments(13, '1', [], ['parameter-from' => 'path']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(200, $response->getStatusCode());
    }

    #[Test]
    public function invalidCacheHashWithDynamicArgumentsTriggers404(): void
    {
        $incomingUrl = 'https://example.com/lotus-flower/en/mr-magpie/bloom/';
        $pageArguments = new PageArguments(13, '1', ['cHash' => 'coolio', 'download' => true], ['parameter-from' => 'path']);
        $request = new ServerRequest($incomingUrl, 'GET');
        $request = $request->withAttribute('routing', $pageArguments);
        $response = $this->get(PageArgumentValidator::class)->process($request, $this->responseOutputHandler);
        self::assertEquals(404, $response->getStatusCode());
    }
}
