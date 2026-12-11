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

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\PageDoktypeRegistry;
use TYPO3\CMS\Core\Domain\Access\RecordAccessVoter;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\PageTypeLinkResolver;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Page\PageLayoutResolver;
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
#[BackupGlobals(true)]
final class RedirectServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private MockObject&RedirectCacheService $redirectCacheServiceMock;
    private MockObject&LinkService $linkServiceMock;

    private RedirectService $redirectService;

    private MockObject&SiteFinder $siteFinder;

    private MockObject&LoggerInterface $loggerMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->redirectCacheServiceMock = $this->getMockBuilder(RedirectCacheService::class)->disableOriginalConstructor()->getMock();
        $this->linkServiceMock = $this->getMockBuilder(LinkService::class)->disableOriginalConstructor()->getMock();
        $this->siteFinder = $this->getMockBuilder(SiteFinder::class)->disableOriginalConstructor()->getMock();
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->redirectService = new RedirectService(
            $this->redirectCacheServiceMock,
            $this->linkServiceMock,
            $this->siteFinder,
            new NoopEventDispatcher(),
            new PageInformationFactory(
                new Context(),
                new NoopEventDispatcher(),
                $this->createMock(Logger::class),
                new RecordAccessVoter(new NoopEventDispatcher(), $this->createMock(TcaSchemaFactory::class)),
                $this->createMock(ErrorController::class),
                new SysTemplateRepository(new NoopEventDispatcher(), $this->createMock(ConnectionPool::class), new Context()),
                $this->createMock(PageLayoutResolver::class),
                $this->createMock(TcaSchemaFactory::class),
                $this->createMock(PageTypeLinkResolver::class),
                $this->createMock(PageDoktypeRegistry::class),
            ),
            new FrontendTypoScriptFactory(
                $this->createMock(ContainerInterface::class),
                new NoopEventDispatcher(),
                new SysTemplateTreeBuilder(
                    $this->createMock(ConnectionPool::class),
                    $this->createMock(PackageManager::class),
                    new Context(),
                    new TreeFromLineStreamBuilder(new FileNameValidator()),
                    $this->createMock(SetRegistry::class),
                    new SiteTypoScriptHashCalculator(),
                ),
                new LossyTokenizer(),
                new IncludeTreeTraverser(),
                new ConditionVerdictAwareIncludeTreeTraverser(),
                new SiteTypoScriptHashCalculator(),
            ),
            $this->createMock(PhpFrontend::class),
            $this->loggerMock,
            new TypoLinkCodecService(new NoopEventDispatcher()),
            $this->createPageTsConfigFactory(),
            self::createStub(ConnectionPool::class),
            self::createStub(TcaSchemaFactory::class),
        );

        $GLOBALS['SIM_ACCESS_TIME'] = 42;
    }

    #[Test]
    public function matchRedirectReturnsNullIfNoRedirectsExist(): void
    {
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            ['example.com', []],
            ['*', []],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'foo');

        self::assertNull($result);
    }

    #[DataProvider('matchRedirectReturnsRedirectOnFlatMatchDataProvider')]
    #[Test]
    public function matchRedirectReturnsRedirectOnFlatMatch(string $path = ''): void
    {
        $row = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'flat' => [
                        $path . '/' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', rawurlencode($path));

        self::assertSame($row, $result);
    }

    public static function matchRedirectReturnsRedirectOnFlatMatchDataProvider(): array
    {
        return [
            'default case' => [
                'foo',
            ],
            'umlauts' => [
                'äöü',
            ],
            'various special chars' => [
                'special-chars-«-∑-€-®-†-Ω-¨-ø-π-å-‚-∂-ƒ-©-ª-º-∆-@-¥-≈-ç-√-∫-~-µ-∞-…-–',
            ],
            'chinese' => [
                '应用',
            ],
            'hindi' => [
                'कंपनी',
            ],
            'cyrilic' => [
                'cyrilic-АВГДЄЅЗИѲІКЛМНѮѺПЧ',
            ],
        ];
    }

    #[Test]
    public function matchRedirectReturnsRedirectOnRespectQueryParametersMatch(): void
    {
        $row = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'respect_query_parameters' => [
                        'index.php?id=123' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'index.php', 'id=123');

        self::assertSame($row, $result);
    }

    public static function matchRedirectReturnsRedirectOnRespectQueryParametersMatchWithBracketsDataProvider(): array
    {
        return [
            'source path with brackets' => [
                '/foo?tx_myext[action]=list',
            ],
            'source path with encoded brackets' => [
                '/foo?tx_myext%5Baction%5D=list',
            ],
        ];
    }

    #[DataProvider('matchRedirectReturnsRedirectOnRespectQueryParametersMatchWithBracketsDataProvider')]
    #[Test]
    public function matchRedirectReturnsRedirectOnRespectQueryParametersMatchWithBrackets(string $sourcePath): void
    {
        $row = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'respect_query_parameters' => [
                        $sourcePath => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', '/foo', 'tx_myext%5Baction%5D=list');

        self::assertSame($row, $result);
    }

    #[Test]
    public function matchRedirectReturnsRedirectOnRespectQueryParametersMatchWithSlash(): void
    {
        $row = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'respect_query_parameters' => [
                        'index.php/?id=123' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'index.php', 'id=123');

        self::assertSame($row, $result);
    }

    #[Test]
    public function matchRedirectReturnsRedirectOnFullRespectQueryParametersMatch(): void
    {
        $row = [
            'target' => 'https://example.com/target',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'respect_query_parameters' => [
                        'index.php?id=123&a=b' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'index.php', 'id=123&a=b');

        self::assertSame($row, $result);
    }

    #[Test]
    public function matchRedirectReturnsNullOnPartialRespectQueryParametersMatch(): void
    {
        $row = [
            'target' => 'https://example.com/target',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'respect_query_parameters' => [
                        'index.php?id=123&a=b' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'index.php', 'id=123&a=a');

        self::assertNull($result);
    }

    #[Test]
    public function matchRedirectReturnsMatchingRedirectWithMatchingQueryParametersOverMatchingPath(): void
    {
        $row1 = [
            'target' => 'https://example.com/no-promotion',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '0',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $row2 = [
            'target' => 'https://example.com/promotion',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'respect_query_parameters' => '1',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'flat' => [
                        'special/page/'
                            => [
                                1 => $row1,
                            ],
                    ],
                    'respect_query_parameters' => [
                        'special/page?key=998877' => [
                            1 => $row2,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'special/page', 'key=998877');

        self::assertSame($row2, $result);
    }

    #[Test]
    public function matchRedirectReturnsRedirectSpecificToDomainOnFlatMatchIfSpecificAndNonSpecificExist(): void
    {
        $row1 = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $row2 = [
            'target' => 'https://example.net',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];

        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'flat' => [
                        'foo/' => [
                            1 => $row1,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [
                    'flat' => [
                        'foo/' => [
                            2 => $row2,
                        ],
                    ],
                ],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'foo');

        self::assertSame($row1, $result);
    }

    #[Test]
    public function matchRedirectReturnsRedirectOnRegexMatch(): void
    {
        $row = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'respect_query_parameters' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'disabled' => '0',
            'starttime' => '0',
            'endtime' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'regexp_flat' => [
                        '/f.*?/' => [
                            1 => $row,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'foo');

        self::assertSame($row, $result);
    }

    #[Test]
    public function matchRedirectReturnsOnlyActiveRedirects(): void
    {
        $row1 = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'starttime' => '0',
            'endtime' => '0',
            'disabled' => '1',
        ];
        $row2 = [
            'target' => 'https://example.net',
            'force_https' => '0',
            'keep_query_parameters' => '0',
            'target_statuscode' => '307',
            'starttime' => '0',
            'endtime' => '0',
            'disabled' => '0',
        ];
        $this->redirectCacheServiceMock->method('getRedirects')->willReturnMap([
            [
                'example.com',
                [
                    'flat' => [
                        'foo/' => [
                            1 => $row1,
                            2 => $row2,
                        ],
                    ],
                ],
            ],
            [
                '*',
                [],
            ],
        ]);

        $result = $this->redirectService->matchRedirect('example.com', 'foo');

        self::assertSame($row2, $result);
    }

    #[Test]
    public function getTargetUrlReturnsNullIfUrlCouldNotBeResolved(): void
    {
        $this->linkServiceMock->method('resolve')->with(self::anything())->willThrowException(new InvalidPathException('', 1516531195));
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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $fileMock = $this->getMockBuilder(File::class)->disableOriginalConstructor()->getMock();
        $fileMock->method('getPublicUrl')->willReturn('https://example.com/file.txt');
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
        ];
        $linkDetails = [
            'type' => LinkService::TYPE_FILE,
            'file' => $fileMock,
        ];
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $folderMock = $this->getMockBuilder(Folder::class)->disableOriginalConstructor()->getMock();
        $folderMock->method('getPublicUrl')->willReturn('https://example.com/folder/');
        $redirectTargetMatch = [
            'target' => 'https://example.com',
            'force_https' => '0',
            'keep_query_parameters' => '0',
        ];
        $folder = $folderMock;
        $linkDetails = [
            'type' => LinkService::TYPE_FOLDER,
            'folder' => $folder,
        ];
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
                $this->redirectCacheServiceMock,
                $this->linkServiceMock,
                $this->siteFinder,
                new NoopEventDispatcher(),
                new PageInformationFactory(
                    new Context(),
                    new NoopEventDispatcher(),
                    $this->createMock(Logger::class),
                    new RecordAccessVoter(new NoopEventDispatcher(), $this->createMock(TcaSchemaFactory::class)),
                    $this->createMock(ErrorController::class),
                    new SysTemplateRepository(new NoopEventDispatcher(), $this->createMock(ConnectionPool::class), new Context()),
                    $this->createMock(PageLayoutResolver::class),
                    $this->createMock(TcaSchemaFactory::class),
                    $this->createMock(PageTypeLinkResolver::class),
                    $this->createMock(PageDoktypeRegistry::class),
                ),
                new FrontendTypoScriptFactory(
                    $this->createMock(ContainerInterface::class),
                    new NoopEventDispatcher(),
                    new SysTemplateTreeBuilder(
                        $this->createMock(ConnectionPool::class),
                        $this->createMock(PackageManager::class),
                        new Context(),
                        new TreeFromLineStreamBuilder(new FileNameValidator()),
                        $this->createMock(SetRegistry::class),
                        new SiteTypoScriptHashCalculator(),
                    ),
                    new LossyTokenizer(),
                    new IncludeTreeTraverser(),
                    new ConditionVerdictAwareIncludeTreeTraverser(),
                    new SiteTypoScriptHashCalculator(),
                ),
                $this->createMock(PhpFrontend::class),
                $this->createMock(LoggerInterface::class),
                new TypoLinkCodecService(new NoopEventDispatcher()),
                $this->createPageTsConfigFactory(),
                self::createStub(ConnectionPool::class),
                self::createStub(TcaSchemaFactory::class),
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
        $this->linkServiceMock->method('resolve')->with($pageRecord)->willReturn($linkDetails);

        $queryParams = [];
        $queryParams['foo'] = 'bar';
        $uri = new Uri('/page?foo=bar');

        $frontendUserAuthentication = new FrontendUserAuthentication();
        $site = new Site('dummy', 13, []);
        $request = new ServerRequest($uri);
        $request = $request->withQueryParams($queryParams);
        $request = $request->withAttribute('site', $site);
        $request = $request->withAttribute('frontend.user', $frontendUserAuthentication);
        $redirectService->method('getUriFromCustomLinkDetails')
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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
        $this->linkServiceMock->method('resolve')->with($redirectTargetMatch['target'])->willReturn($linkDetails);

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
