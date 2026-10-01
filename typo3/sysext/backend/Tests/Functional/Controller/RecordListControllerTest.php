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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\RecordListController;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests for RecordListController multi-language selection functionality
 */
final class RecordListControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'FR' => ['id' => 1, 'title' => 'French', 'locale' => 'fr_FR.UTF8'],
        'DE' => ['id' => 2, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
        'ES' => ['id' => 3, 'title' => 'Spanish', 'locale' => 'es_ES.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['impexp', 'workspaces'];
    private BackendUserAuthentication $backendUser;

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

        $this->writeSiteConfiguration(
            'test-site',
            $this->buildSiteConfiguration(1000, 'https://example.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
                $this->buildLanguageConfiguration('DE', '/de/', ['EN']),
                $this->buildLanguageConfiguration('ES', '/es/', ['EN']),
            ]
        );
    }

    #[Test]
    public function multipleLanguagesCanBeSelected(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // Request with multiple languages
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 1, 2]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify multiple languages are stored
        $storedLanguages = $moduleData->get('languages');
        self::assertIsArray($storedLanguages);
        self::assertCount(3, $storedLanguages);
        self::assertContains(0, $storedLanguages);
        self::assertContains(1, $storedLanguages);
        self::assertContains(2, $storedLanguages);
    }

    #[Test]
    public function defaultLanguageIsAlwaysIncludedInRecordList(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // Try to select only translation languages (1, 2) without default
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [1, 2]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify default language (0) was automatically added
        $storedLanguages = $moduleData->get('languages');
        self::assertContains(0, $storedLanguages);
        self::assertContains(1, $storedLanguages);
        self::assertContains(2, $storedLanguages);
    }

    #[Test]
    public function emptyLanguageSelectionDefaultsToDefaultLanguage(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // Request with empty languages array
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => []]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify defaults to default language
        $storedLanguages = $moduleData->get('languages');
        self::assertEquals([0], $storedLanguages);
    }

    #[Test]
    public function invalidLanguageIdsAreFilteredOut(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // Request with mix of valid and invalid language IDs
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 1, 999, 'invalid']]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify only valid languages are stored
        $storedLanguages = $moduleData->get('languages');
        self::assertContains(0, $storedLanguages);
        self::assertContains(1, $storedLanguages);
        self::assertNotContains(999, $storedLanguages);
        self::assertNotContains('invalid', $storedLanguages);
    }

    #[Test]
    public function languageSelectionPersistsAcrossRequests(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // First request: select languages [0, 1]
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 1]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        self::assertEquals([0, 1], $moduleData->get('languages'));

        // Second request: no language parameter, should use persisted value
        $request = $this->createRequest(1400, $site, $moduleData);
        $controller->mainAction($request);

        self::assertEquals([0, 1], $moduleData->get('languages'));
    }

    #[Test]
    public function requestParameterOverridesModuleDataLanguages(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', ['languages' => [0, 1]], []);

        // Request explicitly changes languages to [0, 2]
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 2]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify request parameter takes precedence
        $storedLanguages = $moduleData->get('languages');
        self::assertContains(0, $storedLanguages);
        self::assertContains(2, $storedLanguages);
        self::assertNotContains(1, $storedLanguages);
    }

    #[Test]
    public function backwardCompatibilityWithOldSingleLanguageParameter(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');

        // Old format: single 'language' value stored as integer
        $moduleData = new ModuleData('records', ['language' => 1], []);

        $request = $this->createRequest(1100, $site, $moduleData);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        // Verify old parameter is converted to new array format
        $storedLanguages = $moduleData->get('languages');
        self::assertIsArray($storedLanguages);
        self::assertContains(0, $storedLanguages);
        self::assertContains(1, $storedLanguages);
    }

    #[Test]
    public function languageParametersAreCastToIntegers(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => ['0', '1', '2']]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        $storedLanguages = $moduleData->get('languages');
        foreach ($storedLanguages as $langId) {
            self::assertIsInt($langId);
        }
    }

    #[Test]
    public function duplicateLanguageIdsAreRemoved(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 1, 1, 2, 2, 0]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        $storedLanguages = $moduleData->get('languages');
        self::assertCount(3, $storedLanguages);
        self::assertEquals([0, 1, 2], array_values(array_unique($storedLanguages)));
    }

    #[Test]
    public function singleLanguageSelectionWorks(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        $storedLanguages = $moduleData->get('languages');
        self::assertEquals([0], $storedLanguages);
    }

    #[Test]
    public function allExistingLanguagesCanBeSelected(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // Page 1100 has L=0, L=1, L=2 in live workspace (L=3 only in workspace)
        // Requesting [0,1,2,3] should filter to [0,1,2]
        $request = $this->createRequest(1100, $site, $moduleData, ['languages' => [0, 1, 2, 3]]);
        $controller = $this->get(RecordListController::class);
        $controller->mainAction($request);

        $storedLanguages = $moduleData->get('languages');
        self::assertCount(3, $storedLanguages);
        self::assertContains(0, $storedLanguages);
        self::assertContains(1, $storedLanguages);
        self::assertContains(2, $storedLanguages);
        self::assertNotContains(3, $storedLanguages); // L=3 doesn't exist on this page
    }

    #[Test]
    public function offersTheViewButtonWithoutQrCodeButton(): void
    {
        // A standard page, the scenario's pages have no type
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['doktype' => 1], ['uid' => 1200]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');

        $body = (string)$this->get(RecordListController::class)->mainAction($this->createRequest(1200, $site, new ModuleData('records', [], [])))->getBody();

        self::assertMatchesRegularExpression('/<button [^>]*data-dispatch-action="TYPO3.WindowManager.localOpen"[^>]*>(?:(?!<\/button>).)*View webpage(?:(?!<\/button>).)*<\/button>/s', $body);
        self::assertStringNotContainsString('<typo3-qrcode-modal-button', $body);
    }

    #[Test]
    public function singleTableViewOfPageTranslationsIsRendered(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        // "Expand table" below "Page Translation" uses the pseudo table name "pages_translated"
        $request = $this->createRequest(1100, $site, $moduleData, ['table' => 'pages_translated', 'languages' => [0, 1]]);
        $body = (string)$this->get(RecordListController::class)->mainAction($request)->getBody();

        self::assertStringContainsString('FR: Welcome', $body);
        self::assertStringNotContainsString('/record/importexport/export', $body);
    }

    #[Test]
    public function singleTableViewRendersExportButtonForResolvedTable(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        $request = $this->createRequest(1100, $site, $moduleData, ['table' => 'pages']);
        $body = (string)$this->get(RecordListController::class)->mainAction($request)->getBody();

        self::assertStringContainsString('/record/importexport/export', $body);
        self::assertStringContainsString('tx_impexp%5Blist%5D%5B0%5D=pages:1100', $body);
    }

    #[Test]
    public function singleTableViewOfUnknownTableIsRendered(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', [], []);

        $request = $this->createRequest(1100, $site, $moduleData, ['table' => 'doesnotexist']);
        $response = $this->get(RecordListController::class)->mainAction($request);

        self::assertSame(200, $response->getStatusCode());
    }

    public static function searchBoxVisibilityDataProvider(): \Generator
    {
        yield 'no configuration, search box hidden by user' => ['', false, '', false, true];
        yield 'no configuration, search box shown by user' => ['', true, '', true, true];
        yield 'activated' => ['enableSearchBox = activated', false, '', true, false];
        yield 'selectable, search box hidden by user' => ['enableSearchBox = selectable', false, '', false, true];
        yield 'selectable, search box shown by user' => ['enableSearchBox = selectable', true, '', true, true];
        yield 'deactivated' => ['enableSearchBox = deactivated', true, '', false, false];
        yield 'removed disableSearchBox has no effect' => ['disableSearchBox = 1', true, '', true, true];
        yield 'deactivated, search term given' => ['enableSearchBox = deactivated', false, 'foo', true, true];
        yield 'activated, search term given' => ['enableSearchBox = activated', false, 'foo', true, false];
    }

    #[Test]
    #[DataProvider('searchBoxVisibilityDataProvider')]
    public function searchBoxVisibilityRespectsPageTsConfig(string $tsConfig, bool $searchBoxModuleData, string $searchTerm, bool $searchBoxRendered, bool $toggleRendered): void
    {
        if ($tsConfig !== '') {
            $this->get(ConnectionPool::class)->getConnectionForTable('pages')
                ->update('pages', ['TSconfig' => 'mod.web_list {' . "\n" . $tsConfig . "\n" . '}'], ['uid' => 1100]);
        }
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('test-site');
        $moduleData = new ModuleData('records', ['searchBox' => $searchBoxModuleData], []);
        $additionalParams = $searchTerm !== '' ? ['searchTerm' => $searchTerm] : [];

        $response = $this->get(RecordListController::class)->mainAction($this->createRequest(1100, $site, $moduleData, $additionalParams));
        $content = (string)$response->getBody();

        self::assertSame($searchBoxRendered, str_contains($content, 'data-recordsearchbox-container'));
        self::assertSame($toggleRendered, str_contains($content, 'searchBox='));
    }

    public static function toggleRecordVisibilityReportsPageTreeRefreshDataProvider(): \Generator
    {
        yield 'live workspace' => [0, false];
        yield 'draft workspace' => [1, true];
    }

    #[Test]
    #[DataProvider('toggleRecordVisibilityReportsPageTreeRefreshDataProvider')]
    public function toggleRecordVisibilityReportsPageTreeRefreshForContentInWorkspace(int $workspaceId, bool $expected): void
    {
        $contentUid = (int)$this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->select(['uid'], 'tt_content', ['pid' => 404, 'header' => 'EN: Page not found'])
            ->fetchOne();
        $this->backendUser->setWorkspace($workspaceId);

        $request = new ServerRequest('https://example.com/typo3/ajax/record/toggle-visibility', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withParsedBody(['table' => 'tt_content', 'uid' => $contentUid, 'action' => 'hide']);
        $response = $this->get(RecordListController::class)->toggleRecordVisibilityAction($request);
        $data = json_decode((string)$response->getBody(), true);

        self::assertFalse($data['hasErrors'], json_encode($data['messages']));
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();
        $hidden = $queryBuilder->select('hidden')->from('tt_content')
            ->where(
                $workspaceId === 0
                    ? $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($contentUid, Connection::PARAM_INT))
                    : $queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($contentUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne();
        self::assertSame(1, (int)$hidden);
        self::assertSame($expected, $data['pageTreeNeedsRefresh'] ?? false);
    }

    #[Test]
    public function toggleRecordVisibilityReportsTheStateOfTheWorkspaceVersion(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->insert('tt_content', ['uid' => 9001, 'pid' => 1100, 'CType' => 'text', 'header' => 'Live content', 'hidden' => 0]);
        $this->backendUser->setWorkspace(1);
        $controller = $this->get(RecordListController::class);

        $hideResponse = json_decode((string)$controller->toggleRecordVisibilityAction($this->createToggleVisibilityRequest(9001, 'hide'))->getBody(), true);
        self::assertFalse($hideResponse['isVisible']);
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();
        $workspaceVersionHidden = $queryBuilder->select('hidden')->from('tt_content')->where(
            $queryBuilder->expr()->eq('t3ver_oid', 9001),
            $queryBuilder->expr()->eq('t3ver_wsid', 1),
        )->executeQuery()->fetchOne();
        self::assertSame(1, (int)$workspaceVersionHidden);

        $showResponse = json_decode((string)$controller->toggleRecordVisibilityAction($this->createToggleVisibilityRequest(9001, 'show'))->getBody(), true);
        self::assertTrue($showResponse['isVisible']);
    }

    #[Test]
    public function toggleRecordVisibilityReturnsTypeSpecificIconWithTitle(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->insert('tt_content', ['uid' => 9002, 'pid' => 1100, 'CType' => 'textpic', 'header' => 'Text and images', 'hidden' => 0]);
        $controller = $this->get(RecordListController::class);

        $response = json_decode((string)$controller->toggleRecordVisibilityAction($this->createToggleVisibilityRequest(9002, 'hide'))->getBody(), true);

        self::assertStringContainsString('data-identifier="mimetypes-x-content-text-picture"', $response['icon']);
        self::assertMatchesRegularExpression('/title="[^"]*id=9002[^"]*Text and images/', $response['icon']);
    }

    private function createToggleVisibilityRequest(int $uid, string $action): ServerRequest
    {
        return new ServerRequest('https://example.com/typo3/ajax/record/toggle-visibility', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withParsedBody(['table' => 'tt_content', 'uid' => $uid, 'action' => $action]);
    }

    public static function toggleRecordVisibilityOfPageDataProvider(): \Generator
    {
        yield 'live workspace' => [0];
        yield 'draft workspace' => [1];
    }

    #[Test]
    #[DataProvider('toggleRecordVisibilityOfPageDataProvider')]
    public function toggleRecordVisibilityReportsPageTreeRefreshForPage(int $workspaceId): void
    {
        $this->backendUser->setWorkspace($workspaceId);

        $request = new ServerRequest('https://example.com/typo3/ajax/record/toggle-visibility', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withParsedBody(['table' => 'pages', 'uid' => 1200, 'action' => 'hide']);
        $response = $this->get(RecordListController::class)->toggleRecordVisibilityAction($request);
        $data = json_decode((string)$response->getBody(), true);

        self::assertFalse($data['hasErrors'], json_encode($data['messages']));
        self::assertTrue($data['pageTreeNeedsRefresh'] ?? false);
    }

    private function createRequest(int $pageId, object $site, ModuleData $moduleData, array $additionalParams = []): ServerRequest
    {
        $queryParams = array_merge(['id' => $pageId], $additionalParams);

        $request = new ServerRequest('https://example.com/typo3/module/content/records')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/typo3/module/content/records', ['_identifier' => 'records']))
            ->withAttribute('site', $site)
            ->withAttribute('moduleData', $moduleData)
            ->withQueryParams($queryParams);

        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        // Create PageContext via factory (simulating middleware)
        $pageContextFactory = $this->get(PageContextFactory::class);
        $pageContext = $pageContextFactory->createFromRequest($request, $pageId, $this->backendUser);
        $request = $request->withAttribute('pageContext', $pageContext);

        return $request;
    }
}
