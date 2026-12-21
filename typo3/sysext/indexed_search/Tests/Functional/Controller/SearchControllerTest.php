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

namespace TYPO3\CMS\IndexedSearch\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface;
use TYPO3\CMS\Core\LinkHandling\LinkResult;
use TYPO3\CMS\Core\LinkHandling\LinkResultInterface;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Pagination\PaginationInterface;
use TYPO3\CMS\Core\Pagination\SimplePagination;
use TYPO3\CMS\Core\Pagination\SlidingWindowPagination;
use TYPO3\CMS\Core\Resource\TextExtraction\StructuredTextExtractorInterface;
use TYPO3\CMS\Core\Resource\TextExtraction\TextExtractorRegistry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\CMS\Frontend\Typolink\LinkFactory;
use TYPO3\CMS\IndexedSearch\Controller\SearchController;
use TYPO3\CMS\IndexedSearch\Domain\Repository\IndexSearchRepository;
use TYPO3\CMS\IndexedSearch\Event\AfterSearchResultSetsAreGeneratedEvent;
use TYPO3\CMS\IndexedSearch\Lexer;
use TYPO3\CMS\IndexedSearch\Pagination\SlicePaginator;
use TYPO3\CMS\IndexedSearch\Service\ExternalMediaTypes;
use TYPO3\CMS\IndexedSearch\TextExtraction\ExternalToolConfiguration;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SearchControllerTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $coreExtensionsToLoad = [
        'indexed_search',
    ];

    protected array $configurationToUseInTestInstance = [
        'LANG' => [
            'resourceOverrides' => [
                'EXT:indexed_search/Resources/Private/Language/locallang.xlf' => [
                    'EXT:indexed_search/Tests/Functional/Fixtures/Language/locallang_media_types.xlf',
                ],
            ],
        ],
    ];

    #[Test]
    public function afterSearchResultSetsAreGeneratedEventIsDispatchedAndAllowsReplacingPaginationInAllResultSets(): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');

        /** @var AfterSearchResultSetsAreGeneratedEvent|null $receivedEvent */
        $receivedEvent = null;
        $listenerInvocations = 0;

        $container->set(
            'modify-search-result-sets-listener',
            static function (AfterSearchResultSetsAreGeneratedEvent $event) use (&$receivedEvent, &$listenerInvocations): void {
                $listenerInvocations++;
                $receivedEvent = $event;

                $modifiedResultSets = $event->getResultSets();
                foreach ($modifiedResultSets as $key => $resultSet) {
                    if (($resultSet['pagination'] ?? null) instanceof SimplePagination) {
                        /** @var SimplePagination $pagination */
                        $pagination = $resultSet['pagination'];
                        $modifiedResultSets[$key]['pagination'] = new SlidingWindowPagination($pagination->getPaginator(), 7);
                    }
                }
                $event->setResultSets($modifiedResultSets);
            }
        );

        $listenerProvider = $container->get(ListenerProvider::class);
        $listenerProvider->addListener(
            AfterSearchResultSetsAreGeneratedEvent::class,
            'modify-search-result-sets-listener'
        );

        $view = self::createStub(ViewInterface::class);
        $serverRequest = new ServerRequest('https://example.com/', 'GET')
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $extbaseRequest = new Request($serverRequest);

        $controller = new class (
            $this->createStub(Context::class),
            $this->createStub(IndexSearchRepository::class),
            $this->createStub(TypoScriptService::class),
            $this->createStub(Lexer::class),
            $this->createStub(LinkFactory::class),
            $this->createStub(PageRepository::class),
            $this->get(ExternalMediaTypes::class),
            $this->createStub(LanguageServiceFactory::class),
        ) extends SearchController {
            public function initializeForTest(ViewInterface $view, Request $request): void
            {
                $this->view = $view;
                $this->request = $request;
            }

            public function callDispatchAfterSearchResultSetsAreGeneratedEvent(array $resultSets, array $searchData, array $searchWords): array
            {
                return $this->dispatchAfterSearchResultSetsAreGeneratedEvent($resultSets, $searchData, $searchWords);
            }
        };

        $controller->injectEventDispatcher($this->get(EventDispatcherInterface::class));
        $controller->initializeForTest($view, $extbaseRequest);

        $searchData = [
            'pointer' => 0,
            'numberOfResults' => 10,
            'sections' => '',
            'group' => '',
            'extResume' => 0,
        ];
        $searchWords = [
            ['sword' => 'typo3'],
        ];
        $resultSets = [
            -1 => [
                'pagination' => new SimplePagination(new SlicePaginator([], 1, 20, 10)),
                'count' => 1,
            ],
            13 => [
                'pagination' => new SimplePagination(new SlicePaginator([], 2, 20, 10)),
                'count' => 2,
            ],
        ];

        $result = $controller->callDispatchAfterSearchResultSetsAreGeneratedEvent($resultSets, $searchData, $searchWords);

        self::assertInstanceOf(AfterSearchResultSetsAreGeneratedEvent::class, $receivedEvent);
        self::assertSame(1, $listenerInvocations);
        self::assertSame($searchData, $receivedEvent->getSearchData());
        self::assertSame($searchWords, $receivedEvent->getSearchWords());
        self::assertSame($view, $receivedEvent->getView());
        self::assertSame($extbaseRequest, $receivedEvent->getRequest());
        self::assertInstanceOf(SlidingWindowPagination::class, $result[-1]['pagination']);
        self::assertInstanceOf(SlidingWindowPagination::class, $result[13]['pagination']);
    }

    #[Test]
    public function paginationSettingSwitchesBetweenSimpleAndSlidingWindowPagination(): void
    {
        $controller = new class (
            $this->createStub(Context::class),
            $this->createStub(IndexSearchRepository::class),
            $this->createStub(TypoScriptService::class),
            $this->createStub(Lexer::class),
            $this->createStub(LinkFactory::class),
            $this->createStub(PageRepository::class),
            $this->get(ExternalMediaTypes::class),
            $this->createStub(LanguageServiceFactory::class),
        ) extends SearchController {
            public function callBuildPagination(array $searchData, array $rows, int $count): PaginationInterface
            {
                return $this->buildPagination($searchData, $rows, $count);
            }

            public function setSettingsForTest(array $settings): void
            {
                $this->settings = $settings;
            }
        };

        $searchData = [
            'pointer' => 10,
            'numberOfResults' => 10,
        ];
        $resultRows = array_fill(0, 10, ['item_title' => 'Result']);
        $resultCount = 200;

        $controller->setSettingsForTest([
            'pagination_type' => 'simple',
            'page_links' => 5,
        ]);
        $simplePagination = $controller->callBuildPagination($searchData, $resultRows, $resultCount);
        self::assertInstanceOf(SimplePagination::class, $simplePagination);
        self::assertCount(20, $simplePagination->getAllPageNumbers());

        $controller->setSettingsForTest([
            'pagination_type' => 'slidingWindow',
            'page_links' => 5,
        ]);
        $slidingWindowPagination = $controller->callBuildPagination($searchData, $resultRows, $resultCount);
        self::assertInstanceOf(SlidingWindowPagination::class, $slidingWindowPagination);
        self::assertSame([9, 10, 11, 12, 13], $slidingWindowPagination->getAllPageNumbers());

        $controller->setSettingsForTest([
            'pagination_type' => 'invalid',
        ]);
        $fallbackPagination = $controller->callBuildPagination($searchData, $resultRows, $resultCount);
        self::assertInstanceOf(SimplePagination::class, $fallbackPagination);
        self::assertCount(20, $fallbackPagination->getAllPageNumbers());
    }

    #[Test]
    public function searchActionWritesSearchStatisticsOnceForMultipleFreeIndexUids(): void
    {
        $searchRepository = $this->createMock(IndexSearchRepository::class);
        $searchRepository->method('doSearch')->willReturn(false);
        $searchRepository->method('getIndexConfigurationById')->willReturn(null);
        $searchRepository->expects($this->once())->method('writeSearchStat')->with(1, [['sword' => 'typo3', 'oper' => 'AND']]);

        $controller = new class (
            $this->createStub(Context::class),
            $searchRepository,
            $this->createStub(TypoScriptService::class),
            $this->createStub(Lexer::class),
            $this->createStub(LinkFactory::class),
            $this->createStub(PageRepository::class),
            $this->get(ExternalMediaTypes::class),
            $this->createStub(LanguageServiceFactory::class),
        ) extends SearchController {
            public function prepareForTest(ViewInterface $view, Request $request): void
            {
                $this->view = $view;
                $this->request = $request;
                $this->settings = ['results' => []];
            }

            protected function initialize(array $searchData = []): array
            {
                $this->searchWords = [['sword' => 'typo3', 'oper' => 'AND']];
                return ['freeIndexUid' => '1,2,3'];
            }

            protected function getDisplayResults(array $searchData, array $searchWords, array|bool $resultData, int $freeIndexUid = -1): array
            {
                return [];
            }
        };
        $pageInformation = new PageInformation();
        $pageInformation->setId(1);
        $serverRequest = new ServerRequest('https://example.com/', 'GET')
            ->withAttribute('extbase', new ExtbaseRequestParameters())
            ->withAttribute('frontend.page.information', $pageInformation);
        $controller->injectEventDispatcher($this->get(EventDispatcherInterface::class));
        $controller->injectResponseFactory($this->get(ResponseFactoryInterface::class));
        $controller->injectStreamFactory($this->get(StreamFactoryInterface::class));
        $controller->prepareForTest(self::createStub(ViewInterface::class), new Request($serverRequest));

        $controller->searchAction(['sword' => 'typo3', 'freeIndexUid' => '1,2,3']);
    }

    #[Test]
    public function indexConfigurationOptionsAreEmptyIfBlindFreeIndexUidIsSet(): void
    {
        $controller = $this->createControllerWithSettings(['blind' => ['freeIndexUid' => 1]]);
        self::assertSame([], $this->callProtectedMethod($controller, 'getAllAvailableIndexConfigurationsOptions'));
    }

    #[Test]
    public function indexConfigurationOptionsAreAvailableIfBlindFreeIndexUidIsDisabled(): void
    {
        $controller = $this->createControllerWithSettings(['blind' => ['freeIndexUid' => 0]]);
        self::assertNotSame([], $this->callProtectedMethod($controller, 'getAllAvailableIndexConfigurationsOptions'));
    }

    #[Test]
    public function extendedSearchCanBeEnabledViaDefaultOptions(): void
    {
        $controller = $this->createControllerWithSettings(['defaultOptions' => ['extendedSearch' => 1]]);
        self::assertSame(['extendedSearch' => 1, 'sword' => 'foo'], $this->callProtectedMethod($controller, 'applyDefaultOptions', ['sword' => 'foo']));
        self::assertSame(['extendedSearch' => 0], $this->callProtectedMethod($controller, 'applyDefaultOptions', ['extendedSearch' => 0]));
    }

    #[Test]
    public function mediaTypeOptionsContainFileTypeOfCustomTextExtractorWithLabel(): void
    {
        $epubTextExtractor = self::createStub(StructuredTextExtractorInterface::class);
        $epubTextExtractor->method('getSupportedMimeTypes')->willReturn(['application/epub+zip']);
        $externalMediaTypes = new ExternalMediaTypes(new TextExtractorRegistry([$epubTextExtractor]), $this->get(ExternalToolConfiguration::class));
        $controller = $this->createControllerWithSettings(['blind' => ['mediaType' => 0], 'mediaList' => ''], $externalMediaTypes);
        $site = new Site('website-local', 1, ['base' => 'https://example.com/', 'languages' => []]);
        $request = new ServerRequest('https://example.com/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage())
            ->withAttribute('extbase', new ExtbaseRequestParameters());
        $GLOBALS['TYPO3_REQUEST'] = $request;
        new \ReflectionProperty($controller, 'request')->setValue($controller, new Request($request));

        $options = $this->callProtectedMethod($controller, 'getAllAvailableMediaTypesOptions');

        self::assertSame('E-books', $options['epub'] ?? null);
    }

    private function createControllerWithSettings(array $settings, ?ExternalMediaTypes $externalMediaTypes = null): SearchController
    {
        $controller = new SearchController(
            self::createStub(Context::class),
            self::createStub(IndexSearchRepository::class),
            self::createStub(TypoScriptService::class),
            self::createStub(Lexer::class),
            self::createStub(LinkFactory::class),
            self::createStub(PageRepository::class),
            $externalMediaTypes ?? $this->get(ExternalMediaTypes::class),
            self::createStub(LanguageServiceFactory::class),
        );
        new \ReflectionProperty($controller, 'settings')->setValue($controller, $settings);
        return $controller;
    }

    private function callProtectedMethod(SearchController $controller, string $method, mixed ...$arguments): mixed
    {
        return new \ReflectionMethod($controller, $method)->invoke($controller, ...$arguments);
    }

    #[Test]
    public function linkToSearchResultHandsOverResultRow(): void
    {
        $linkRequest = null;
        $linkFactory = self::createStub(LinkFactoryInterface::class);
        $linkFactory->method('createLink')->willReturnCallback(
            static function (string $linkText, array $linkConfiguration, ServerRequestInterface $request) use (&$linkRequest): LinkResultInterface {
                $linkRequest = $request;
                return new LinkResult('page', '/result');
            }
        );
        $controller = new class (
            $this->get(Context::class),
            self::createStub(IndexSearchRepository::class),
            self::createStub(TypoScriptService::class),
            self::createStub(Lexer::class),
            $linkFactory,
            self::createStub(PageRepository::class),
            $this->get(ExternalMediaTypes::class),
            self::createStub(LanguageServiceFactory::class),
        ) extends SearchController {
            public function linkResultRow(Request $request, array $row): LinkResultInterface
            {
                $this->request = $request;
                return $this->linkPage(13, $row, 'Result');
            }
        };
        $pluginContentObject = $this->get(ContentObjectRenderer::class);
        $request = new Request(
            new ServerRequest('https://example.com/')
                ->withAttribute('extbase', new ExtbaseRequestParameters())
                ->withAttribute('currentContentObject', $pluginContentObject)
        );
        $row = ['uid' => 13, 'data_page_type' => 0, 'sys_language_uid' => 0, 'item_title' => 'Result'];

        $controller->linkResultRow($request, $row);

        $contentObjectRenderer = $linkRequest?->getAttribute('currentContentObject');
        self::assertInstanceOf(ContentObjectRenderer::class, $contentObjectRenderer);
        self::assertSame($row, $contentObjectRenderer->data);
        self::assertSame('pages:13', $contentObjectRenderer->currentRecord);
        self::assertSame([], $pluginContentObject->data);
    }
}
