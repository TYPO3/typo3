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

namespace TYPO3\CMS\Extbase\Tests\Unit\Mvc\Web\Routing;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Routing\RequestContext;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder as BackendUriBuilder;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\DisabledFormProtection;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;
use TYPO3\CMS\Core\Routing\RequestContextFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Routing\BackendUriGenerator;
use TYPO3\CMS\Extbase\Routing\DomainObjectArgumentsConverter;
use TYPO3\CMS\Extbase\Routing\FrontendUriGenerator;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Extbase\Tests\Fixture\StringBackedEnum;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
final class UriBuilderTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();
        $backendEntryPointResolver = new BackendEntryPointResolver();
        $requestContextFactory = new RequestContextFactory($backendEntryPointResolver);
        $router = new Router($requestContextFactory, $backendEntryPointResolver);
        $router->addRoute('module_key', new Route('/test/Path', []));
        $router->addRoute('module_key.controller_action', new Route('/test/Path/Controller/action', []));
        $router->addRoute('module_key.controller2_action2', new Route('/test/Path/Controller2/action2', []));
        $router->addRoute('module_key2', new Route('/test/Path2', []));
        $router->addRoute('', new Route('', []));
        $formProtectionFactory = self::createStub(FormProtectionFactory::class);
        $formProtectionFactory->method('createForType')->willReturn(new DisabledFormProtection());
        $container = new Container();
        $container->set(BackendUriBuilder::class, new BackendUriBuilder($router, $formProtectionFactory, $requestContextFactory, $backendEntryPointResolver));
        GeneralUtility::setContainer($container);
    }

    private function getRequestWithRouteAttribute(string $routeIdentifier = 'module_key', string $baseUri = ''): ServerRequestInterface
    {
        return new ServerRequest(new Uri($baseUri))->withAttribute('route', new Route('/test/Path', ['_identifier' => $routeIdentifier]));
    }

    #[Test]
    public function settersAndGettersWorkAsExpected(): void
    {
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [], '', false);
        $subject
            ->reset()
            ->setArguments(['test' => 'arguments'])
            ->setSection('testSection')
            ->setFormat('testFormat')
            ->setCreateAbsoluteUri(true)
            ->setAbsoluteUriScheme('https')
            ->setAddQueryString(true)
            ->setArgumentsToBeExcludedFromQueryString(['test' => 'addQueryStringExcludeArguments'])
            ->setArgumentPrefix('testArgumentPrefix')
            ->setLinkAccessRestrictedPages(true)
            ->setTargetPageUid(123)
            ->setTargetPageType(321)
            ->setNoCache(true);
        self::assertEquals(['test' => 'arguments'], $subject->getArguments());
        self::assertEquals('testSection', $subject->getSection());
        self::assertEquals('testFormat', $subject->getFormat());
        self::assertTrue($subject->getCreateAbsoluteUri());
        self::assertEquals('https', $subject->getAbsoluteUriScheme());
        self::assertTrue($subject->getAddQueryString());
        self::assertEquals(['test' => 'addQueryStringExcludeArguments'], $subject->getArgumentsToBeExcludedFromQueryString());
        self::assertEquals('testArgumentPrefix', $subject->getArgumentPrefix());
        self::assertTrue($subject->getLinkAccessRestrictedPages());
        self::assertEquals(123, $subject->getTargetPageUid());
        self::assertEquals(321, $subject->getTargetPageType());
        self::assertTrue($subject->getNoCache());
    }

    #[Test]
    public function uriForPrefixesArgumentsWithExtensionAndPluginNameAndSetsControllerArgument(): void
    {
        $expectedArguments = ['foo' => 'bar', 'baz' => ['extbase' => 'fluid'], 'controller' => 'SomeController', 'route' => 'SomePlugin'];
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, ['foo' => 'bar', 'baz' => ['extbase' => 'fluid']], 'SomeController', 'SomeExtension', 'SomePlugin');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForRecursivelyMergesAndOverrulesControllerArgumentsWithArguments(): void
    {
        $arguments = ['foo' => 'bar', 'additionalParam' => 'additionalValue'];
        $controllerArguments = ['foo' => 'overruled', 'baz' => ['extbase' => 'fluid']];
        $expectedArguments = ['foo' => 'overruled', 'baz' => ['extbase' => 'fluid'], 'controller' => 'SomeController', 'additionalParam' => 'additionalValue', 'route' => 'SomePlugin'];
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->setArguments($arguments);
        $subject->uriFor(null, $controllerArguments, 'SomeController', 'SomeExtension', 'SomePlugin');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForOnlySetsActionArgumentIfSpecified(): void
    {
        $expectedArguments = ['controller' => 'SomeController', 'route' => 'SomePlugin'];
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, [], 'SomeController', 'SomeExtension', 'SomePlugin');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForSetsControllerFromRequestIfControllerIsNotSet(): void
    {
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->once())->method('getControllerName')->willReturn('SomeControllerFromRequest');
        $expectedArguments = ['controller' => 'SomeControllerFromRequest', 'route' => 'SomePlugin'];
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, [], null, 'SomeExtension', 'SomePlugin');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForSetsExtensionNameFromRequestIfExtensionNameIsNotSet(): void
    {
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->once())->method('getControllerExtensionName')->willReturn('SomeExtensionNameFromRequest');
        $expectedArguments = ['controller' => 'SomeController', 'route' => 'SomePlugin'];
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, [], 'SomeController', null, 'SomePlugin');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForSetsPluginNameFromRequestIfPluginNameIsNotSetInFrontend(): void
    {
        $mockRequest = $this->createMock(Request::class);
        $mockExtensionService = $this->createMock(ExtensionService::class);
        $mockExtensionService->expects($this->once())->method('getPluginNamespace')->willReturn('tx_someextension_somepluginnamefromrequest');
        $mockRequest->expects($this->once())->method('getPluginName')->willReturn('SomePluginNameFromRequest');
        $expectedArguments = ['tx_someextension_somepluginnamefromrequest' => ['controller' => 'SomeController']];
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$mockExtensionService, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, [], 'SomeController', 'SomeExtension');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function uriForSetsPluginNameFromRequestIfPluginNameIsNotSet(): void
    {
        $mockRequest = $this->createMock(Request::class);
        $mockRequest->expects($this->once())->method('getPluginName')->willReturn('SomePluginNameFromRequest');
        $expectedArguments = ['controller' => 'SomeController', 'route' => 'SomePluginNameFromRequest'];
        $mockRequest->expects($this->atMost(PHP_INT_MAX))->method('getAttribute')->with('applicationType')->willReturn(SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $extensionServiceStub = self::createStub(ExtensionService::class);
        $subject = $this->getAccessibleMock(UriBuilder::class, ['build'], [$extensionServiceStub, new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mockRequest);
        $subject->uriFor(null, [], 'SomeController', 'SomeExtension');
        self::assertEquals($expectedArguments, $subject->getArguments());
    }

    #[Test]
    public function buildBackendUriKeepsQueryParametersIfAddQueryStringIsSet(): void
    {
        $extbaseParameters = new ExtbaseRequestParameters();
        $serverRequest = $this->getRequestWithRouteAttribute()->withQueryParams(['id' => 'pageId', 'foo' => 'bar'])
            ->withAttribute('extbase', $extbaseParameters);
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);
        $expectedResult = '/typo3/test/Path?token=dummyToken&id=pageId&foo=bar';
        self::assertEquals($expectedResult, $subject->buildBackendUri());
        // Check "untrusted" setting, which in BE context is the same as setting the property to TRUE
        $subject->setAddQueryString('untrusted');
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriRouteAttributeOverrulesGetParameterIfAddQueryStringIsSet(): void
    {
        $extbaseParameters = new ExtbaseRequestParameters();
        $serverRequest = $this->getRequestWithRouteAttribute('module_key2')
            ->withQueryParams(['route' => 'module_key', 'id' => 'pageId', 'foo' => 'bar'])
            ->withAttribute('extbase', $extbaseParameters);
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);
        $expectedResult = '/typo3/test/Path2?token=dummyToken&id=pageId&foo=bar';
        self::assertEquals($expectedResult, $subject->buildBackendUri());
        // Check "untrusted" setting, which in BE context is the same as setting the property to TRUE
        $subject->setAddQueryString('untrusted');
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    public static function buildBackendUriRemovesSpecifiedQueryParametersIfArgumentsToBeExcludedFromQueryStringIsSetDataProvider(): array
    {
        return [
            'Arguments to be excluded in the beginning' => [
                [
                    'id' => 'pageId',
                    'myparam' => 'pageId',
                    'route' => 'module_key',
                    'foo' => 'bar',
                ],
                [
                    'myparam',
                    'id',
                ],
                '/typo3/test/Path?token=dummyToken&foo=bar',
            ],
            'Arguments to be excluded in the end' => [
                [
                    'foo' => 'bar',
                    'route' => 'module_key',
                    'id' => 'pageId',
                    'myparam' => 'anyway',
                ],
                [
                    'id',
                    'myparam',
                ],
                '/typo3/test/Path?token=dummyToken&foo=bar',
            ],
            'Arguments in nested array to be excluded' => [
                [
                    'tx_foo' => [
                        'bar' => 'baz',
                    ],
                    'id' => 'pageId',
                    'route' => 'module_key',
                ],
                [
                    'id',
                    'tx_foo[bar]',
                ],
                '/typo3/test/Path?token=dummyToken',
            ],
            'Arguments in multidimensional array to be excluded' => [
                [
                    'tx_foo' => [
                        'bar' => [
                            'baz' => 'bay',
                        ],
                    ],
                    'id' => 'pageId',
                    'route' => 'module_key',
                ],
                [
                    'id',
                    'tx_foo[bar][baz]',
                ],
                '/typo3/test/Path?token=dummyToken',
            ],
        ];
    }

    #[DataProvider('buildBackendUriRemovesSpecifiedQueryParametersIfArgumentsToBeExcludedFromQueryStringIsSetDataProvider')]
    #[Test]
    public function buildBackendUriRemovesSpecifiedQueryParametersIfArgumentsToBeExcludedFromQueryStringIsSet(array $parameters, array $excluded, string $expected): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()
            ->withQueryParams($parameters)
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setAddQueryString(true);
        $subject->setArgumentsToBeExcludedFromQueryString($excluded);
        self::assertEquals($expected, $subject->buildBackendUri());
        // Check "untrusted" setting, which in BE context is the same as setting the property to TRUE
        $subject->setAddQueryString('untrusted');
        self::assertEquals($expected, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriKeepsModuleQueryParametersIfAddQueryStringIsNotSet(): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()
            ->withQueryParams(['id' => 'pageId', 'foo' => 'bar'])
            ->withAttribute('extbase', new ExtbaseRequestParameters())
        ;
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $expectedResult = '/typo3/test/Path?token=dummyToken&id=pageId';
        $actualResult = $subject->buildBackendUri();
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriMergesAndOverrulesQueryParametersWithArguments(): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()
            ->withQueryParams(['id' => 'pageId', 'foo' => 'bar'])
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request =  new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setArguments(['route' => 'module_key2', 'somePrefix' => ['bar' => 'baz']]);
        $expectedResult = '/typo3/test/Path2?token=dummyToken&id=pageId&somePrefix%5Bbar%5D=baz';
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriConvertsDomainObjectsAfterArgumentsHaveBeenMerged(): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request =  new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $mockDomainObject = $this->getAccessibleMock(AbstractEntity::class, null);
        $mockDomainObject->_set('uid', 123);
        $subject->setArguments(['somePrefix' => ['someDomainObject' => $mockDomainObject]]);
        $expectedResult = '/typo3/test/Path?token=dummyToken&somePrefix%5BsomeDomainObject%5D=123';
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriConvertsEnumAfterArgumentsHaveBeenMerged(): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request =  new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setArguments(['somePrefix' => ['someDomainObject' => StringBackedEnum::FirstCase]]);
        $expectedResult = '/typo3/test/Path?token=dummyToken&somePrefix%5BsomeDomainObject%5D=' . StringBackedEnum::FirstCase->value;
        $actualResult = $subject->buildBackendUri();
        self::assertEquals($expectedResult, $actualResult);
    }

    #[Test]
    public function buildBackendUriRespectsSection(): void
    {
        $serverRequest = $this->getRequestWithRouteAttribute()->withAttribute('extbase', new ExtbaseRequestParameters());
        $request =  new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setSection('someSection');
        $expectedResult = '/typo3/test/Path?token=dummyToken#someSection';
        self::assertEquals($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendUriCreatesAbsoluteUrisIfSpecified(): void
    {
        $request = $this->getRequestWithRouteAttribute(baseUri: 'http://baseuri/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($_SERVER))
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $mvcRequest = new Request($request);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($mvcRequest);
        $subject->setCreateAbsoluteUri(true);
        $subject->setArguments(['route' => 'module_key']);
        $backendUriBuilder = GeneralUtility::makeInstance(BackendUriBuilder::class);
        $backendUriBuilder->setRequestContext(new RequestContext(host: 'baseuri/typo3'));
        $expectedResult = 'http://baseuri/typo3/test/Path?token=dummyToken';
        self::assertSame($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendRespectsGivenControllerActionArguments(): void
    {
        $serverRequest = $this
            ->getRequestWithRouteAttribute()
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setArguments(['controller' => 'controller', 'action' => 'action']);
        $expectedResult = '/typo3/test/Path/Controller/action?token=dummyToken';
        self::assertSame($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildBackendOverwritesSubRouteIdentifierControllerActionArguments(): void
    {
        $serverRequest = $this
            ->getRequestWithRouteAttribute('module_key.controller_action')
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), self::createStub(LinkFactoryInterface::class)), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setArguments(['controller' => 'controller2', 'action' => 'action2']);
        $expectedResult = '/typo3/test/Path/Controller2/action2?token=dummyToken';
        self::assertSame($expectedResult, $subject->buildBackendUri());
    }

    #[Test]
    public function buildFrontendUriCreatesRelativeUrisByDefault(): void
    {
        $mockLinkFactory = $this->createMock(LinkFactoryInterface::class);
        $mockLinkFactory->expects($this->once())->method('createUrl')->willReturn('relative/uri');
        $serverRequest = new ServerRequest()
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $expectedResult = 'relative/uri';
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $mockLinkFactory), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        self::assertSame($expectedResult, $subject->buildFrontendUri());
    }

    #[Test]
    public function buildFrontendUriDoesNotStripLeadingSlashesFromRelativeUris(): void
    {
        $mockLinkFactory = $this->createMock(LinkFactoryInterface::class);
        $mockLinkFactory->expects($this->once())->method('createUrl')->willReturn('/relative/uri');
        $serverRequest = new ServerRequest()
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $mockLinkFactory), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $expectedResult = '/relative/uri';
        self::assertSame($expectedResult, $subject->buildFrontendUri());
    }

    #[Test]
    public function buildFrontendUriCreatesAbsoluteUrisIfSpecified(): void
    {
        $mockLinkFactory = $this->createMock(LinkFactoryInterface::class);
        $mockLinkFactory->expects($this->once())
            ->method('createUrl')
            ->with(['parameter' => 1, 'forceAbsoluteUrl' => true], self::anything())
            ->willReturn('http://baseuri/relative/uri');
        $serverRequest = new ServerRequest(new Uri('http://baseuri/'))
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $mockLinkFactory), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setTargetPageUid(1);
        $subject->setCreateAbsoluteUri(true);
        $expectedResult = 'http://baseuri/relative/uri';
        self::assertSame($expectedResult, $subject->buildFrontendUri());
    }

    #[Test]
    public function buildFrontendUriSetsAbsoluteUriSchemeIfSpecified(): void
    {
        $mockLinkFactory = $this->createMock(LinkFactoryInterface::class);
        $mockLinkFactory->expects($this->once())
            ->method('createUrl')
            ->with(['parameter' => 1, 'forceAbsoluteUrl' => true, 'forceAbsoluteUrl.' => ['scheme' => 'someScheme']], self::anything())
            ->willReturn('http://baseuri/relative/uri');
        $serverRequest = new ServerRequest(new Uri('http://baseuri/'))
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $mockLinkFactory), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $subject->setRequest($request);
        $subject->setTargetPageUid(1);
        $subject->setCreateAbsoluteUri(true);
        $subject->setAbsoluteUriScheme('someScheme');
        $expectedResult = 'http://baseuri/relative/uri';
        self::assertSame($expectedResult, $subject->buildFrontendUri());
    }

    #[Test]
    public function buildFrontendUriDoesNotSetAbsoluteUriSchemeIfCreateAbsoluteUriIsFalse(): void
    {
        $mockLinkFactory = $this->createMock(LinkFactoryInterface::class);
        $mockLinkFactory->expects($this->once())
            ->method('createUrl')
            ->with(['parameter' => 1], self::anything())
            ->willReturn('http://baseuri/relative/uri');
        $serverRequest = new ServerRequest(new Uri('http://baseuri/'))
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $request = new Request($serverRequest);
        $uriBuilder = $this->getAccessibleMock(UriBuilder::class, null, [self::createStub(ExtensionService::class), new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), new FrontendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), self::createStub(ExtensionService::class), $mockLinkFactory), new BackendUriGenerator(new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test')), GeneralUtility::makeInstance(BackendUriBuilder::class))]);
        $uriBuilder->setRequest($request);
        $uriBuilder->setTargetPageUid(1);
        $uriBuilder->setCreateAbsoluteUri(false);
        $uriBuilder->setAbsoluteUriScheme('someScheme');
        $expectedResult = 'http://baseuri/relative/uri';
        self::assertSame($expectedResult, $uriBuilder->buildFrontendUri());
    }

    #[Test]
    public function resetSetsAllOptionsToTheirDefaultValue(): void
    {
        $subject = $this->getAccessibleMock(UriBuilder::class, null, [], '', false);
        $subject
            ->setArguments(['test' => 'arguments'])
            ->setSection('testSection')
            ->setFormat('someFormat')
            ->setCreateAbsoluteUri(true)
            ->setAddQueryString(true)
            ->setArgumentsToBeExcludedFromQueryString(['test' => 'addQueryStringExcludeArguments'])
            ->setLinkAccessRestrictedPages(true)
            ->setTargetPageUid(123)
            ->setTargetPageType(321)
            ->setNoCache(true)
            ->setArgumentPrefix('testArgumentPrefix')
            ->setAbsoluteUriScheme('test')
        ;
        $subject->reset();
        self::assertEquals([], $subject->getArguments());
        self::assertEquals('', $subject->getSection());
        self::assertEquals('', $subject->getFormat());
        self::assertFalse($subject->getCreateAbsoluteUri());
        self::assertFalse($subject->getAddQueryString());
        self::assertEquals([], $subject->getArgumentsToBeExcludedFromQueryString());
        self::assertEquals('', $subject->getArgumentPrefix());
        self::assertFalse($subject->getLinkAccessRestrictedPages());
        self::assertNull($subject->getTargetPageUid());
        self::assertEquals(0, $subject->getTargetPageType());
        self::assertFalse($subject->getNoCache());
        self::assertNull($subject->getAbsoluteUriScheme());
    }
}
