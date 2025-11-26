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
use TYPO3\CMS\Backend\Controller\PageLayoutController;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\View\PageViewMode;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests for the view mode handling of the page layout module.
 *
 * Page 1100 has translations, page 1200 has none. Both belong to the same
 * multi language site, so the stored view mode is shared between them.
 */
final class PageLayoutControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const int PAGE_WITH_TRANSLATIONS = 1100;
    private const int PAGE_WITHOUT_TRANSLATIONS = 1200;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'FR' => ['id' => 1, 'title' => 'French', 'locale' => 'fr_FR.UTF8'],
        'DE' => ['id' => 2, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
    ];

    private BackendUserAuthentication $backendUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withDatabaseSnapshot(
            function () {
                $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
                $this->backendUser = $this->setUpBackendUser(1);
                $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
                $factory = DataHandlerFactory::fromYamlFile(__DIR__ . '/../Fixtures/CommonScenario.yaml');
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
            ]
        );
    }

    #[Test]
    public function layoutViewIsRenderedForPageWithoutTranslations(): void
    {
        $body = $this->renderPageLayout(self::PAGE_WITHOUT_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringNotContainsString('t3-page-column-lang-name', $body);
        self::assertStringContainsString('<colgroup>', $body);
    }

    #[Test]
    public function editPageButtonIsShownForPageWithoutTranslations(): void
    {
        $body = $this->renderPageLayout(self::PAGE_WITHOUT_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringContainsString('actions-page-open', $body);
    }

    #[Test]
    public function layoutViewIsRenderedIfComparisonModeIsBlindedByTsConfig(): void
    {
        $this->setPageTsConfig(self::PAGE_WITH_TRANSLATIONS, 'mod.web_layout.menu.functions.2 = 0');

        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringNotContainsString('t3-page-column-lang-name', $body);
        self::assertStringContainsString('<colgroup>', $body);
    }

    #[Test]
    public function comparisonViewIsRenderedIfLayoutModeIsBlindedByTsConfig(): void
    {
        $this->setPageTsConfig(self::PAGE_WITH_TRANSLATIONS, 'mod.web_layout.menu.functions.1 = 0');

        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringContainsString('t3-page-column-lang-name', $body);
        self::assertStringNotContainsString('actions-page-open', $body);
    }

    #[Test]
    public function layoutViewIsRenderedIfTsConfigBlindsEveryMode(): void
    {
        // Layout mode blinded on a page that does not offer comparison mode either. Blinding
        // must not leave the module without a mode, so layout mode is drawn nevertheless.
        $this->setPageTsConfig(self::PAGE_WITHOUT_TRANSLATIONS, 'mod.web_layout.menu.functions.1 = 0');

        $body = $this->renderPageLayout(self::PAGE_WITHOUT_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringNotContainsString('t3-page-column-lang-name', $body);
        self::assertStringContainsString('<colgroup>', $body);
    }

    #[Test]
    public function comparisonViewIsRenderedForPageWithTranslations(): void
    {
        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LanguageComparisonView);

        self::assertStringContainsString('t3-page-column-lang-name', $body);
        self::assertStringNotContainsString('actions-page-open', $body);
    }

    #[Test]
    public function storedViewModeIsKeptWhenPageWithoutTranslationsIsRendered(): void
    {
        $moduleData = new ModuleData('web_layout', ['viewMode' => PageViewMode::LanguageComparisonView->value], []);

        $this->get(PageLayoutController::class)
            ->mainAction($this->createRequest(self::PAGE_WITHOUT_TRANSLATIONS, $moduleData));

        self::assertSame(PageViewMode::LanguageComparisonView->value, (int)$moduleData->get('viewMode'));
        self::assertSame(
            PageViewMode::LanguageComparisonView->value,
            (int)($this->backendUser->getModuleData('web_layout')['viewMode'] ?? 0)
        );
    }

    #[Test]
    public function linkInfoBoxIsNotShownForStandardTranslationOfLinkPage(): void
    {
        $this->updatePage(self::PAGE_WITH_TRANSLATIONS, ['doktype' => 3, 'link' => 'https://typo3.org/default']);
        $this->updatePage(1101, ['doktype' => 1, 'link' => 'https://typo3.org/translation']);

        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LayoutView, [1]);

        self::assertStringNotContainsString('https://typo3.org/', $body);
    }

    #[Test]
    public function linkInfoBoxIsShownForLinkTranslationOfStandardPage(): void
    {
        $this->updatePage(1101, ['doktype' => 3, 'link' => 'https://typo3.org/translation']);

        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LayoutView, [1]);

        self::assertStringContainsString('href="https://typo3.org/translation"', $body);
    }

    #[Test]
    public function shortcutInfoBoxIsShownForShortcutTranslationOfStandardPage(): void
    {
        $this->updatePage(1101, ['doktype' => 4, 'shortcut' => self::PAGE_WITHOUT_TRANSLATIONS, 'shortcut_mode' => 0]);

        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, PageViewMode::LayoutView, [1]);

        self::assertMatchesRegularExpression('/Page is a link to the following page: <a href="[^"]*id=' . self::PAGE_WITHOUT_TRANSLATIONS . '/', $body);
    }

    public static function headingsAreNestedDataProvider(): array
    {
        return [
            'layout view' => [PageViewMode::LayoutView, null, 0, 2],
            'comparison view of all languages' => [PageViewMode::LanguageComparisonView, [0, 1, 2], 3, 3],
            'comparison view of the default language' => [PageViewMode::LanguageComparisonView, [0], 1, 3],
        ];
    }

    #[DataProvider('headingsAreNestedDataProvider')]
    #[Test]
    public function headingsAreNested(PageViewMode $viewMode, ?array $languages, int $expectedLanguageColumns, int $expectedColumnHeadingLevel): void
    {
        $body = $this->renderPageLayout(self::PAGE_WITH_TRANSLATIONS, $viewMode, $languages);
        $document = \Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR);

        $headingLevels = [];
        foreach ($document->querySelectorAll('h1, h2, h3, h4, h5, h6, typo3-backend-editable-page-title') as $heading) {
            $headingLevels[] = $heading->localName === 'typo3-backend-editable-page-title'
                ? (int)($heading->getAttribute('heading-level') ?? 1)
                : (int)substr($heading->localName, 1);
        }
        self::assertSame(1, $headingLevels[0] ?? null);
        self::assertCount(1, array_keys($headingLevels, 1, true));

        $languageColumnTitles = $document->querySelectorAll('.t3-page-column-lang-name typo3-backend-editable-page-title');
        self::assertCount($expectedLanguageColumns, $languageColumnTitles);
        foreach ($languageColumnTitles as $languageColumnTitle) {
            self::assertSame('2', $languageColumnTitle->getAttribute('heading-level'));
        }
        $columnTitles = $document->querySelectorAll('.t3-page-column-title');
        self::assertGreaterThan(0, $columnTitles->length);
        foreach ($columnTitles as $columnTitle) {
            self::assertSame('h' . $expectedColumnHeadingLevel, $columnTitle->localName);
        }
    }

    #[Test]
    public function contentElementLinksReturnToTheContentElement(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $connection->delete('tt_content', ['pid' => self::PAGE_WITHOUT_TRANSLATIONS]);
        foreach ([9001, 9002, 9003] as $uid) {
            $connection->insert('tt_content', ['uid' => $uid, 'pid' => self::PAGE_WITHOUT_TRANSLATIONS, 'CType' => 'text', 'header' => 'Element ' . $uid, 'sorting' => $uid]);
        }

        $dom = new \DOMDocument();
        @$dom->loadHTML($this->renderPageLayout(self::PAGE_WITHOUT_TRANSLATIONS, PageViewMode::LayoutView));
        $xpath = new \DOMXPath($dom);

        // The element that takes the place of a deleted one: the previous one, or the next one for the first element
        foreach ([9001 => 9002, 9002 => 9001, 9003 => 9002] as $uid => $adjacentUid) {
            $element = $xpath->query('//*[@id="element-tt_content-' . $uid . '"]')->item(0);
            self::assertNotNull($element);

            $deleteUrl = $xpath->query('.//a[contains(@href, "delete")]/@href', $element)->item(0)?->nodeValue;
            parse_str((string)parse_url((string)$deleteUrl, PHP_URL_QUERY), $query);
            self::assertStringEndsWith('#element-tt_content-' . $adjacentUid, $query['redirect']);

            $trigger = $xpath->query('.//typo3-backend-contextual-record-edit-trigger', $element)->item(0);
            self::assertInstanceOf(\DOMElement::class, $trigger);
            foreach (['url', 'edit-url'] as $attribute) {
                parse_str((string)parse_url($trigger->getAttribute($attribute), PHP_URL_QUERY), $query);
                self::assertStringEndsWith('#element-tt_content-' . $uid, $query['returnUrl']);
                self::assertSame((string)$adjacentUid, $query['adjacentRecord'] ?? null);
            }
        }
    }

    private function renderPageLayout(int $pageId, PageViewMode $storedViewMode, ?array $languages = null): string
    {
        $moduleData = new ModuleData('web_layout', ['viewMode' => $storedViewMode->value], []);
        $response = $this->get(PageLayoutController::class)->mainAction($this->createRequest($pageId, $moduleData, $languages));

        return (string)$response->getBody();
    }

    private function createRequest(int $pageId, ModuleData $moduleData, ?array $languages = null): ServerRequest
    {
        $request = new ServerRequest('https://example.com/typo3/module/web/layout')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/typo3/module/web/layout', ['_identifier' => 'web_layout']))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test-site'))
            ->withAttribute('moduleData', $moduleData)
            ->withQueryParams(array_filter(['id' => $pageId, 'languages' => $languages], static fn(mixed $value): bool => $value !== null));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        return $request->withAttribute(
            'pageContext',
            $this->get(PageContextFactory::class)->createFromRequest($request, $pageId, $this->backendUser)
        );
    }

    private function setPageTsConfig(int $pageId, string $tsConfig): void
    {
        $this->updatePage($pageId, ['TSconfig' => $tsConfig]);
    }

    private function updatePage(int $pageId, array $fields): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('pages')
            ->update('pages', $fields, ['uid' => $pageId]);
    }
}
