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

namespace TYPO3\CMS\Extbase\Tests\Functional\Routing;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\DisabledFormProtection;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\ServerRequestFactory;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;
use TYPO3\CMS\Core\Routing\RequestContextFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Routing\BackendLinkTarget;
use TYPO3\CMS\Extbase\Routing\BackendUriGenerator;
use TYPO3\CMS\Extbase\Routing\BackendUriGeneratorOptions;
use TYPO3\CMS\Extbase\Routing\DomainObjectArgumentsConverter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendUriGeneratorTest extends FunctionalTestCase
{
    private const HOST = '127.0.0.1';
    private const SCRIPT_NAME = '/index.php';

    private BackendUriGenerator $backendUriGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        // Flushing the internal cache of env variables to be able to override $_SERVER['QUERY_STRING'] with a fresh value
        GeneralUtility::flushInternalRuntimeCaches();

        // These variables need to be set to make GeneralUtility::getIndpEnv('TYPO3_REQUEST_DIR') return /typo3/index.php
        $_SERVER['HTTP_HOST'] = self::HOST;
        $_SERVER['SCRIPT_NAME'] = self::SCRIPT_NAME;

        $GLOBALS['TYPO3_REQUEST'] = (ServerRequestFactory::fromGlobals())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $backendEntryPointResolver = new BackendEntryPointResolver();
        $requestContextFactory = new RequestContextFactory($backendEntryPointResolver);
        $router = new Router($requestContextFactory, $backendEntryPointResolver);
        $router->addRoute('main', new Route('main', ['parameters' => ['route' => '/main']]));

        $formProtectionFactory = self::createStub(FormProtectionFactory::class);
        $formProtectionFactory->method('createForType')->willReturn(new DisabledFormProtection());

        $this->backendUriGenerator = new BackendUriGenerator(
            new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')),
            new UriBuilder($router, $formProtectionFactory, $requestContextFactory, $backendEntryPointResolver)
        );
    }

    protected function tearDown(): void
    {
        // reset global variables polluted by this test
        unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME'], $_SERVER['QUERY_STRING']);
        GeneralUtility::resetSingletonInstances([]);
        GeneralUtility::flushInternalRuntimeCaches();
        parent::tearDown();
    }

    #[Test]
    public function mainRoute(): void
    {
        $uri = $this->backendUriGenerator->generate(
            new BackendLinkTarget('main'),
            $GLOBALS['TYPO3_REQUEST']
        );

        self::assertTrue(str_starts_with((string)$uri, '/typo3/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'token='));
        self::assertTrue(str_contains($uri->getQuery(), 'route=/main'));
    }

    #[Test]
    public function mainRouteWithId(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $GLOBALS['TYPO3_REQUEST']->withQueryParams(['id' => 1]);

        $uri = $this->backendUriGenerator->generate(
            new BackendLinkTarget('main'),
            $GLOBALS['TYPO3_REQUEST']
        );

        self::assertTrue(str_starts_with((string)$uri, '/typo3/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'token='));
        self::assertTrue(str_contains($uri->getQuery(), 'route=/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'id=1'));
    }

    #[Test]
    public function mainRouteWithFragment(): void
    {
        $uri = $this->backendUriGenerator->generate(
            new BackendLinkTarget('main')->withFragment('fragment'),
            $GLOBALS['TYPO3_REQUEST']
        );

        self::assertTrue(str_starts_with((string)$uri, '/typo3/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'token='));
        self::assertTrue(str_contains($uri->getQuery(), 'route=/main'));
        self::assertTrue(str_ends_with((string)$uri, '#fragment'));
    }

    #[Test]
    public function mainRouteAddQueryStringsAddedEnabledWithQueryStringMethodGet(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = $GLOBALS['TYPO3_REQUEST']->withQueryParams(['a' => '1', 'b' => '2']);

        $uri = $this->backendUriGenerator->generate(
            new BackendLinkTarget('main'),
            $GLOBALS['TYPO3_REQUEST'],
            new BackendUriGeneratorOptions()->withGlobalGetParametersAddedToArguments()
        );

        self::assertTrue(str_starts_with((string)$uri, '/typo3/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'token='));
        self::assertTrue(str_contains($uri->getQuery(), 'route=/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'a=1'));
        self::assertTrue(str_contains($uri->getQuery(), 'b=2'));
    }

    #[Test]
    public function mainRouteWithAbsoluteUriRenderingEnabled(): void
    {
        $uri = $this->backendUriGenerator->generate(
            new BackendLinkTarget('main'),
            $GLOBALS['TYPO3_REQUEST'],
            new BackendUriGeneratorOptions()->withAbsoluteUriRenderingEnabled()
        );

        self::assertTrue(str_starts_with((string)$uri, 'http://' . self::HOST . '/typo3/main'));
        self::assertTrue(str_contains($uri->getQuery(), 'token='));
        self::assertTrue(str_contains($uri->getQuery(), 'route=/main'));
    }
}
