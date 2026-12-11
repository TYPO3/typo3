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

namespace TYPO3\CMS\Redirects\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\PageDoktypeRegistry;
use TYPO3\CMS\Core\Domain\Access\RecordAccessVoter;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\PageTypeLinkResolver;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Page\PageLayoutResolver;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\Exception\InvalidPathException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScriptFactory;
use TYPO3\CMS\Core\TypoScript\IncludeTree\SysTemplateRepository;
use TYPO3\CMS\Core\TypoScript\IncludeTree\SysTemplateTreeBuilder;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\ConditionVerdictAwareIncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\IncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\TreeFromLineStreamBuilder;
use TYPO3\CMS\Core\TypoScript\IncludeTree\TsConfigTreeBuilder;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Core\TypoScript\SiteTypoScriptHashCalculator;
use TYPO3\CMS\Core\TypoScript\Tokenizer\LossyTokenizer;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\CMS\Frontend\Page\PageInformationFactory;
use TYPO3\CMS\Redirects\Service\RedirectCacheService;
use TYPO3\CMS\Redirects\Service\RedirectService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * @todo: It looks as if these should be merged into existing functional RedirectServiceTest
 *        to avoid setUp() and mocking party.
 */
#[AllowMockObjectsWithoutExpectations]
#[BackupGlobals(true)]
final class RedirectServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private Stub&RedirectCacheService $redirectCacheServiceStub;
    private MockObject&LinkService $linkServiceMock;

    private RedirectService $redirectService;

    private Stub&SiteFinder $siteFinder;

    private MockObject&LoggerInterface $loggerMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->redirectCacheServiceStub = self::createStub(RedirectCacheService::class);
        $this->linkServiceMock = $this->getMockBuilder(LinkService::class)->disableOriginalConstructor()->getMock();
        $this->siteFinder = self::createStub(SiteFinder::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->redirectService = new RedirectService(
            $this->redirectCacheServiceStub,
            $this->linkServiceMock,
            $this->siteFinder,
            new NoopEventDispatcher(),
            new PageInformationFactory(
                new Context(),
                new NoopEventDispatcher(),
                self::createStub(LoggerInterface::class),
                new RecordAccessVoter(new NoopEventDispatcher(), self::createStub(TcaSchemaFactory::class)),
                self::createStub(ErrorController::class),
                new SysTemplateRepository(new NoopEventDispatcher(), self::createStub(ConnectionPool::class), new Context()),
                self::createStub(PageLayoutResolver::class),
                self::createStub(TcaSchemaFactory::class),
                self::createStub(PageTypeLinkResolver::class),
                self::createStub(PageDoktypeRegistry::class),
                self::createStub(PageRepository::class),
                self::createStub(RecordFactory::class),
            ),
            new FrontendTypoScriptFactory(
                self::createStub(ContainerInterface::class),
                new NoopEventDispatcher(),
                new SysTemplateTreeBuilder(
                    self::createStub(ConnectionPool::class),
                    self::createStub(PackageManager::class),
                    new Context(),
                    new TreeFromLineStreamBuilder(new FileNameValidator()),
                    self::createStub(SetRegistry::class),
                    new SiteTypoScriptHashCalculator(),
                ),
                new LossyTokenizer(),
                new IncludeTreeTraverser(),
                new ConditionVerdictAwareIncludeTreeTraverser(),
                new SiteTypoScriptHashCalculator(),
            ),
            self::createStub(PhpFrontend::class),
            $this->loggerMock,
            new TypoLinkCodecService(new NoopEventDispatcher()),
            new Locales(),
            new Context(),
            $this->createPageTsConfigFactory(),
            self::createStub(ConnectionPool::class),
            self::createStub(TcaSchemaFactory::class),
            self::createStub(PageRenderer::class),
        );
    }

    #[Test]
    public function getTargetUrlReturnsNullIfUrlCouldNotBeResolved(): void
    {
        $this->linkServiceMock->method('resolve')->willThrowException(new InvalidPathException('', 1516531195));
        $result = $this->redirectService->getTargetUrl(['target' => 'invalid'], new ServerRequest(new Uri()));
        self::assertNull($result);
    }

    #[Test]
    public function getTargetUrlReturnsUrlForTypeUrl(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlReturnsUrlForTypeFile(): void
    {
        $fileStub = self::createStub(File::class);
        $fileStub->method('getPublicUrl')->willReturn('https://example.com/file.txt');
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_FILE,
            'file' => $fileStub,
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/file.txt');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlReturnsUrlForTypeFolder(): void
    {
        $folderStub = self::createStub(Folder::class);
        $folderStub->method('getPublicUrl')->willReturn('https://example.com/folder/');
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
        ];
        $folder = $folderStub;
        $linkDetails = [
            'type' => LinkService::TYPE_FOLDER,
            'folder' => $folder,
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com/');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/folder/');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlRespectsForceHttps(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'keep_query_parameters' => '0',
            'force_https' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'http://example.com',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlAddsExistingQueryParams(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/?foo=1&bar=2',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com/?bar=2&baz=4&foo=1');
        $request = new ServerRequest($source);
        $request = $request->withQueryParams(['bar' => 3, 'baz' => 4]);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/?bar=2&baz=4&foo=1');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlReplacesTheKeptQueryParamsAsPhpReadsTheirNames(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/?tx_news[id]=3&tag[]=1&mode=safe',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com/?tx_news[id]=1&tx_news[action]=show&tag[]=5&tag[]=6&mode=evil&q=a+b');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        // An overruled parameter is replaced at its position, "tag[]" adds a new entry to the list, as PHP reads it
        $uri = new Uri('https://example.com/?tx_news[id]=3&tx_news[action]=show&tag[]=5&tag[]=6&mode=safe&q=a+b&tag[]=1');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlAddsTheAdditionalParamsAndTheTargetQueryToTheKeptQueryParams(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com - - - &tag[]=2&mode=configured',
            'force_https' => '0',
            'keep_query_parameters' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/?tag[]=3&mode=target',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with('https://example.com')->willReturn($linkDetails);

        $source = new Uri('https://example.com/?tag[]=1&mode=request&q=a+b');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/?tag[]=1&mode=target&q=a+b&tag[]=2&tag[]=3');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlReplacesAnIndexedListEntryAtItsPosition(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com - - - &tag[0]=1',
            'force_https' => '0',
            'keep_query_parameters' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with('https://example.com')->willReturn($linkDetails);

        $request = new ServerRequest(new Uri('https://example.com/?tag[0]=5&tag[1]=6'));
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/?tag[0]=1&tag[1]=6');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlKeepsAnAdditionalParamThatPhpDoesNotReadAsItIsWritten(): void
    {
        $redirectTargetMatch = [
            'target' => 'https://example.com - - - &[a]=1&=2&b=3',
            'force_https' => '0',
            'keep_query_parameters' => '1',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://example.com/',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with('https://example.com')->willReturn($linkDetails);

        $request = new ServerRequest(new Uri('https://example.com/?q=a+b'));
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://example.com/?q=a+b&[a]=1&=2&b=3');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlRespectsAdditionalParametersFromTypolink(): void
    {
        $redirectService = $this->getMockBuilder(RedirectService::class)
            ->onlyMethods(['getUriFromCustomLinkDetails'])
            ->setConstructorArgs([
                $this->redirectCacheServiceStub,
                $this->linkServiceMock,
                $this->siteFinder,
                new NoopEventDispatcher(),
                new PageInformationFactory(
                    new Context(),
                    new NoopEventDispatcher(),
                    self::createStub(LoggerInterface::class),
                    new RecordAccessVoter(new NoopEventDispatcher(), self::createStub(TcaSchemaFactory::class)),
                    self::createStub(ErrorController::class),
                    new SysTemplateRepository(new NoopEventDispatcher(), self::createStub(ConnectionPool::class), new Context()),
                    self::createStub(PageLayoutResolver::class),
                    self::createStub(TcaSchemaFactory::class),
                    self::createStub(PageTypeLinkResolver::class),
                    self::createStub(PageDoktypeRegistry::class),
                    self::createStub(PageRepository::class),
                    self::createStub(RecordFactory::class),
                ),
                new FrontendTypoScriptFactory(
                    self::createStub(ContainerInterface::class),
                    new NoopEventDispatcher(),
                    new SysTemplateTreeBuilder(
                        self::createStub(ConnectionPool::class),
                        self::createStub(PackageManager::class),
                        new Context(),
                        new TreeFromLineStreamBuilder(new FileNameValidator()),
                        self::createStub(SetRegistry::class),
                        new SiteTypoScriptHashCalculator(),
                    ),
                    new LossyTokenizer(),
                    new IncludeTreeTraverser(),
                    new ConditionVerdictAwareIncludeTreeTraverser(),
                    new SiteTypoScriptHashCalculator(),
                ),
                self::createStub(PhpFrontend::class),
                self::createStub(LoggerInterface::class),
                new TypoLinkCodecService(new NoopEventDispatcher()),
                new Locales(),
                new Context(),
                $this->createPageTsConfigFactory(),
                self::createStub(ConnectionPool::class),
                self::createStub(TcaSchemaFactory::class),
                self::createStub(PageRenderer::class),
            ])
            ->getMock();

        $pageRecord = 't3://page?uid=13';
        $redirectTargetMatch = [
            'target' => $pageRecord . ' - - - foo=bar',
            'force_https' => 1,
            'keep_query_parameters' => 1,
        ];

        $linkDetails = [
            'pageuid' => 13,
            'type' => LinkService::TYPE_PAGE,
            'typoLinkParameter' => $pageRecord,
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($pageRecord)->willReturn($linkDetails);

        $queryParams = [];
        $queryParams['foo'] = 'bar';
        $uri = new Uri('/page?foo=bar');

        $frontendUserAuthentication = new FrontendUserAuthentication();
        $site = new Site('dummy', 13, []);
        $request = new ServerRequest($uri);
        $request = $request->withQueryParams($queryParams);
        $request = $request->withAttribute('site', $site);
        $request = $request->withAttribute('frontend.user', $frontendUserAuthentication);
        $redirectService->expects($this->atLeastOnce())->method('getUriFromCustomLinkDetails')
            ->with($redirectTargetMatch, $site, $linkDetails, $queryParams, $request)
            ->willReturn($uri);
        $result = $redirectService->getTargetUrl($redirectTargetMatch, $request);

        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlReplaceRegExpCaptureGroup(): void
    {
        $redirectTargetMatch = [
            'source_path' => '#^/foo/(.*)#',
            'target' => 'https://anotherdomain.com/$1',
            'force_https' => '0',
            'keep_query_parameters' => '1',
            'is_regexp' => 1,
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://anotherdomain.com/$1',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri('https://example.com/foo/bar');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri('https://anotherdomain.com/bar');
        self::assertEquals($uri, $result);
    }

    #[Test]
    public function getTargetUrlDoesNotLogUnsafeCaptureGroupWarningForUnusedCaptureGroups(): void
    {
        $redirectTargetMatch = [
            'uid' => 1,
            'source_path' => '#^/partner\?tx_extension_clients.+client(?:%5D|\])=([A-Z0-9]+)#',
            'target' => '/partner/$1',
            'force_https' => '0',
            'keep_query_parameters' => 0,
            'is_regexp' => 1,
            'respect_query_parameters' => 1,
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => '/partner/$1',
        ];
        $this->linkServiceMock->method('resolve')->willReturn($linkDetails);
        $this->loggerMock->expects($this->never())->method('warning');

        $source = new Uri('https://example.com/partner?tx_extension_clients[controller]=Clients&tx_extension_clients[client]=ACME1');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        self::assertSame('/partner/ACME1', $result->getPath());
    }

    #[Test]
    public function getTargetUrlLogsUnsafeCaptureGroupWarningForUsedCaptureGroupContainingQuery(): void
    {
        $redirectTargetMatch = [
            'uid' => 1,
            'source_path' => '#^/unsafe-(.*)#',
            'target' => 'https://anotherdomain.com/$1',
            'force_https' => '0',
            'keep_query_parameters' => 0,
            'is_regexp' => 1,
            'respect_query_parameters' => 1,
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => 'https://anotherdomain.com/$1',
        ];
        $this->linkServiceMock->method('resolve')->willReturn($linkDetails);
        $this->loggerMock->expects($this->once())->method('warning');

        $source = new Uri('https://example.com/unsafe-others?option=com_content');
        $request = new ServerRequest($source);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        self::assertEquals(new Uri('https://anotherdomain.com/others'), $result);
    }

    public static function getTargetUrlWithQueryReplaceRegExpCaptureGroupDataProvider(): array
    {
        $cyrilicPlain = 'АВГДЄЅЗИѲІКЛМНѮѺПЧ';
        return [
            'index.php with query capture group - plain value' => [
                '#^/index.php\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1',
                'https://example.com/index.php?option=com_content&page=target',
                'https://anotherdomain.com/target',
            ],
            'index.php with query capture group - cyrilic value' => [
                '#^/index.php\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index.php?option=com_content&page=%s', $cyrilicPlain),
                sprintf('https://anotherdomain.com/%s', $cyrilicPlain),
            ],
            'capture group in path and query capture group - cyrilic value' => [
                '#^/index-(.*).php\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1/$2',
                sprintf('https://example.com/index-%s.php?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/%s/cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
            ],
            'cyrilic path with non-cyrilic capture group' => [
                sprintf('#^/index-%s.php\?option=com_content&page=(.*)#', $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s.php?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/cyrilic-%s', $cyrilicPlain),
            ],
            'cyrilic path with cyrilic capture group' => [
                sprintf('#^/index-%s.php\?option=com_content&page=(.*)#', $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s.php?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/cyrilic-%s', $cyrilicPlain),
            ],
            'cyrilic path with cyrilic capture group with cyrilic prefix' => [
                sprintf('#^/index-%s.php\?option=com_content&page=%s(.*)#', $cyrilicPlain, $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s.php?option=com_content&page=%scyrilic-%s', $cyrilicPlain, $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/cyrilic-%s', $cyrilicPlain),
            ],
        ];
    }

    #[DataProvider('getTargetUrlWithQueryReplaceRegExpCaptureGroupDataProvider')]
    #[Test]
    public function getTargetUrlWithQueryReplaceRegExpCaptureGroup(
        string $redirectSourcePath,
        string $redirectTarget,
        string $requestUri,
        string $expectedRedirectUri
    ) {
        $redirectTargetMatch = [
            'uid' => 1,
            'source_path' => $redirectSourcePath,
            'target' => $redirectTarget,
            'force_https' => '0',
            'keep_query_parameters' => 0,
            'is_regexp' => 1,
            'respect_query_parameters' => 1,
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => $redirectTarget,
            'query' => '',
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri($requestUri);
        $queryParams = [];
        parse_str($source->getQuery(), $queryParams);
        $request = new ServerRequest($source);
        $request = $request->withQueryParams($queryParams);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri($expectedRedirectUri);
        self::assertEquals($uri, $result);
    }

    public static function getTargetUrlWithQueryAndSlashReplaceRegExpCaptureGroupDataProvider(): array
    {
        $cyrilicPlain = 'АВГДЄЅЗИѲІКЛМНѮѺПЧ';
        return [
            'index with path slash with query capture group - plain value' => [
                '#^/index/\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1',
                'https://example.com/index/?option=com_content&page=target',
                'https://anotherdomain.com/target?option=com_content&page=target',
            ],
            'index with query capture group - cyrilic value' => [
                '#^/index/\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index/?option=com_content&page=%s', $cyrilicPlain),
                sprintf('https://anotherdomain.com/%s?option=com_content&page=%s', $cyrilicPlain, $cyrilicPlain),
            ],
            'capture group in path and query capture group - cyrilic value' => [
                '#^/index-(.*)/\?option=com_content&page=(.*)#',
                'https://anotherdomain.com/$1/$2',
                sprintf('https://example.com/index-%s/?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/%s/cyrilic-%s?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain, $cyrilicPlain),
            ],
            'cyrilic path with non-cyrilic capture group' => [
                sprintf('#^/index-%s/\?option=com_content&page=(.*)#', $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s/?option=com_content&page=cyrilic', $cyrilicPlain),
                'https://anotherdomain.com/cyrilic?option=com_content&page=cyrilic',
            ],
            'cyrilic path with cyrilic capture group' => [
                sprintf('#^/index-%s/\?option=com_content&page=(.*)#', $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s/?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/cyrilic-%s?option=com_content&page=cyrilic-%s', $cyrilicPlain, $cyrilicPlain),
            ],
            'cyrilic path with cyrilic capture group with cyrilic prefix' => [
                sprintf('#^/index-%s/\?option=com_content&page=%s(.*)#', $cyrilicPlain, $cyrilicPlain),
                'https://anotherdomain.com/$1',
                sprintf('https://example.com/index-%s/?option=com_content&page=%scyrilic-%s', $cyrilicPlain, $cyrilicPlain, $cyrilicPlain),
                sprintf('https://anotherdomain.com/cyrilic-%s?option=com_content&page=%scyrilic-%s', $cyrilicPlain, $cyrilicPlain, $cyrilicPlain),
            ],
        ];
    }

    #[DataProvider('getTargetUrlWithQueryAndSlashReplaceRegExpCaptureGroupDataProvider')]
    #[Test]
    public function getTargetUrlWithQueryAndSlashReplaceRegExpCaptureGroup(
        string $redirectSourcePath,
        string $redirectTarget,
        string $requestUri,
        string $expectedRedirectUri
    ) {
        $redirectTargetMatch = [
            'uid' => 1,
            'source_path' => $redirectSourcePath,
            'target' => $redirectTarget,
            'force_https' => '0',
            'keep_query_parameters' => '1',
            'is_regexp' => 1,
            'respect_query_parameters' => 1,
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_URL,
            'url' => $redirectTarget,
        ];
        $this->linkServiceMock->expects($this->atLeastOnce())->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

        $source = new Uri($requestUri);
        $queryParams = [];
        parse_str($source->getQuery(), $queryParams);
        $request = new ServerRequest($source);
        $request = $request->withQueryParams($queryParams);
        $request = $request->withAttribute('site', new Site('dummy', 13, []));
        $result = $this->redirectService->getTargetUrl($redirectTargetMatch, $request);

        $uri = new Uri($expectedRedirectUri);
        self::assertEquals($uri, $result);
    }

    private function createPageTsConfigFactory(): PageTsConfigFactory
    {
        return new PageTsConfigFactory(
            self::createStub(ContainerInterface::class),
            new LossyTokenizer(),
            new TsConfigTreeBuilder(
                new TreeFromLineStreamBuilder(new FileNameValidator()),
                self::createStub(PackageManager::class),
                self::createStub(EventDispatcher::class),
                self::createStub(SiteFinder::class),
                self::createStub(SetRegistry::class),
            ),
            self::createStub(PhpFrontend::class),
            self::createStub(PackageManager::class),
        );
    }
}
