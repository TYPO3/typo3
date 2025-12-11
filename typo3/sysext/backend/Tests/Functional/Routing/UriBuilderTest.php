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

namespace TYPO3\CMS\Backend\Tests\Functional\Routing;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UriBuilderTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $coreExtensionsToLoad = ['workspaces'];

    #[Test]
    public function buildUriFromRouteResolvesAliasWhenLinking(): void
    {
        $subject = $this->get(UriBuilder::class);
        $route = $subject->buildUriFromRoute('workspaces_publish');
        self::assertEquals($subject->buildUriFromRoute('workspaces_admin')->getPath(), $route->getPath());
        self::assertEquals($subject->buildUriFromRoute('web_WorkspacesWorkspaces')->getPath(), $route->getPath());
    }

    #[Test]
    public function buildUriFromRouteResolvesSubModule(): void
    {
        $subject = $this->get(UriBuilder::class);
        $uri = $subject->buildUriFromRoute('site_configuration.edit');
        self::assertStringEndsWith('/module/site/configuration/edit', $uri->getPath());
    }

    #[Test]
    public function buildUriFromRouteKeepsSlashesInPlaceholderAllowedByRequirements(): void
    {
        $this->get(Router::class)->addRoute('custom-route', new Route('/my-path/{subroute}', ['requirements' => ['subroute' => '.+']]));
        $subject = $this->get(UriBuilder::class);
        $uri = $subject->buildUriFromRoute('custom-route', ['subroute' => 'some/nested/path']);
        self::assertStringStartsWith('/typo3/my-path/some/nested/path', $uri->getPath());
    }

    #[Test]
    public function buildUriFromRequestCanLinkToValidRoute(): void
    {
        $subject = $this->get(UriBuilder::class);
        $route = $this->get(Router::class)->getRoute('site_configuration.edit');
        $route->setOption('_identifier', 'site_configuration.edit');
        $request = new ServerRequest('https://example.com/', 'GET');
        $request = $request->withAttribute('route', $route);
        $uri = $subject->buildUriFromRequest($request, ['foo' => 'bar']);
        self::assertStringEndsWith('/module/site/configuration/edit', $uri->getPath());
    }

    #[Test]
    public function buildUriFromRequestWithInvalidRouteThrowsException(): void
    {
        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionCode(1476050190);
        $subject = $this->get(UriBuilder::class);
        $route = $this->get(Router::class)->getRoute('site_configuration.edit');
        $request = new ServerRequest('https://example.com/', 'GET');
        // Route is not found in the registry of routes
        $route->setOption('_identifier', 'foo.bar');
        $request = $request->withAttribute('route', $route);
        $subject->buildUriFromRequest($request, ['foo' => 'bar']);
    }

    #[Test]
    public function buildUriFromRequestWithoutRouteThrowsException(): void
    {
        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionCode(1691423325);
        $subject = $this->get(UriBuilder::class);
        $request = new ServerRequest('https://example.com/', 'GET');
        $subject->buildUriFromRequest($request, ['foo' => 'bar']);
    }

    public static function buildUriFromRouteRespectsBackendEntryPointDataProvider(): \Generator
    {
        yield 'default entry point, path' => [
            'entryPoint' => '/typo3',
            'requestUrl' => 'https://example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => '/typo3/login',
        ];
        yield 'default entry point, url' => [
            'entryPoint' => '/typo3',
            'requestUrl' => 'https://example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_URL,
            'expected' => 'https://example.com/typo3/login',
        ];
        yield 'entry point with own host, request on backend host, path' => [
            'entryPoint' => 'https://backend.example.com/admin',
            'requestUrl' => 'https://backend.example.com/admin/main',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => '/admin/login',
        ];
        yield 'entry point with own host, request on backend host, url' => [
            'entryPoint' => 'https://backend.example.com/admin',
            'requestUrl' => 'https://backend.example.com/admin/main',
            'referenceType' => UriBuilder::ABSOLUTE_URL,
            'expected' => 'https://backend.example.com/admin/login',
        ];
        yield 'entry point with own host, request on frontend host, path' => [
            'entryPoint' => 'https://backend.example.com/admin',
            'requestUrl' => 'https://www.example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => 'https://backend.example.com/admin/login',
        ];
        yield 'entry point with own host, request on frontend host, url' => [
            'entryPoint' => 'https://backend.example.com/admin',
            'requestUrl' => 'https://www.example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_URL,
            'expected' => 'https://backend.example.com/admin/login',
        ];
        yield 'entry point with own host in root, request on frontend host, path' => [
            'entryPoint' => 'https://backend.example.com',
            'requestUrl' => 'https://www.example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => 'https://backend.example.com/login',
        ];
        yield 'protocol-relative entry point, request on frontend host, path' => [
            'entryPoint' => '//backend.example.com',
            'requestUrl' => 'http://www.example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => 'http://backend.example.com/login',
        ];
        yield 'protocol-relative entry point, request on backend host, path' => [
            'entryPoint' => '//backend.example.com',
            'requestUrl' => 'https://backend.example.com/main',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => '/login',
        ];
        yield 'entry point with own scheme, request on other scheme, path' => [
            'entryPoint' => 'https://example.com/typo3',
            'requestUrl' => 'http://example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => 'https://example.com/typo3/login',
        ];
        yield 'entry point with own port, request on default port, path' => [
            'entryPoint' => 'https://example.com:8443/typo3',
            'requestUrl' => 'https://example.com/',
            'referenceType' => UriBuilder::ABSOLUTE_PATH,
            'expected' => 'https://example.com:8443/typo3/login',
        ];
    }

    #[DataProvider('buildUriFromRouteRespectsBackendEntryPointDataProvider')]
    #[Test]
    public function buildUriFromRouteRespectsBackendEntryPoint(string $entryPoint, string $requestUrl, string $referenceType, string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['entryPoint'] = $entryPoint;
        $requestUri = new Uri($requestUrl);
        $serverParams = array_replace($_SERVER, [
            'HTTP_HOST' => $requestUri->getHost() . ($requestUri->getPort() !== null ? ':' . $requestUri->getPort() : ''),
            'HTTPS' => $requestUri->getScheme() === 'https' ? 'on' : 'off',
            'SCRIPT_NAME' => '/index.php',
        ]);
        $request = new ServerRequest($requestUri, 'GET', null, [], $serverParams);
        $GLOBALS['TYPO3_REQUEST'] = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        try {
            $uri = $this->get(UriBuilder::class)->buildUriFromRoute('login', [], $referenceType);
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }
        self::assertSame($expected, (string)$uri);
    }
}
