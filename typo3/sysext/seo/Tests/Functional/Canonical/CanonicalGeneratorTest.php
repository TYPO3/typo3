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

namespace TYPO3\CMS\Seo\Tests\Functional\Canonical;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Event\AfterLinkIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\CMS\Seo\Canonical\CanonicalGenerator;
use TYPO3\CMS\Seo\Event\ModifyUrlForCanonicalTagEvent;
use TYPO3\CMS\Seo\Exception\CanonicalGenerationDisabledException;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\Internal\TypoScriptInstruction;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestCanonicalPlugin\CanonicalPluginController;

final class CanonicalGeneratorTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['seo'];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/seo/Tests/Functional/Fixtures/Extensions/test_canonical_plugin',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
        $this->writeSiteConfiguration(
            'website-example',
            $this->buildSiteConfiguration(100, 'http://example.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
        $this->writeSiteConfiguration(
            'dummy',
            $this->buildSiteConfiguration(200, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages-canonical.csv');
        $this->setUpFrontendRootPage(
            1,
            ['EXT:seo/Tests/Functional/Fixtures/Canonical.typoscript']
        );
    }

    public static function generateDataProvider(): array
    {
        return [
            'uid: 1 with canonical_link' => [
                'http://localhost/',
                '<link rel="canonical" href="http://localhost/">' . chr(10),
            ],
            'uid: 2 with canonical_link' => [
                'http://localhost/dummy-1-2',
                '<link rel="canonical" href="http://localhost/dummy-1-2">' . chr(10),
            ],
            'uid: 3 with canonical_link AND content_from_pid = 2' => [
                'http://localhost/dummy-1-3',
                '<link rel="canonical" href="http://localhost/dummy-1-3">' . chr(10),
            ],
            'uid: 4 without canonical_link AND content_from_pid = 2' => [
                'http://localhost/dummy-1-4',
                '<link rel="canonical" href="http://localhost/dummy-1-2">' . chr(10),
            ],
            'uid: 5 without canonical_link AND without content_from_pid set' => [
                'http://localhost/dummy-1-2-5',
                '<link rel="canonical" href="http://localhost/dummy-1-2-5">' . chr(10),
            ],
            'uid: 8 without canonical_link AND content_from_pid = 9 (but target page is hidden) results in no canonical' => [
                'http://localhost/dummy-1-2-8',
                '',
            ],
            'uid: 10 no index' => [
                'http://localhost/dummy-1-2-10',
                '',
            ],
            'uid: 11 with mount_pid_ol = 0' => [
                'http://localhost/dummy-1-2-11',
                '<link rel="canonical" href="http://localhost/dummy-1-2-11">' . chr(10),
            ],
            'uid: 12 with mount_pid_ol = 1' => [
                'http://localhost/dummy-1-2-12',
                '<link rel="canonical" href="http://example.com/">' . chr(10),
            ],
            'subpage of page with mount_pid_ol = 0' => [
                'http://localhost/dummy-1-2-11/subpage-of-new-root',
                '<link rel="canonical" href="http://example.com/subpage-of-new-root">' . chr(10),
            ],
            'subpage of page with mount_pid_ol = 1' => [
                'http://localhost/dummy-1-2-12/subpage-of-new-root',
                '<link rel="canonical" href="http://example.com/subpage-of-new-root">' . chr(10),
            ],
            'mountpoint to page without siteroot' => [
                'http://localhost/dummy-1-2-13',
                '',
            ],
            'subpage of mountpoint without siteroot' => [
                'http://localhost/dummy-1-2-13/imprint',
                '',
            ],
            'uid: 14 typoscript setting config.disableCanonical' => [
                'http://localhost/no-canonical',
                '',
            ],
        ];
    }

    #[DataProvider('generateDataProvider')]
    #[Test]
    public function generate(string $targetUri, string $expectedCanonicalUrl): void
    {
        $response = $this->executeFrontendSubRequest(
            new InternalRequest($targetUri)->withInstructions([$this->buildPageTypoScript()])
        );
        if ($expectedCanonicalUrl) {
            self::assertStringContainsString($expectedCanonicalUrl, (string)$response->getBody());
        } else {
            self::assertStringNotContainsString('<link rel="canonical"', (string)$response->getBody());
        }
    }

    #[Test]
    public function afterContentObjectRendererInitializedEventIsCalled(): void
    {
        $modifyUrlForCanonicalTagEvent = null;

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'modify-url-for-canonical-tag-listener',
            static function (ModifyUrlForCanonicalTagEvent $event) use (&$modifyUrlForCanonicalTagEvent) {
                $modifyUrlForCanonicalTagEvent = $event;
                $modifyUrlForCanonicalTagEvent->setUrl('https://canonical-url.com');
            }
        );

        $eventListener = $container->get(ListenerProvider::class);
        $eventListener->addListener(ModifyUrlForCanonicalTagEvent::class, 'modify-url-for-canonical-tag-listener');

        $request = new ServerRequest('https://example.com');
        $pageInformation = new PageInformation();
        $pageInformation->setId(123);
        $pageRecord = [
            'uid' => 123,
            'pid' => 0,
            'doktype' => 1,
            'no_index' => 1,
            'canonical_link' => '',
            'sys_language_uid' => 0,
            'l10n_parent' => 0,
            'l10n_source' => 0,
            't3ver_wsid' => 0,
            't3ver_oid' => 0,
            't3ver_state' => 0,
            't3ver_stage' => 0,
            'deleted' => 0,
            'hidden' => 0,
            'starttime' => 0,
            'endtime' => 0,
            'fe_group' => '',
            'editlock' => 0,
            'crdate' => 0,
            'tstamp' => 0,
            'sorting' => 0,
            'rowDescription' => '',
        ];
        $pageInformation->setPageRecord($pageRecord);
        $request = $request->withAttribute('frontend.page.information', $pageInformation);
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray([]);
        $request = $request->withAttribute('frontend.typoscript', $typoScript);
        $this->get(CanonicalGenerator::class)->generate(['request' => $request]);

        self::assertInstanceOf(ModifyUrlForCanonicalTagEvent::class, $modifyUrlForCanonicalTagEvent);
        self::assertSame('https://canonical-url.com', $modifyUrlForCanonicalTagEvent->getUrl());
        self::assertSame('https://example.com', (string)$modifyUrlForCanonicalTagEvent->getRequest()->getUri());
        self::assertSame(123, $modifyUrlForCanonicalTagEvent->getPage()->getPageId());
        self::assertInstanceOf(CanonicalGenerationDisabledException::class, $modifyUrlForCanonicalTagEvent->getCanonicalGenerationDisabledException());
        self::assertSame(1706104147, $modifyUrlForCanonicalTagEvent->getCanonicalGenerationDisabledException()->getCode());
    }

    #[Test]
    public function linkEventReceivesCurrentPageRecord(): void
    {
        $contentObjectRenderer = null;
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'after-link-is-generated-listener',
            static function (AfterLinkIsGeneratedEvent $event) use (&$contentObjectRenderer) {
                $contentObjectRenderer = $event->getContentObjectRenderer();
            }
        );
        $container->get(ListenerProvider::class)->addListener(AfterLinkIsGeneratedEvent::class, 'after-link-is-generated-listener');

        $pageInformation = new PageInformation();
        $pageInformation->setId(2);
        $pageInformation->setPageRecord([...BackendUtility::getRecord('pages', 2), 'canonical_link' => 'https://example.com/canonical']);
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray([]);
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('frontend.page.information', $pageInformation)
            ->withAttribute('frontend.typoscript', $typoScript);
        $this->get(CanonicalGenerator::class)->generate(['request' => $request]);

        self::assertInstanceOf(ContentObjectRenderer::class, $contentObjectRenderer);
        self::assertSame('pages:2', $contentObjectRenderer->currentRecord);
        self::assertSame(2, $contentObjectRenderer->data['uid']);
    }

    #[Test]
    public function uncachedPluginOverridesCanonicalUrlOnCacheMissAndCacheHit(): void
    {
        $request = new InternalRequest('http://localhost/dummy-1-2-5')->withInstructions([
            $this->buildPageTypoScript([
                '20' => 'USER_INT',
                '20.' => [
                    'userFunc' => CanonicalPluginController::class . '->setCanonical',
                    'canonical' => 'https://example.com/from-uncached-plugin',
                ],
            ]),
        ]);
        foreach (['cache miss', 'cache hit'] as $run) {
            $body = (string)$this->executeFrontendSubRequest($request)->getBody();
            self::assertStringContainsString('canonical plugin', $body, $run);
            self::assertSame(1, substr_count($body, 'rel="canonical"'), $run);
            self::assertStringContainsString('<link rel="canonical" href="https://example.com/from-uncached-plugin">', $body, $run);
        }
    }

    #[Test]
    public function uncachedPluginRemovesCanonicalUrlOnCacheMissAndCacheHit(): void
    {
        $request = new InternalRequest('http://localhost/dummy-1-2-5')->withInstructions([
            $this->buildPageTypoScript([
                '20' => 'USER_INT',
                '20.' => [
                    'userFunc' => CanonicalPluginController::class . '->setCanonical',
                    'canonical' => '',
                ],
            ]),
        ]);
        foreach (['cache miss', 'cache hit'] as $run) {
            $body = (string)$this->executeFrontendSubRequest($request)->getBody();
            self::assertStringContainsString('canonical plugin', $body, $run);
            self::assertStringNotContainsString('rel="canonical"', $body, $run);
        }
    }

    private function buildPageTypoScript(array $pageObjects = []): TypoScriptInstruction
    {
        return new TypoScriptInstruction()
            ->withTypoScript([
                'page' => 'PAGE',
                'page.' => array_replace(['typeNum' => 0], $pageObjects),
            ]);
    }
}
