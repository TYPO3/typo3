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

namespace TYPO3\CMS\Redirects\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Cache\Event\BeforeRecordRelatedCachesAreFlushedEvent;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\DataHandling\Model\CorrelationId;
use TYPO3\CMS\Core\Domain\Repository\PageDescendantsRepository;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Redirects\Controller\RecordHistoryRollbackController;
use TYPO3\CMS\Redirects\Event\AfterAutoCreateRedirectHasBeenPersistedEvent;
use TYPO3\CMS\Redirects\Event\ModifyAutoCreateRedirectRecordBeforePersistingEvent;
use TYPO3\CMS\Redirects\RedirectUpdate\SlugRedirectChangeItem;
use TYPO3\CMS\Redirects\RedirectUpdate\SlugRedirectChangeItemFactory;
use TYPO3\CMS\Redirects\Service\RedirectCacheService;
use TYPO3\CMS\Redirects\Service\SlugService;
use TYPO3\CMS\Redirects\Service\TemporaryPermissionMutationService;
use TYPO3\CMS\Redirects\Tests\Functional\Service\Fixtures\SlugPostModifierFixture;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * @todo Tests in this TestCase simulates what happens in the corresponding `DataHandlerSlugUpdateHook`, mainly which
 *       is executed in which order. This is somehow clumsy. Either cover proper DataHandler hook execution with
 *       additional tests avoiding the simulation and testing SlugService in indirect way - or refactor them here.
 */
final class SlugServiceTest extends FunctionalTestCase
{
    private array $languages = [
        [
            'title' => 'English',
            'enabled' => true,
            'languageId' => '0',
            'base' => '/en/',
            'locale' => 'en_US.UTF-8',
            'navigationTitle' => 'English',
            'flag' => 'us',
        ],
        [
            'title' => 'German',
            'enabled' => true,
            'languageId' => '1',
            'base' => 'https://de.example.com/',
            'locale' => 'de_DE.UTF-8',
            'navigationTitle' => 'German',
            'flag' => 'de',
        ],
        [
            'title' => 'Spanish',
            'enabled' => true,
            'languageId' => '2',
            'base' => '/es/',
            'locale' => 'es_ES.UTF-8',
            'navigationTitle' => 'Spanish',
            'flag' => 'es',
        ],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function buildBaseSite(): void
    {
        $configuration = [
            'rootPageId' => 1,
            'base' => '/',
        ];
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('testing', $configuration);
    }

    private function buildBaseSiteInSubfolder(): void
    {
        $configuration = [
            'rootPageId' => 1,
            'base' => '/sub-folder',
        ];
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('testing', $configuration);
    }

    private function buildBaseSiteWithLanguages(): void
    {
        $configuration = [
            'rootPageId' => 1,
            'base' => '/',
            'languages' => $this->languages,
        ];
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('testing', $configuration);
    }

    /**
     * @param array<string, mixed> $additionalConfiguration
     */
    private function buildBaseSiteWithLanguagesAndAdditionalConfiguration(array $additionalConfiguration): void
    {
        $configuration = array_merge_recursive(
            $additionalConfiguration,
            [
                'rootPageId' => 1,
                'base' => '/',
                'languages' => $this->languages,
            ]
        );
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('testing', $configuration);
    }

    private function buildBaseSiteWithLanguagesInSubFolder(): void
    {
        $languages = $this->languages;
        array_walk($languages, static function (&$languageData) {
            $languageData['base'] = (
                !str_contains($languageData['base'], 'http')
                ? $languageData['base']
                : $languageData['base'] . 'sub-folder/'
            );
        });
        $configuration = [
            'rootPageId' => 1,
            'base' => '/sub-folder',
            'languages' => $languages,
        ];
        $siteWriter = $this->get(SiteWriter::class);
        $siteWriter->write('testing', $configuration);
    }

    private function createSubject(): SlugService
    {
        $this->get(SiteMatcher::class)->refresh();
        $this->get(SiteFinder::class)->getAllSites(false);
        $subject = new SlugService(
            $this->get(Context::class),
            $this->get(LinkService::class),
            $this->get(RedirectCacheService::class),
            $this->get(SlugRedirectChangeItemFactory::class),
            $this->get(EventDispatcherInterface::class),
            $this->getConnectionPool(),
            $this->get(TcaSchemaFactory::class),
            $this->get(TemporaryPermissionMutationService::class),
            new NullLogger(),
            $this->get(PageDescendantsRepository::class),
        );
        return $subject;
    }

    private function assertSlugsAndRedirectsExists(array $slugs, array $redirects, bool $withRedirectUid = false): void
    {
        $pageRecords = $this->getAllRecords('pages');
        self::assertCount(count($slugs), $pageRecords);
        foreach ($pageRecords as $record) {
            self::assertContains($record['slug'], $slugs, 'unexpected slug: ' . $record['slug']);
        }

        $redirectRecords = $this->getAllRecords('sys_redirect');
        self::assertCount(count($redirects), $redirectRecords);
        foreach ($redirectRecords as $record) {
            $combination = [
                'source_host' => $record['source_host'],
                'source_path' => $record['source_path'],
                'target' => $record['target'],
            ];
            if ($withRedirectUid) {
                $combination = [
                    'uid' => $record['uid'],
                    'source_host' => $record['source_host'],
                    'source_path' => $record['source_path'],
                    'target' => $record['target'],
                ];
            }
            self::assertContains($combination, $redirects, 'wrong redirect found');
        }
    }

    private function setPageSlug(int $pageId, string $slug): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->update(
                'pages',
                [
                    'slug' => $slug,
                ],
                [
                    'uid' => $pageId,
                ]
            );
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works for a partial tree.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirects(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/test-new/dummy-1-2-5',
            '/test-new/dummy-1-2-6',
            '/test-new/dummy-1-2-7',
            '/dummy-1-3/dummy-1-3-8',
            '/dummy-1-3/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-5', 'target' => 't3://page?uid=5&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-6', 'target' => 't3://page?uid=6&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-7', 'target' => 't3://page?uid=7&_language=0'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * Changing a slug via DataHandler creates redirects and updates sub page slugs in separate
     * DataHandler runs. Their reference index rows must be written as well.
     */
    #[Test]
    public function changingSlugViaDataHandlerUpdatesReferenceIndexOfCreatedRedirectsAndSubPages(): void
    {
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['slug' => '/test-new']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame([], $this->get(ReferenceIndex::class)->updateIndex(true)['errors']);
    }

    #[Test]
    public function settingSlugOfPageWithEmptySlugViaDataHandlerDoesNotCreateRedirect(): void
    {
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SimplePages.csv');
        $this->setPageSlug(3, '');

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['pages' => [3 => ['slug' => '/features']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame([], $this->getAllRecords('sys_redirect'));
    }

    /**
     * Slug modifiers registered as "postModifiers" may build a slug from something else than the
     * plain parent slug, so they have to be applied when sub page slugs are rebuilt as well.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeAppliesPostModifiersToSubPageSlugs(): void
    {
        $newPageSlug = '/test-new';
        $GLOBALS['TCA']['pages']['columns']['slug']['config']['generatorOptions']['postModifiers'][]
            = SlugPostModifierFixture::class . '->modify';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/test-new/dummy-1-2-5-modified',
            '/test-new/dummy-1-2-6-modified',
            '/test-new/dummy-1-2-7-modified',
            '/dummy-1-3/dummy-1-3-8',
            '/dummy-1-3/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-5', 'target' => 't3://page?uid=5&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-6', 'target' => 't3://page?uid=6&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-7', 'target' => 't3://page?uid=7&_language=0'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a complete tree works as expected
     * and all slugs of sub pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works for a complete tree inclusive the root page.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsForRootChange(): void
    {
        $newPageSlug = '/new-home';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test2.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(1);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(1, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(1, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/new-home',
            '/new-home/dummy-1-2',
            '/new-home/dummy-1-3',
            '/new-home/dummy-1-4',
            '/new-home/dummy-1-2/dummy-1-2-5',
            '/new-home/dummy-1-2/dummy-1-2-6',
            '/new-home/dummy-1-2/dummy-1-2-7',
            '/new-home/dummy-1-3/dummy-1-3-8',
            '/new-home/dummy-1-3/dummy-1-3-9',
            '/new-home/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/', 'target' => 't3://page?uid=1&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-3', 'target' => 't3://page?uid=3&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-4', 'target' => 't3://page?uid=4&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-5', 'target' => 't3://page?uid=5&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-6', 'target' => 't3://page?uid=6&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-7', 'target' => 't3://page?uid=7&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-3/dummy-1-3-8', 'target' => 't3://page?uid=8&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-3/dummy-1-3-9', 'target' => 't3://page?uid=9&_language=0'],
            ['source_host' => '*', 'source_path' => '/dummy-1-4/dummy-1-4-10', 'target' => 't3://page?uid=10&_language=0'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works for a setup with a base in a sub-folder.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsWithSubFolderBase(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteInSubfolder();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/test-new/dummy-1-2-5',
            '/test-new/dummy-1-2-6',
            '/test-new/dummy-1-2-7',
            '/dummy-1-3/dummy-1-3-8',
            '/dummy-1-3/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exists, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/sub-folder/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ['source_host' => '*', 'source_path' => '/sub-folder/dummy-1-2/dummy-1-2-5', 'target' => 't3://page?uid=5&_language=0'],
            ['source_host' => '*', 'source_path' => '/sub-folder/dummy-1-2/dummy-1-2-6', 'target' => 't3://page?uid=6&_language=0'],
            ['source_host' => '*', 'source_path' => '/sub-folder/dummy-1-2/dummy-1-2-7', 'target' => 't3://page?uid=7&_language=0'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub-pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works for a setup with languages.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsWithLanguages(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test3.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(31);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(31, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(31, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/dummy-1-2',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/dummy-1-2/dummy-1-2-5',
            '/dummy-1-2/dummy-1-2-6',
            '/dummy-1-2/dummy-1-2-7',
            '/dummy-1-3/dummy-1-3-8',
            '/test-new/dummy-1-3-8',
            '/dummy-1-3/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => 'de.example.com', 'source_path' => '/dummy-1-3', 'target' => 't3://page?uid=3&_language=1'],
            ['source_host' => 'de.example.com', 'source_path' => '/dummy-1-3/dummy-1-3-8', 'target' => 't3://page?uid=8&_language=1'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub-pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works with languages and a base in a sub-folder.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsWithLanguagesInSubFolder(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguagesInSubFolder();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test3.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(31);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(31, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(31, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/dummy-1-2',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/dummy-1-2/dummy-1-2-5',
            '/dummy-1-2/dummy-1-2-6',
            '/dummy-1-2/dummy-1-2-7',
            '/dummy-1-3/dummy-1-3-8',
            '/test-new/dummy-1-3-8',
            '/dummy-1-3/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => 'de.example.com', 'source_path' => '/sub-folder/dummy-1-3', 'target' => 't3://page?uid=3&_language=1'],
            ['source_host' => 'de.example.com', 'source_path' => '/sub-folder/dummy-1-3/dummy-1-3-8', 'target' => 't3://page?uid=8&_language=1'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub-pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works with languages and a base in a sub-folder.
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsWithDefaultLanguageInSubFolder(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguagesInSubFolder();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test3.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(3);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(3, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(3, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/dummy-1-2',
            '/test-new',
            '/dummy-1-3',
            '/dummy-1-4',
            '/dummy-1-2/dummy-1-2-5',
            '/dummy-1-2/dummy-1-2-6',
            '/dummy-1-2/dummy-1-2-7',
            '/dummy-1-3/dummy-1-3-8',
            '/test-new/dummy-1-3-8',
            '/test-new/dummy-1-3-9',
            '/dummy-1-4/dummy-1-4-10',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/sub-folder/en/dummy-1-3', 'target' => 't3://page?uid=3&_language=0'],
            ['source_host' => '*', 'source_path' => '/sub-folder/en/dummy-1-3/dummy-1-3-8', 'target' => 't3://page?uid=8&_language=0'],
            ['source_host' => '*', 'source_path' => '/sub-folder/en/dummy-1-3/dummy-1-3-9', 'target' => 't3://page?uid=9&_language=0'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * This test should prove, that a renaming of a subtree works as expected
     * and all slugs of sub-pages are renamed and redirects are created.
     *
     * We test here that rebuildSlugsForSlugChange works when changing a L>0 siteroot which has pid=0
     */
    #[Test]
    public function rebuildSlugsForSlugChangeRenamesSubSlugsAndCreatesRedirectsWithLanguagesForSiteroot(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test4.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(5);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(5, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(5, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/dummy-1-2',
            '/dummy-1-3',
            '/dummy-1-2/dummy-1-2-3',
            '/test-new',
            '/test-new/dummy-1-2',
            '/test-new/dummy-1-3',
            '/test-new/dummy-1-2/dummy-1-2-3',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => 'de.example.com', 'source_path' => '/', 'target' => 't3://page?uid=1&_language=1'],
            ['source_host' => 'de.example.com', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=1'],
            ['source_host' => 'de.example.com', 'source_path' => '/dummy-1-3', 'target' => 't3://page?uid=3&_language=1'],
            ['source_host' => 'de.example.com', 'source_path' => '/dummy-1-2/dummy-1-2-3', 'target' => 't3://page?uid=4&_language=1'],
        ];

        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    #[Test]
    public function modifyAutoCreateRedirectRecordBeforePersistingIsTriggered(): void
    {
        $newPageSlug = '/test-new';
        $eventOverrideSource = '/overridden-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_ModifyAutoCreateRedirectRecordBeforePersistingEvent.csv');

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'modify-auto-create-redirect-record-before-persisting',
            static function (ModifyAutoCreateRedirectRecordBeforePersistingEvent $event) use (
                &$modifyAutoCreateRedirectRecordBeforePersisting,
                $eventOverrideSource
            ) {
                $modifyAutoCreateRedirectRecordBeforePersisting = $event;
                $event->setRedirectRecord(
                    array_replace(
                        $event->getRedirectRecord(),
                        [
                            'source_path' => $eventOverrideSource,
                        ],
                    )
                );
            }
        );
        $listenerProvider = $container->get(ListenerProvider::class);
        $listenerProvider->addListener(ModifyAutoCreateRedirectRecordBeforePersistingEvent::class, 'modify-auto-create-redirect-record-before-persisting');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        self::assertInstanceOf(ModifyAutoCreateRedirectRecordBeforePersistingEvent::class, $modifyAutoCreateRedirectRecordBeforePersisting);
        self::assertSame($eventOverrideSource, $modifyAutoCreateRedirectRecordBeforePersisting->getRedirectRecord()['source_path']);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['source_host' => '*', 'source_path' => $eventOverrideSource, 'target' => 't3://page?uid=2&_language=0'],
            ],
        );
    }

    #[Test]
    public function afterAutoCreteRedirectHasBeenPersistedIsTriggered(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_AfterAutoCreateRedirectHasBeenPersistedEvent.csv');

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'after-auto-create-redirect-has-been-persisted',
            static function (AfterAutoCreateRedirectHasBeenPersistedEvent $event) use (
                &$afterAutoCreateRedirectHasBeenPersisted
            ) {
                $afterAutoCreateRedirectHasBeenPersisted = $event;
            }
        );
        $listenerProvider = $container->get(ListenerProvider::class);
        $listenerProvider->addListener(AfterAutoCreateRedirectHasBeenPersistedEvent::class, 'after-auto-create-redirect-has-been-persisted');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        self::assertInstanceOf(AfterAutoCreateRedirectHasBeenPersistedEvent::class, $afterAutoCreateRedirectHasBeenPersisted);
        self::assertSame(1, $afterAutoCreateRedirectHasBeenPersisted->getRedirectRecord()['uid'] ?? null);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['uid' => 1, 'source_host' => '*', 'source_path' => '/en/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ],
            true,
        );
    }

    /**
     * Regression test for https://forge.typo3.org/issues/103806
     */
    #[Test]
    public function defaultSlashPageTypeSuffixCreatesOnlyPageTypeZeroSourceRedirect(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguagesAndAdditionalConfiguration([
            'routeEnhancers' => [
                'PageTypeSuffix' => [
                    'type' => 'PageType',
                    'default' => '/',
                    'map' => [
                        '/' => 0,
                    ],
                ],
            ],
        ]);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_defaultSlashPageTypeSuffixCreatesOnlyPageTypeZeroSourceRedirect.csv');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['uid' => 1, 'source_host' => '*', 'source_path' => '/en/dummy-1-2/', 'target' => 't3://page?uid=2&_language=0'],
            ],
            true,
        );
    }

    /**
     * @see https://forge.typo3.org/issues/103436/
     * @see https://forge.typo3.org/issues/103798
     */
    #[Test]
    public function pageTypeZeroRedirectCreatesOnlyOneRedirectForHiddenPageSlugChange(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguagesAndAdditionalConfiguration([
            'settings' => ['redirects' => ['autoCreateRedirectsForHiddenPages' => true]],
        ]);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_hiddenPage.csv');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['uid' => 1, 'source_host' => '*', 'source_path' => '/en/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ],
            true,
        );
    }

    /**
     * @see https://forge.typo3.org/issues/103436/
     * @see https://forge.typo3.org/issues/103798
     */
    #[Test]
    public function pageTypeZeroRedirectCreatesOnlyOneRedirectForPageWithReachedEndtimePageSlugChange(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_endtime.csv');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['uid' => 1, 'source_host' => '*', 'source_path' => '/en/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ],
            true,
        );
    }

    /**
     * @see https://forge.typo3.org/issues/103436/
     * @see https://forge.typo3.org/issues/103798
     */
    #[Test]
    public function pageTypeZeroRedirectCreatesOnlyOneRedirectForPageNotReachedStarttimePageSlugChange(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguagesAndAdditionalConfiguration([
            'settings' => ['redirects' => ['autoCreateRedirectsForHiddenPages' => true]],
        ]);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_starttime.csv');

        $subject = $this->createSubject();
        /** @var SlugRedirectChangeItem $changeItem */
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                $newPageSlug,
            ],
            [
                ['uid' => 1, 'source_host' => '*', 'source_path' => '/en/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ],
            true,
        );
    }

    #[Test]
    public function hiddenPageSlugChangeCreatesNoRedirect(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_hiddenPage.csv');

        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(['/', $newPageSlug], []);
    }

    #[Test]
    public function notYetStartedPageSlugChangeCreatesNoRedirect(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSiteWithLanguages();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_starttime.csv');

        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(['/', $newPageSlug], []);
    }

    #[Test]
    public function startedPageSlugChangeCreatesRedirect(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_starttimeInThePast.csv');

        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            ['/', $newPageSlug],
            [
                ['source_host' => '*', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ]
        );
    }

    #[Test]
    public function hiddenPageSlugChangeUpdatesSubPagesAndCreatesRedirectsOnlyForVisibleSubPages(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_hiddenPageWithSubPages.csv');

        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        $this->assertSlugsAndRedirectsExists(
            [
                '/',
                '/test-new',
                '/test-new/visible-1-2-3',
                '/test-new/hidden-1-2-4',
            ],
            [
                ['source_host' => '*', 'source_path' => '/hidden-1-2/visible-1-2-3', 'target' => 't3://page?uid=3&_language=0'],
            ]
        );
    }

    #[Test]
    public function changingSlugOfHiddenPageViaDataHandlerCreatesNoRedirect(): void
    {
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_hiddenPage.csv');
        $this->get(SiteMatcher::class)->refresh();
        $this->get(SiteFinder::class)->getAllSites(false);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['slug' => '/test-new']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $this->assertSlugsAndRedirectsExists(['/', '/test-new'], []);
    }

    #[Test]
    public function changingSlugOfHiddenPageViaDataHandlerCreatesRedirectIfEnabledInSiteSettings(): void
    {
        $this->get(SiteWriter::class)->write('testing', [
            'rootPageId' => 1,
            'base' => '/',
            'settings' => ['redirects' => ['autoCreateRedirectsForHiddenPages' => true]],
        ]);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_hiddenPage.csv');
        $this->get(SiteMatcher::class)->refresh();
        $this->get(SiteFinder::class)->getAllSites(false);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['slug' => '/test-new']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $this->assertSlugsAndRedirectsExists(
            ['/', '/test-new'],
            [
                ['source_host' => '*', 'source_path' => '/dummy-1-2', 'target' => 't3://page?uid=2&_language=0'],
            ]
        );
    }

    #[Test]
    public function sysFolderWithSubPagesDoesNotCreateAutoRedirectForSysFolderButUpdatesSubpagesIfReasonable(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SysFolderSubPages_Test1.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/test-new',
            '/dummy-1-3',
            '/test-new/dummy-1-2-3',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-3', 'target' => 't3://page?uid=4&_language=0'],
        ];
        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    #[Test]
    public function spacerWithSubPagesDoesNotCreateAutoRedirectForSpacerButUpdatesSubpagesIfReasonable(): void
    {
        $newPageSlug = '/test-new';
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SpacerSubPages_Test1.csv');
        $subject = $this->createSubject();
        $changeItem = $this->get(SlugRedirectChangeItemFactory::class)->create(2);
        $changeItem = $changeItem->withChanged(array_merge($changeItem->getOriginal(), ['slug' => $newPageSlug]));
        $subject->rebuildSlugsForSlugChange(2, $changeItem, $this->createCorrelationId());
        $this->setPageSlug(2, $newPageSlug);

        // These are the slugs after rebuildSlugsForSlugChange() has run
        $slugs = [
            '/',
            '/test-new',
            '/dummy-1-3',
            '/test-new/dummy-1-2-3',
        ];

        // This redirects should exist, after rebuildSlugsForSlugChange() has run
        $redirects = [
            ['source_host' => '*', 'source_path' => '/dummy-1-2/dummy-1-2-3', 'target' => 't3://page?uid=4&_language=0'],
        ];
        $this->assertSlugsAndRedirectsExists($slugs, $redirects);
    }

    /**
     * @see https://forge.typo3.org/issues/108375
     */
    #[Test]
    public function changingSlugsOfMultiplePagesInOneDataHandlerCallDispatchesNotificationForEachPage(): void
    {
        $this->initializeNonCliEnvironment();
        $this->buildBaseSite();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $this->get(SiteMatcher::class)->refresh();
        $this->get(SiteFinder::class)->getAllSites(false);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [
                'pages' => [
                    2 => ['slug' => '/dummy-1-2-new'],
                    3 => ['slug' => '/dummy-1-3-new'],
                ],
            ],
            []
        );
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $notifications = $this->getSlugChangedNotifications();
        self::assertCount(2, $notifications, 'Expected one slug change event per changed page');
        $redirectCreationCorrelationIds = array_map(
            static fn(array $notification): string => $notification['correlations']['correlationIdRedirectCreation'],
            $notifications
        );
        self::assertSame($redirectCreationCorrelationIds, array_unique($redirectCreationCorrelationIds));
        self::assertSame(
            [
                ['uid' => 2, 'title' => 'Dummy 1-2', 'oldSlug' => '/dummy-1-2', 'newSlug' => '/dummy-1-2-new'],
                ['uid' => 3, 'title' => 'Dummy 1-3', 'oldSlug' => '/dummy-1-3', 'newSlug' => '/dummy-1-3-new'],
            ],
            array_column($notifications, 'page')
        );
        self::assertSame([3, 2], array_column($notifications, 'updatedSubPages'));
        $createdRedirects = array_column($notifications, 'createdRedirects');
        self::assertGreaterThan(0, min($createdRedirects));
        self::assertSame(
            $this->get(ConnectionPool::class)->getConnectionForTable('sys_redirect')->count('*', 'sys_redirect', []),
            array_sum($createdRedirects)
        );
    }

    /**
     * @see https://forge.typo3.org/issues/108375
     */
    #[Test]
    public function changingSlugWithoutSubPagesAndRedirectsDispatchesNoNotification(): void
    {
        $this->initializeNonCliEnvironment();
        $this->get(SiteWriter::class)->write('testing', [
            'rootPageId' => 1,
            'base' => '/',
            'settings' => ['redirects' => ['autoCreateRedirects' => false]],
        ]);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_pages_test1.csv');
        $this->get(SiteMatcher::class)->refresh();
        $this->get(SiteFinder::class)->getAllSites(false);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [10 => ['slug' => '/dummy-1-4/dummy-1-4-10-new']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        self::assertSame([], $this->getSlugChangedNotifications());
    }

    /**
     * BackendUtility::setUpdateSignal() is a no-op in CLI context
     */
    private function initializeNonCliEnvironment(): void
    {
        Environment::initialize(
            Environment::getContext(),
            false,
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
    }

    private function getSlugChangedNotifications(): array
    {
        BackendUtility::getUpdateSignalDetails();
        $notifications = [];
        foreach ($this->get(PageRenderer::class)->getJavaScriptRenderer()->toArray() as $item) {
            $instruction = $item['payload'];
            if (!$instruction instanceof JavaScriptModuleInstruction
                || $instruction->getName() !== '@typo3/redirects/event-handler.js'
            ) {
                continue;
            }
            foreach ($instruction->getItems() as $instructionItem) {
                if (($instructionItem['args'][0] ?? null) === 'typo3:redirects:slugChanged') {
                    $notifications[] = $instructionItem['args'][1];
                }
            }
        }
        return $notifications;
    }

    #[Test]
    public function relativeTargetCanBeSetUsingDataHandler(): void
    {
        $newRedirect = StringUtility::getUniqueId('NEW');
        $dataMap = [
            'sys_redirect' => [
                $newRedirect => [
                    'pid' => 1,
                    'deleted' => 0,
                    'disabled' => 0,
                    'source_host' => '*',
                    'source_path' => '/test-redirect-1/',
                    'target' => '/relative-target/',
                ],
            ],
        ];
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RelativeTargetDataHandler.csv');
        $this->buildBaseSite();

        // For testing scenario we need to allow redirect records be added to normal pages.
        $GLOBALS['TCA']['pages']['types']['1']['allowedRecordTypes'] = ['sys_redirect'];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/AssertionDataSets/RelativeTargetDataHandler.csv');
    }

    public static function editorWithoutAccessToSiteRootPageCreatesRedirectDataProvider(): array
    {
        return [
            'site root page in web mount without permission to edit content' => [3],
            'site root page outside of web mount' => [2],
        ];
    }

    #[Test]
    #[DataProvider('editorWithoutAccessToSiteRootPageCreatesRedirectDataProvider')]
    public function editorWithoutAccessToSiteRootPageCreatesRedirect(int $backendUserUid): void
    {
        $this->get(SiteWriter::class)->write('testing', ['rootPageId' => 1, 'base' => 'https://example.com/']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_editorWithoutSiteRootAccess.csv');
        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['pages' => [5 => ['slug' => '/dummy-1-2/renamed']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertFalse($backendUser->isAdmin());
        $redirects = $this->getConnectionPool()->getConnectionForTable('sys_redirect')
            ->select(['pid', 'createdby', 'source_host', 'source_path', 'target'], 'sys_redirect')
            ->fetchAllAssociative();
        self::assertSame([
            [
                'pid' => 1,
                'createdby' => $backendUserUid,
                'source_host' => 'example.com',
                'source_path' => '/dummy-1-2/dummy-1-2-5',
                'target' => 't3://page?uid=5&_language=0',
            ],
        ], $redirects);
    }

    #[Test]
    #[DataProvider('editorWithoutAccessToSiteRootPageCreatesRedirectDataProvider')]
    public function editorWithoutAccessToSiteRootPageFlushesCachesOfCreatedRedirectWithOwnPermissions(int $backendUserUid): void
    {
        $this->get(SiteWriter::class)->write('testing', ['rootPageId' => 1, 'base' => 'https://example.com/']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_editorWithoutSiteRootAccess.csv');
        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $flushingContexts = [];
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'before-record-related-caches-are-flushed',
            static function (BeforeRecordRelatedCachesAreFlushedEvent $event) use (&$flushingContexts): void {
                $flushingContexts[$event->table] = $event->context;
            }
        );
        $container->get(ListenerProvider::class)->addListener(BeforeRecordRelatedCachesAreFlushedEvent::class, 'before-record-related-caches-are-flushed');

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['pages' => [5 => ['slug' => '/dummy-1-2/renamed']]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertArrayHasKey('sys_redirect', $flushingContexts);
        self::assertFalse($flushingContexts['sys_redirect']->canFlushPagesGroup);
        self::assertFalse($flushingContexts['sys_redirect']->canFlushAllCaches);
    }

    #[Test]
    #[DataProvider('editorWithoutAccessToSiteRootPageCreatesRedirectDataProvider')]
    public function editorWithoutAccessToSiteRootPageRevertsCreatedRedirect(int $backendUserUid): void
    {
        $this->initializeNonCliEnvironment();
        $this->get(SiteWriter::class)->write('testing', ['rootPageId' => 1, 'base' => 'https://example.com/']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SlugServiceTest_editorWithoutSiteRootAccess.csv');
        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['pages' => [5 => ['slug' => '/dummy-1-2/renamed']]], []);
        $dataHandler->process_datamap();
        $notifications = $this->getSlugChangedNotifications();
        self::assertCount(1, $notifications);

        $response = $this->get(RecordHistoryRollbackController::class)->revertCorrelation(
            new ServerRequest()->withParsedBody([
                'correlation_ids' => [$notifications[0]['correlations']['correlationIdRedirectCreation']],
            ])
        );

        self::assertSame('ok', json_decode((string)$response->getBody(), true)['status']);
        self::assertFalse($backendUser->isAdmin());
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_redirect');
        $queryBuilder->getRestrictions()->removeAll();
        self::assertSame(
            [['deleted' => 1]],
            $queryBuilder->select('deleted')->from('sys_redirect')->executeQuery()->fetchAllAssociative()
        );
    }

    private function createCorrelationId(): CorrelationId
    {
        return CorrelationId::forScope($this->get(Random::class)->generateRandomBase64String(32));
    }
}
