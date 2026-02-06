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

namespace TYPO3\CMS\Backend\Tests\Functional\View\BackendLayout;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\View\BackendLayout\BackendLayout;
use TYPO3\CMS\Backend\View\BackendLayout\ContentFetcher;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Backend\View\Drawing\DrawingConfiguration;
use TYPO3\CMS\Backend\View\PageLayoutContext;
use TYPO3\CMS\Backend\View\PageViewMode;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContentFetcherTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
        'DA' => ['id' => 2, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
    }

    /**
     * "X" (1) is copied to German, and the copy (3) is then connected to "Y" (2) as its translation.
     * "W" (4) has a German copy in free mode (5), which counts as copy of "W".
     */
    #[Test]
    public function getTranslationDataDecidesUntranslatedRecordsByTranslationParent(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslationParentChanged.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->writeSiteConfiguration(
            'test-site',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de'),
            ]
        );
        $request = new ServerRequest('https://example.com/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test-site'))
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $backendLayout = $this->get(BackendLayoutView::class)->getBackendLayoutForPage(1);
        $drawingConfiguration = DrawingConfiguration::create($backendLayout, [], PageViewMode::LayoutView);
        $drawingConfiguration->setSelectedLanguageIds([0, 1]);
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 1, [0, 1], $backendUser);
        $pageLayoutContext = new PageLayoutContext($pageContext, $backendLayout, $drawingConfiguration, $request);
        $subject = $this->get(ContentFetcher::class);

        $translationData = $subject->getTranslationData($pageLayoutContext, $subject->getFlatContentRecords($pageLayoutContext, 1), 1);

        self::assertSame(
            [1],
            $translationData['untranslatedRecordUids'],
            '"X" must be untranslated, as no German record has it as translation parent. "Y" is translated, "W" is copied in free mode'
        );
    }

    public static function translationDataOnlyContainsRecordsTheUserMayLocalizeDataProvider(): array
    {
        return [
            'admin may localize all records' => [
                'backendUserId' => 1,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [200, 201],
            ],
            'record type not allowed for user is omitted' => [
                'backendUserId' => 20,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [200],
            ],
            'records on page without content edit permission are omitted' => [
                'backendUserId' => 20,
                'pageId' => 21,
                'language' => 1,
                'expectedUids' => [],
            ],
            'records on page with editlock are omitted' => [
                'backendUserId' => 20,
                'pageId' => 22,
                'language' => 1,
                'expectedUids' => [],
            ],
            'admin may localize records on page with editlock' => [
                'backendUserId' => 1,
                'pageId' => 22,
                'language' => 1,
                'expectedUids' => [203],
            ],
            'records are omitted for language not allowed for user' => [
                'backendUserId' => 21,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [],
            ],
            'records are offered for language allowed for user' => [
                'backendUserId' => 21,
                'pageId' => 20,
                'language' => 2,
                'expectedUids' => [200, 201],
            ],
            'records with editlock are offered' => [
                'backendUserId' => 20,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [200],
                'editlock' => 1,
            ],
            'records not allowed on page type are omitted' => [
                'backendUserId' => 20,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [],
                'editlock' => 0,
                'allowedRecordTypes' => ['pages'],
            ],
            'records not allowed on page type are omitted for admin' => [
                'backendUserId' => 1,
                'pageId' => 20,
                'language' => 1,
                'expectedUids' => [],
                'editlock' => 0,
                'allowedRecordTypes' => ['pages'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('translationDataOnlyContainsRecordsTheUserMayLocalizeDataProvider')]
    public function translationDataOnlyContainsRecordsTheUserMayLocalize(int $backendUserId, int $pageId, int $language, array $expectedUids, int $editlock = 0, ?array $allowedRecordTypes = null): void
    {
        $this->setUpLocalizationPermissions();
        if ($allowedRecordTypes !== null) {
            $GLOBALS['TCA']['pages']['types']['1']['allowedRecordTypes'] = $allowedRecordTypes;
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
            $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['doktype' => 1], ['uid' => $pageId]);
        }
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', ['editlock' => $editlock], ['pid' => $pageId]);
        $backendUser = $this->setUpBackendUser($backendUserId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        self::assertEqualsCanonicalizing($expectedUids, $this->getUntranslatedRecordUids($backendUser, $pageId, $language));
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
    public function translationDataRespectsEditlockOfLivePageInWorkspace(int $liveEditlock, int $versionEditlock, bool $expected): void
    {
        $this->setUpLocalizationPermissions();
        $pagesConnection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $pagesConnection->update('pages', ['editlock' => $liveEditlock], ['uid' => 20]);
        $pagesConnection->insert('pages', [
            'uid' => 40,
            'pid' => 0,
            'title' => 'Workspace version',
            'perms_everybody' => 31,
            'editlock' => $versionEditlock,
            't3ver_oid' => 20,
            't3ver_wsid' => 1,
        ]);
        $backendUser = $this->setUpBackendUser(20);
        $backendUser->workspace = 1;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        self::assertSame($expected ? [200] : [], $this->getUntranslatedRecordUids($backendUser, 20, 1));
    }

    private function setUpLocalizationPermissions(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/localization_permissions.csv');
        $this->writeSiteConfiguration(
            'localization-permissions',
            $this->buildSiteConfiguration(20, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
            ]
        );
    }

    private function getUntranslatedRecordUids(BackendUserAuthentication $backendUser, int $pageId, int $language): array
    {
        $backendLayout = new BackendLayout('layout', 'Layout', [
            '__colPosList' => [0],
            '__config' => [
                'backend_layout.' => [
                    'rows.' => [
                        0 => [
                            'columns.' => [
                                0 => ['colPos' => 0, 'name' => 'Normal'],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $drawingConfiguration = DrawingConfiguration::create($backendLayout, [], PageViewMode::LayoutView);
        $request = new ServerRequest('https://example.com/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('localization-permissions'))
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, $pageId, [0, $language], $backendUser);
        $pageLayoutContext = new PageLayoutContext($pageContext, $backendLayout, $drawingConfiguration, $request);

        return $this->get(ContentFetcher::class)->getTranslationData($pageLayoutContext, [], $language)['untranslatedRecordUids'];
    }
}
