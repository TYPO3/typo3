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

namespace TYPO3\CMS\Backend\Tests\Functional\RecordList;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\RecordList\DatabaseRecordList;
use TYPO3\CMS\Backend\RecordList\Event\AfterRecordListRowPreparedEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Service\PageLanguageInformationService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DatabaseRecordListTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'FR' => ['id' => 1, 'title' => 'French', 'locale' => 'fr_FR.UTF8'],
        'FR-CA' => ['id' => 2, 'title' => 'French (CA)', 'locale' => 'fr_CA.UTF8'],
        'ES' => ['id' => 3, 'title' => 'Spanish', 'locale' => 'es_ES.UTF8'],
    ];
    protected array $coreExtensionsToLoad = ['workspaces'];
    private BackendUserAuthentication $backendUser;
    private DatabaseRecordList $recordList;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withDatabaseSnapshot(
            function () {
                $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
                $this->backendUser = $this->setUpBackendUser(1);
                $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
                $scenarioFile = __DIR__ . '/../Fixtures/CommonScenario.yaml';
                $factory = DataHandlerFactory::fromYamlFile($scenarioFile);
                $writer = DataHandlerWriter::withBackendUser($this->backendUser);
                $writer->invokeFactory($factory);
                static::failIfArrayIsNotEmpty($writer->getErrors());
            },
            function () {
                $this->backendUser = $this->setUpBackendUser(1);
                $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
            }
        );

        // Create site configuration for default tests
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1100, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr'),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca'),
                $this->buildLanguageConfiguration('ES', '/es'),
            ]
        );

        // Create request with site and PageContext for page 1100 with default language
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $this->recordList = $this->get(DatabaseRecordList::class);
        $this->recordList->setRequest($request);
        $this->recordList->start(1100, 'tt_content', 0);
    }

    /**
     * @throws \Exception
     */
    #[DataProvider('itemCountPerLanguageDataProvider')]
    #[Test]
    public function listReturnsCorrectAmountOfItemsPerLanguage(int $pageId, array $languages, int $expectedItemCount): void
    {
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration($pageId, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr'),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca'),
                $this->buildLanguageConfiguration('ES', '/es'),
            ]
        );

        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        // Create PageContext with specified languages
        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, $pageId, $languages, $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start($pageId, 'tt_content', 0);

        $listHtml = $recordList->generateList();

        if ($expectedItemCount === 0) {
            // When no content is expected, the HTML should be empty or contain no records
            self::assertStringNotContainsString('data-table="tt_content"', $listHtml);
            return;
        }

        // Remove SVGs from source to prevent namespace issues during XML parsing
        $listHtml = preg_replace('/(<svg.*<\/svg>)/Uui', '', $listHtml);

        // Disable libxml errors due to usage of web components
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML($listHtml);
        $xpath = new \DOMXPath($dom);
        $items = $xpath->query('//tr[@data-table="tt_content"]');

        self::assertSame(count($items), $expectedItemCount);
    }

    public static function itemCountPerLanguageDataProvider(): array
    {
        return [
            'page 1100 with all languages shows all 4 content elements' => [
                'pageId' => 1100,
                'languages' => [0, 1, 2, 3], // All available languages
                'expectedItemCount' => 4,
            ],
            'page 1100 with default language only shows 2 default content elements' => [
                'pageId' => 1100,
                'languages' => [0],
                'expectedItemCount' => 2,
            ],
            'page 1100 with French (1) shows 3 elements (2 default + 1 French)' => [
                'pageId' => 1100,
                'languages' => [0, 1],
                'expectedItemCount' => 3,
            ],
            'page 1100 with French-CA (2) shows 3 elements (2 default + 1 FR-CA)' => [
                'pageId' => 1100,
                'languages' => [0, 2],
                'expectedItemCount' => 3,
            ],
            'page 1200 with default language (no translations) shows no content' => [
                'pageId' => 1200,
                'languages' => [0],
                'expectedItemCount' => 0,
            ],
            'page 1200 with default and French shows no content' => [
                'pageId' => 1200,
                'languages' => [0, 1],
                'expectedItemCount' => 0,
            ],
        ];
    }

    #[Test]
    public function moduleDataLanguageSettingIsRespected(): void
    {
        // Create PageContext with default and French languages [0, 1]
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, 'tt_content', 0);

        // Generate list for page 1100 which has French translation
        $listHtml = $recordList->generateList();

        // Verify French content is shown
        self::assertStringContainsString('FR: Content Element #1', $listHtml);
        // Default elements should also be shown
        self::assertStringContainsString('EN: Content Element #1', $listHtml);
        self::assertStringContainsString('EN: Content Element #2', $listHtml);
    }

    #[Test]
    public function allLanguagesModeShowsAllElements(): void
    {
        // Create PageContext with all available languages [0, 1, 2, 3]
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1, 2, 3], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, 'tt_content', 0);

        $listHtml = $recordList->generateList();

        // All content elements should be visible
        self::assertStringContainsString('EN: Content Element #1', $listHtml);
        self::assertStringContainsString('EN: Content Element #2', $listHtml);
        self::assertStringContainsString('FR: Content Element #1', $listHtml);
        self::assertStringContainsString('FR-CA: Content Element #1', $listHtml);
    }

    #[Test]
    public function languageFilterDoesNotShowWrongLanguageTranslations(): void
    {
        // Create PageContext with default and French languages only [0, 1]
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, 'tt_content', 0);

        $listHtml = $recordList->generateList();

        // French content should be shown
        self::assertStringContainsString('FR: Content Element #1', $listHtml);
        // French-CA content should NOT be shown when only French is selected
        self::assertStringNotContainsString('FR-CA: Content Element #1', $listHtml);
    }

    #[Test]
    public function searchResultShowsTranslationsOfMatchingRecords(): void
    {
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1, 2, 3], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, 'tt_content', 0, 'Content Element #1');

        $listHtml = $recordList->generateList();

        self::assertStringContainsString('EN: Content Element #1', $listHtml);
        self::assertStringContainsString('FR: Content Element #1', $listHtml);
        self::assertStringContainsString('FR-CA: Content Element #1', $listHtml);
    }

    #[Test]
    public function searchResultNestsTranslationsBelowTheirParentRecord(): void
    {
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1, 2, 3], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, 'tt_content', 0, 'Content Element');

        $listHtml = $recordList->generateList();
        $listHtml = preg_replace('/(<svg.*<\/svg>)/Uui', '', $listHtml);

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML($listHtml);
        $xpath = new \DOMXPath($dom);
        $rows = $xpath->query('//tr[@data-table="tt_content"]');
        $titles = [];
        foreach ($rows as $row) {
            $titleCell = $xpath->query('.//td[contains(@class, "col-title")]', $row)->item(0);
            self::assertNotNull($titleCell);
            $titles[] = trim(preg_replace('/\s+/', ' ', $titleCell->textContent));
        }

        self::assertSame(
            [
                'EN: Content Element #1',
                'FR: Content Element #1',
                'FR-CA: Content Element #1',
                'EN: Content Element #2',
            ],
            $titles
        );
    }

    #[Test]
    public function searchResultFindsRecordsMatchingOnlyInATranslation(): void
    {
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1, 2, 3], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        // "FR-CA:" only occurs in the French (CA) translation, never in the default language record
        $recordList->start(1100, 'tt_content', 0, 'FR-CA:');

        $listHtml = $recordList->generateList();

        self::assertStringContainsString('FR-CA: Content Element #1', $listHtml);
        // The default language parent is shown as context for the matching translation
        self::assertStringContainsString('EN: Content Element #1', $listHtml);
        // Records that neither match themselves nor via a translation are not listed
        self::assertStringNotContainsString('EN: Content Element #2', $listHtml);
    }

    #[Test]
    public function localizationPanelDoesNotOfferLanguageWithoutPageTranslation(): void
    {
        // Create PageContext with only default language [0] for page 1200
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1200, [0], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);

        // Page 1200 has NO translations
        $recordList->start(1200, 'tt_content', 0);

        $listHtml = $recordList->generateList();

        // The localization panel should NOT be present at all
        // because only default language is selected and page has no translations
        self::assertStringNotContainsString('t3js-action-localize', $listHtml);
    }

    #[Test]
    public function recordsInLanguagesWithoutPageTranslationAreListedAndMarked(): void
    {
        $xpath = $this->renderListOfPageWithOrphanedLanguages('tt_content');

        self::assertSame([9002, 9003, 9004], $this->getMarkedRowUids($xpath, 'tt_content'));
        self::assertCount(1, $xpath->query('//tr[@data-table="tt_content"][@data-uid="9001"]'));
        $languageColumn = $xpath->query('//tr[@data-uid="9002"]')->item(0)->textContent;
        self::assertStringContainsString('French', $languageColumn);
        self::assertStringContainsString('Unknown language [ID: 9]', $xpath->query('//tr[@data-uid="9003"]')->item(0)->textContent);
    }

    #[Test]
    public function translationsOfSubpagesInOrphanedLanguagesAreNotListedOrMarked(): void
    {
        $xpath = $this->renderListOfPageWithOrphanedLanguages('pages');

        self::assertCount(1, $xpath->query('//tr[@data-table="pages"][@data-uid="1210"]'));
        self::assertCount(0, $xpath->query('//tr[@data-table="pages"][@data-uid="1211"]'));
        self::assertSame([], $this->getMarkedRowUids($xpath, 'pages'));
    }

    #[Test]
    public function recordsOfSubpagesInOrphanedLanguagesAreNotListedOrMarkedInSearch(): void
    {
        $xpath = $this->renderListOfPageWithOrphanedLanguages('tt_content', false, 'Content', 1);

        self::assertCount(0, $xpath->query('//tr[@data-table="tt_content"][@data-uid="9005"]'));
        self::assertSame([9002, 9003, 9004], $this->getMarkedRowUids($xpath, 'tt_content'));
    }

    public static function searchLevelsIncludeThePagesBelowThePageDataProvider(): iterable
    {
        yield 'admin, live' => [1, 8300, 0, [8911, 8912]];
        yield 'admin, workspace with a page only existing in it' => [1, 8300, 1, [8911, 8912, 8913]];
        yield 'admin, page not shown to everybody' => [1, 8303, 0, [8914, 8915, 8916]];
        yield 'editor, page tree root searches the web mounts without pages not shown' => [10, 0, 0, [8914]];
        yield 'editor, page without pages not shown' => [10, 8303, 0, [8914]];
    }

    #[DataProvider('searchLevelsIncludeThePagesBelowThePageDataProvider')]
    #[Test]
    public function searchLevelsIncludeThePagesBelowThePage(int $backendUserId, int $pageId, int $workspaceId, array $expectedUids): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/search_levels_workspace.csv');
        $backendUser = $this->setUpBackendUser($backendUserId);
        $backendUser->workspace = $workspaceId;
        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest(new ServerRequest('http://localhost/'));
        $recordList->start($pageId, 'tt_content', 0, '', 99);
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->select('uid')->from('tt_content')->orderBy('uid');
        new \ReflectionMethod($recordList, 'addPageIdConstraint')->invoke($recordList, 'tt_content', $queryBuilder, 99);

        self::assertSame($expectedUids, array_map(intval(...), $queryBuilder->executeQuery()->fetchFirstColumn()));
    }

    #[Test]
    public function pageTranslationInOrphanedLanguageIsListedAndMarked(): void
    {
        $xpath = $this->renderListOfPageWithOrphanedLanguages('pages', true);

        self::assertSame([1202], $this->getMarkedRowUids($xpath, 'pages'));
    }

    public static function pageTranslationIsListedDirectlyBelowItsDefaultLanguagePageDataProvider(): \Generator
    {
        yield 'current page only' => [
            0,
            [9012, 9011, 9022, 9021],
        ];
        yield 'with search levels across pids sharing sorting values' => [
            2,
            [9012, 9011, 9032, 9031, 9022, 9021, 9042, 9041],
        ];
    }

    #[Test]
    #[DataProvider('pageTranslationIsListedDirectlyBelowItsDefaultLanguagePageDataProvider')]
    public function pageTranslationIsListedDirectlyBelowItsDefaultLanguagePage(int $searchLevels, array $expectedUids): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_translations_same_sorting.csv');
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 9000, [0, 1], $this->backendUser);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request->withAttribute('pageContext', $pageContext));
        $recordList->start(9000, 'pages', 0, '', $searchLevels);

        $listHtml = preg_replace('/(<svg.*<\/svg>)/Uui', '', $recordList->generateList());
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML($listHtml);
        $xpath = new \DOMXPath($dom);
        $uids = [];
        foreach ($xpath->query('//tr[@data-table="pages"]/@data-uid') as $uidAttribute) {
            $uids[] = (int)$uidAttribute->nodeValue;
        }

        self::assertSame($expectedUids, $uids);
    }

    private function renderListOfPageWithOrphanedLanguages(string $table, bool $showOnlyTranslatedRecords = false, string $searchString = '', int $searchLevels = 0): \DOMXPath
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content_orphaned_languages.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1000, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr'),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca'),
                $this->buildLanguageConfiguration('ES', '/es'),
            ]
        );
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test');
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $site);
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 1200, [0], $this->backendUser);
        $orphanedLanguageIds = $this->get(PageLanguageInformationService::class)
            ->getOrphanedLanguageIds($pageContext->languageInformation, $this->backendUser);
        self::assertSame([1, 9], $orphanedLanguageIds);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request->withAttribute('pageContext', $pageContext));
        $recordList->setLanguagesAllowedForUser($site->getAvailableLanguages($this->backendUser, false, 1200));
        $recordList->setOrphanedLanguageIds($orphanedLanguageIds);
        $recordList->showOnlyTranslatedRecords($showOnlyTranslatedRecords);
        $recordList->start(1200, $table, 0, $searchString, $searchLevels);

        $listHtml = preg_replace('/(<svg.*<\/svg>)/Uui', '', $showOnlyTranslatedRecords ? $recordList->getTable($table) : $recordList->generateList());
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML($listHtml ?: '<html></html>');
        return new \DOMXPath($dom);
    }

    /**
     * @return int[]
     */
    private function getMarkedRowUids(\DOMXPath $xpath, string $table): array
    {
        $uids = [];
        foreach ($xpath->query('//tr[@data-table="' . $table . '"][contains(concat(" ", @class, " "), " outdated ")]/@data-uid') as $uidAttribute) {
            $uids[] = (int)$uidAttribute->nodeValue;
        }
        sort($uids);
        return $uids;
    }

    #[Test]
    public function pageTranslationsListUsesTheSameTableNameForTableAndRows(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test');
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $site);

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0, 1, 2], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        // Mimic how the record list module renders the "Page Translation" section
        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(1100, '', 0);
        $recordList->calcPerms = $pageContext->pagePermissions;
        $recordList->disableSingleTableView = true;
        $recordList->setLanguagesAllowedForUser($site->getAvailableLanguages($this->backendUser, false, 1100));
        $recordList->showOnlyTranslatedRecords(true);

        $listHtml = $recordList->getTable('pages');

        self::assertStringContainsString('FR: Welcome', $listHtml);
        self::assertStringContainsString('t3js-record-edit-multiple', $listHtml);
        // The table element must carry the real table name, since JavaScript resolves the records
        // to edit by matching it against the "data-table" attribute of the rendered rows.
        self::assertStringContainsString('<table data-table="pages"', $listHtml);
        self::assertStringNotContainsString('<table data-table="pages_translated"', $listHtml);
    }

    #[Test]
    public function recordsOfAllLanguagesAreShownOnRootLevel(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_root_level.csv');
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', new NullSite());

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 0, [0], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->start(0, 'sys_category', 0);

        $listHtml = $recordList->generateList();

        self::assertStringContainsString('Category default language', $listHtml);
        self::assertStringContainsString('Category free translation', $listHtml);
        self::assertStringContainsString('Category connected translation', $listHtml);
    }

    #[Test]
    public function recordLinksReturnToTheRowOfTheRecord(): void
    {
        $xpath = $this->renderListOfPageWithOrphanedLanguages('tt_content');
        $rows = $xpath->query('//tr[@data-table="tt_content"][@data-uid]');
        $uids = [];
        foreach ($rows as $row) {
            self::assertInstanceOf(\DOMElement::class, $row);
            $uids[] = (int)$row->getAttribute('data-uid');
        }
        self::assertGreaterThan(1, count($uids));

        foreach ($rows as $index => $row) {
            self::assertInstanceOf(\DOMElement::class, $row);
            $anchor = 'element-tt_content-' . $uids[$index];
            self::assertSame($anchor, $row->getAttribute('id'));

            $editLinks = 0;
            foreach ($xpath->query('.//a[contains(@href, "/record/edit")]', $row) as $link) {
                self::assertInstanceOf(\DOMElement::class, $link);
                parse_str((string)parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
                self::assertSame($anchor, parse_url($query['returnUrl'], PHP_URL_FRAGMENT));
                if (in_array('edit', $query['edit']['tt_content'], true)) {
                    $editLinks++;
                    self::assertContains((int)($query['adjacentRecord'] ?? 0), array_diff($uids, [$uids[$index]]));
                }
            }
            self::assertGreaterThan(0, $editLinks);
        }
    }

    #[Test]
    public function rowsContainReferenceAndTranslationCountForBulkDeletion(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $translatedUid = (int)$connection->select(['uid'], 'tt_content', ['header' => 'EN: Content Element #1'])->fetchOne();
        $referencedUid = (int)$connection->select(['uid'], 'tt_content', ['header' => 'EN: Content Element #2'])->fetchOne();
        $connection->insert('tt_content', ['pid' => 1100, 'header' => 'Unreferenced', 'CType' => 'text']);
        $unreferencedUid = (int)$connection->lastInsertId();
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(
            ['tt_content' => ['NEW1' => ['pid' => 1200, 'CType' => 'shortcut', 'records' => 'tt_content_' . $referencedUid]]],
            []
        );
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $document = new \DOMDocument();
        $this->recordList->calcPerms = new Permission(Permission::ALL);
        @$document->loadHTML($this->recordList->generateList());
        $xpath = new \DOMXPath($document);
        $getRow = static function (int $uid) use ($xpath): \DOMElement {
            $row = $xpath->query('//tr[@data-table="tt_content"][@data-uid="' . $uid . '"]')->item(0);
            self::assertInstanceOf(\DOMElement::class, $row);
            return $row;
        };

        self::assertSame('1', $getRow($referencedUid)->getAttribute('data-reference-count'));
        self::assertFalse($getRow($referencedUid)->hasAttribute('data-translation-count'));
        self::assertGreaterThan(0, (int)$getRow($translatedUid)->getAttribute('data-translation-count'));
        self::assertFalse($getRow($unreferencedUid)->hasAttribute('data-reference-count'));
        self::assertFalse($getRow($unreferencedUid)->hasAttribute('data-translation-count'));
    }

    #[Test]
    public function afterRecordListRowPreparedEventIsTriggered(): void
    {
        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', (new Route('/typo3/module/content/records', ['_identifier' => 'records'])))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));

        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createWithLanguages($request, 1100, [0], $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        /** @var Container $container */
        $container = $this->getContainer();
        $container->set(
            'after-record-list-row-prepared-event-listener',
            static function (AfterRecordListRowPreparedEvent $event) {
                $data = $event->getData();
                $data['__label'] = 'NEW LABEL';
                $data['header'] = 'NEW HEADER'; // This field is ignored since __label is set.
                $data['rowDescription'] = 'NEW rowDescription';
                $event->setData($data);
            }
        );

        $listenerProvider = $this->get(ListenerProvider::class);
        $listenerProvider->addListener(AfterRecordListRowPreparedEvent::class, 'after-record-list-row-prepared-event-listener');

        $container->set(EventDispatcherInterface::class, new EventDispatcher($listenerProvider));

        $table = 'tt_content';
        $record = new RawRecord(1, 1, [
            'CType' => 'my_plugin_pi1',
        ], new ComputedProperties(), $table . '.my_plugin_pi1');

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request);
        $recordList->fieldArray = $recordList->getColumnsToRender($table, true);

        $listRow = $recordList->renderListRow($table, $record, 0, [], false);

        self::assertStringContainsString('NEW LABEL', $listRow);
        self::assertStringContainsString('NEW rowDescription', $listRow);
    }

    #[Test]
    public function fieldsToSelectContainTypeSpecificLabelFields(): void
    {
        $GLOBALS['TCA']['tt_content']['types']['shortcut']['label_alt'] = 'records';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        self::assertContains('records', $this->recordList->getFieldsToSelect('tt_content', []));
    }

    #[Test]
    #[DataProvider('visibilityToggleDataProvider')]
    public function visibilityToggleIsRenderedOnlyIfUserMayEditTheDisabledField(bool $excluded, string $nonExcludeFields, bool $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_record_list_editor.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update(
            'be_groups',
            ['non_exclude_fields' => $nonExcludeFields],
            ['uid' => 9]
        );
        $GLOBALS['TCA']['tt_content']['columns']['hidden']['exclude'] = $excluded;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        // editor
        $backendUser = $this->setUpBackendUser(9);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest(
            new ServerRequest('http://localhost/')
                ->withAttribute('route', new Route('/typo3/module/content/records', ['_identifier' => 'records']))
        );
        $record = new RawRecord(1, 1, [
            'uid' => 1,
            'pid' => 1,
            'CType' => 'text',
            'hidden' => 0,
            'sys_language_uid' => 0,
            'editlock' => 0,
        ], new ComputedProperties(), 'tt_content.text');

        $control = $recordList->makeControl($record);

        self::assertSame($expected, str_contains($control, 'data-datahandler-action="visibility"'));
    }

    public static function localizationPanelDataProvider(): array
    {
        return [
            'admin may localize any record type' => [
                'backendUserId' => 1,
                'recordType' => 'header',
                'pagePermissions' => 1,
                'expected' => true,
            ],
            'editor may localize allowed record type' => [
                'backendUserId' => 20,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => true,
            ],
            'editor may not localize record type not allowed for user' => [
                'backendUserId' => 20,
                'recordType' => 'header',
                'pagePermissions' => 31,
                'expected' => false,
            ],
            'editor may not localize without content edit permission on page' => [
                'backendUserId' => 20,
                'recordType' => 'text',
                'pagePermissions' => 1,
                'expected' => false,
            ],
            'editor may not localize record on page with editlock' => [
                'backendUserId' => 20,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => false,
                'editlock' => 0,
                'allowedRecordTypes' => null,
                'pageEditlock' => 1,
            ],
            'admin may localize record on page with editlock' => [
                'backendUserId' => 1,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => true,
                'editlock' => 0,
                'allowedRecordTypes' => null,
                'pageEditlock' => 1,
            ],
            'editor may localize record with editlock' => [
                'backendUserId' => 20,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => true,
                'editlock' => 1,
            ],
            'editor may not localize record not allowed on page type' => [
                'backendUserId' => 20,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => false,
                'editlock' => 0,
                'allowedRecordTypes' => ['pages'],
            ],
            'admin may not localize record not allowed on page type' => [
                'backendUserId' => 1,
                'recordType' => 'text',
                'pagePermissions' => 31,
                'expected' => false,
                'editlock' => 0,
                'allowedRecordTypes' => ['pages'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('localizationPanelDataProvider')]
    public function localizationPanelOnlyOffersRecordsTheUserMayLocalize(int $backendUserId, string $recordType, int $pagePermissions, bool $expected, int $editlock = 0, ?array $allowedRecordTypes = null, int $pageEditlock = 0): void
    {
        if ($allowedRecordTypes !== null) {
            $GLOBALS['TCA']['pages']['types']['1']['allowedRecordTypes'] = $allowedRecordTypes;
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/localization_permissions.csv');
        $pagesConnection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pagesConnection->update('pages', ['perms_everybody' => 1], ['uid' => 1000]);
        $pagesConnection->update('pages', ['perms_everybody' => $pagePermissions, 'doktype' => 1, 'editlock' => $pageEditlock], ['uid' => 1100]);
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        $backendUser = $this->setUpBackendUser($backendUserId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $request = new ServerRequest('http://localhost/')
            ->withAttribute('route', new Route('/typo3/module/content/records', ['_identifier' => 'records']))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 1100, [0, 1], $backendUser);
        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request->withAttribute('pageContext', $pageContext));
        $recordList->start(1100, 'tt_content', 0);
        $record = new RawRecord(4711, 1100, [
            'uid' => 4711,
            'pid' => 1100,
            'CType' => $recordType,
            'colPos' => 0,
            'sys_language_uid' => 0,
            'editlock' => $editlock,
        ], new ComputedProperties(), 'tt_content.' . $recordType);

        $panel = $recordList->makeLocalizationPanel('tt_content', $record, []);

        self::assertSame($expected, str_contains($panel, '<typo3-backend-localization-button'));
    }

    public static function editlockOfPageInWorkspaceDataProvider(): array
    {
        return [
            'live page is locked, workspace version is not' => [
                'liveEditlock' => 1,
                'versionEditlock' => 0,
                'expected' => false,
            ],
            'workspace version is locked, live page is not' => [
                'liveEditlock' => 0,
                'versionEditlock' => 1,
                'expected' => true,
            ],
        ];
    }

    /**
     * DataHandler checks the "editlock" of the live page.
     */
    #[Test]
    #[DataProvider('editlockOfPageInWorkspaceDataProvider')]
    public function localizationPanelRespectsEditlockOfLivePageInWorkspace(int $liveEditlock, int $versionEditlock, bool $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/localization_permissions.csv');
        $pagesConnection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pagesConnection->update('pages', ['perms_everybody' => 1], ['uid' => 1000]);
        $pagesConnection->update('pages', ['perms_everybody' => 31, 'editlock' => $liveEditlock], ['uid' => 1100]);
        $pagesConnection->insert('pages', [
            'uid' => 9000,
            'pid' => 0,
            'title' => 'Workspace version',
            'perms_everybody' => 31,
            'editlock' => $versionEditlock,
            't3ver_oid' => 1100,
            't3ver_wsid' => 1,
        ]);

        $list = $this->renderContentListAsTranslator(1);

        self::assertStringContainsString('data-uid="4711"', $list);
        self::assertSame($expected, str_contains($list, 'record-uid="4711"'));
    }

    #[Test]
    public function localizationPanelRespectsAuthModeOfFieldsNotShownInTheList(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['frame_class']['config']['authMode'] = 'explicitAllow';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/localization_permissions.csv');
        $pagesConnection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pagesConnection->update('pages', ['perms_everybody' => 1], ['uid' => 1000]);
        $pagesConnection->update('pages', ['perms_everybody' => 31], ['uid' => 1100]);

        $list = $this->renderContentListAsTranslator(0);

        self::assertStringContainsString('data-uid="4711"', $list);
        self::assertStringNotContainsString('record-uid="4711"', $list);
    }

    private function renderContentListAsTranslator(int $workspaceId): string
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->insert('tt_content', ['uid' => 4711, 'pid' => 1100, 'CType' => 'text', 'header' => 'Not translated', 'frame_class' => 'default']);
        $this->get(CacheManager::class)->getCache('runtime')->flush();
        $backendUser = $this->setUpBackendUser(20);
        $backendUser->workspace = $workspaceId;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $request = new ServerRequest('http://localhost/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/typo3/module/content/records', ['_identifier' => 'records', 'packageName' => 'typo3/cms-backend']))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test'));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 1100, [0, 1], $backendUser);
        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest($request->withAttribute('pageContext', $pageContext));
        $recordList->pageRow = $pageContext->pageRecord ?? [];
        $recordList->calcPerms = $pageContext->pagePermissions;
        $recordList->start(1100, 'tt_content', 0);
        return $recordList->generateList();
    }

    public static function visibilityToggleDataProvider(): array
    {
        return [
            'not excluded field without field permission' => [
                'excluded' => false,
                'nonExcludeFields' => '',
                'expected' => true,
            ],
            'excluded field without field permission' => [
                'excluded' => true,
                'nonExcludeFields' => '',
                'expected' => false,
            ],
            'excluded field with field permission' => [
                'excluded' => true,
                'nonExcludeFields' => 'tt_content:hidden',
                'expected' => true,
            ],
        ];
    }

    #[Test]
    #[DataProvider('visibilityToggleOfTranslationDataProvider')]
    public function visibilityToggleOfTranslationIsRenderedOnlyIfDisabledFieldIsNotSynchronized(array $hiddenFieldTca, ?string $l10nState, bool $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_record_list_editor.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update(
            'be_groups',
            ['non_exclude_fields' => 'tt_content:hidden', 'allowed_languages' => '0,1'],
            ['uid' => 9]
        );
        $GLOBALS['TCA']['tt_content']['columns']['hidden'] = array_replace_recursive($GLOBALS['TCA']['tt_content']['columns']['hidden'], $hiddenFieldTca);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        // editor
        $backendUser = $this->setUpBackendUser(9);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $recordList = $this->get(DatabaseRecordList::class);
        $recordList->setRequest(
            new ServerRequest('http://localhost/')
                ->withAttribute('route', new Route('/typo3/module/content/records', ['_identifier' => 'records']))
        );
        $record = new RawRecord(2, 1, [
            'uid' => 2,
            'pid' => 1,
            'CType' => 'text',
            'hidden' => 0,
            'sys_language_uid' => 1,
            'l18n_parent' => 1,
            'l10n_state' => $l10nState,
            'editlock' => 0,
        ], new ComputedProperties(), 'tt_content.text');

        $control = $recordList->makeControl($record);

        self::assertSame($expected, str_contains($control, 'data-datahandler-action="visibility"'));
    }

    public static function visibilityToggleOfTranslationDataProvider(): array
    {
        return [
            'translatable field' => [
                'hiddenFieldTca' => [],
                'l10nState' => null,
                'expected' => true,
            ],
            'field with l10n_mode exclude' => [
                'hiddenFieldTca' => ['l10n_mode' => 'exclude'],
                'l10nState' => null,
                'expected' => false,
            ],
            'synchronized field in parent state' => [
                'hiddenFieldTca' => ['config' => ['behaviour' => ['allowLanguageSynchronization' => true]]],
                'l10nState' => '{"hidden":"parent"}',
                'expected' => false,
            ],
            'synchronized field in custom state' => [
                'hiddenFieldTca' => ['config' => ['behaviour' => ['allowLanguageSynchronization' => true]]],
                'l10nState' => '{"hidden":"custom"}',
                'expected' => true,
            ],
        ];
    }

    #[Test]
    public function fieldsToSelectContainLocalizationStateIfTableSynchronizesFields(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['hidden']['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        self::assertContains('l10n_state', $this->recordList->getFieldsToSelect('tt_content', []));
    }

    public static function deleteButtonsUseSeverityDependingOnSoftDeleteDataProvider(): \Generator
    {
        yield 'table with soft delete' => [true, 'warning', ContextualFeedbackSeverity::WARNING];
        yield 'table without soft delete' => [false, 'error', ContextualFeedbackSeverity::ERROR];
    }

    #[DataProvider('deleteButtonsUseSeverityDependingOnSoftDeleteDataProvider')]
    #[Test]
    public function deleteButtonsUseSeverityDependingOnSoftDelete(bool $softDelete, string $expectedSingle, ContextualFeedbackSeverity $expectedMultiple): void
    {
        if (!$softDelete) {
            unset($GLOBALS['TCA']['tt_content']['ctrl']['delete']);
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        }

        $this->recordList->calcPerms = new Permission(Permission::ALL);
        $document = new \DOMDocument();
        @$document->loadHTML($this->recordList->generateList());
        $xpath = new \DOMXPath($document);

        self::assertSame($expectedSingle, $xpath->evaluate('string(//tr[@data-table="tt_content"]//button[contains(@data-uri, "delete")]/@data-severity)'));
        $configuration = json_decode($xpath->evaluate('string(//button[@data-multi-record-selection-action="delete"]/@data-multi-record-selection-action-config)'), true);
        self::assertSame($expectedMultiple->value, $configuration['severity'] ?? null);
    }
}
