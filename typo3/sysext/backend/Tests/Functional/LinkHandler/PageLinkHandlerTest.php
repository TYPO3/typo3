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

namespace TYPO3\CMS\Backend\Tests\Functional\LinkHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\LinkBrowserController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageLinkHandlerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageLinkHandlerRecords.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function recordsOfLinkHandlerDisplayedInPageTabAreListedForExpandedPage(): void
    {
        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1]);

        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=11"', $content);
        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=12"', $content);
        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=13"', $content);
        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=17"', $content);
        self::assertStringNotContainsString('uid=14"', $content, 'deleted record');
        self::assertStringNotContainsString('uid=15"', $content, 'record of another language');
        self::assertStringNotContainsString('uid=16"', $content, 'record of another page');
        self::assertLessThan(
            strpos($content, 'uid=11"'),
            strpos($content, 'uid=12"'),
            'records are sorted by their sorting field'
        );
    }

    #[Test]
    public function contentElementsOfFolderAreNotListed(): void
    {
        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 3]);

        self::assertStringContainsString('active-page="3"', $content);
        self::assertStringNotContainsString('identifier=content', $content);
    }

    #[Test]
    public function recordsOfOtherTablesInFolderAreListed(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['TSconfig' => '
            TCEMAIN.linkHandler.category {
                handler = TYPO3\CMS\Backend\LinkHandler\RecordLinkHandler
                label = Categories
                displayIn = page
                configuration.table = sys_category
            }
        '], ['uid' => 1]);
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_category')->insert('sys_category', [
            'uid' => 1,
            'pid' => 3,
            'title' => 'Category in folder',
        ]);

        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 3]);

        self::assertStringContainsString('href="t3://record?identifier=category&amp;uid=1"', $content);
    }

    #[Test]
    public function linkHandlerDisplayedInPageTabHasNoTabOfItsOwn(): void
    {
        $content = $this->renderLinkBrowser([]);

        self::assertStringContainsString('act=page', $this->renderMenuUrls($content));
        self::assertStringNotContainsString('act=content', $this->renderMenuUrls($content));
    }

    #[Test]
    public function linkHandlerDisplayedInPageTabHasTabOfItsOwnIfPageTabIsNotAllowed(): void
    {
        $content = $this->renderLinkBrowser([], ['allowedTypes' => 'url,content']);

        self::assertStringContainsString('act=content', $this->renderMenuUrls($content));

        $content = $this->renderLinkBrowser([], ['allowedTypes' => 'url,content'], 't3://record?identifier=content&uid=13');

        self::assertStringContainsString('data-linkbrowser-identifier="t3://record?identifier=content&amp;uid="', $content);
        self::assertStringContainsString('data-linkbrowser-current-link="t3://record?identifier=content&amp;uid=13"', $content);
    }

    #[Test]
    public function recordsAreNotListedIfLinkHandlerIsNotAllowed(): void
    {
        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1], ['allowedTypes' => 'page,url']);

        self::assertStringNotContainsString('identifier=content', $content);
    }

    #[Test]
    public function recordLinkOfLinkHandlerDisplayedInPageTabIsEditedInPageTab(): void
    {
        $content = $this->renderLinkBrowser([], [], 't3://record?identifier=content&uid=13');

        self::assertStringContainsString('data-linkbrowser-current-link="t3://record?identifier=content&amp;uid=13"', $content);
        self::assertStringContainsString('active-page="1"', $content);
        self::assertMatchesRegularExpression('/href="t3:\/\/record\?identifier=content&amp;uid=13" class="[^"]*\bactive\b/', $content);
        self::assertDoesNotMatchRegularExpression('/href="t3:\/\/record\?identifier=content&amp;uid=12" class="[^"]*\bactive\b/', $content);
    }

    #[Test]
    public function fragmentOfRecordLinkOfLinkHandlerDisplayedInPageTabIsKept(): void
    {
        $content = $this->renderLinkBrowser([], [], 't3://record?identifier=content&uid=13#foo');

        self::assertStringContainsString('data-linkbrowser-current-link="t3://record?identifier=content&amp;uid=13#foo"', $content);
    }

    #[Test]
    public function targetPageOfRecordLinkIsKeptButNotAddedToOtherLinks(): void
    {
        $content = $this->renderLinkBrowser([], [], 't3://record?identifier=content&uid=13&pageUid=2');

        self::assertStringContainsString('data-linkbrowser-current-link="t3://record?identifier=content&amp;uid=13&amp;pageUid=2"', $content);
        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=12"', $content);
        self::assertSame(1, substr_count($content, 'uid=13&amp;pageUid=2"'));
    }

    #[Test]
    public function requestedTabOfLinkHandlerDisplayedInPageTabShowsPageTab(): void
    {
        $content = $this->renderLinkBrowser(['act' => 'content', 'expandPage' => 1]);

        self::assertStringContainsString('<typo3-backend-component-page-browser', $content);
        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=12"', $content);
    }

    #[Test]
    public function contentElementsAreGroupedByColumnsOfBackendLayout(): void
    {
        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1]);

        $positionOfNormalColumn = strpos($content, '>Normal</h5>');
        $positionOfOtherColumns = strpos($content, '>Other columns</h5>');
        self::assertNotFalse($positionOfNormalColumn);
        self::assertNotFalse($positionOfOtherColumns);
        self::assertGreaterThan($positionOfNormalColumn, strpos($content, 'uid=17"'));
        self::assertLessThan($positionOfOtherColumns, strpos($content, 'uid=17"'));
        self::assertGreaterThan($positionOfOtherColumns, strpos($content, 'uid=13"'));
    }

    #[Test]
    public function recordsAreListedForEditorWithAccessToTable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageLinkHandlerEditors.csv');
        $this->setUpBackendUser(3);

        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1]);

        self::assertStringContainsString('href="t3://record?identifier=content&amp;uid=12"', $content);
    }

    #[Test]
    public function recordsAreNotListedForEditorWithoutAccessToTable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageLinkHandlerEditors.csv');
        $this->setUpBackendUser(2);

        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1]);

        self::assertStringContainsString('<typo3-backend-component-page-browser', $content);
        self::assertStringNotContainsString('identifier=content', $content);
    }

    #[Test]
    public function workspaceVersionOfRecordIsListedWithUidOfLiveRecord(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 112,
            'pid' => 1,
            'colPos' => 0,
            'sorting' => 128,
            'header' => 'First in main column, modified in workspace',
            'CType' => 'text',
            't3ver_wsid' => 1,
            't3ver_oid' => 12,
            't3ver_state' => 0,
        ]);
        $GLOBALS['BE_USER']->workspace = 1;

        $content = $this->renderLinkBrowser(['act' => 'page', 'expandPage' => 1]);

        self::assertMatchesRegularExpression('/href="t3:\/\/record\?identifier=content&amp;uid=12"[^>]*>(?:(?!<\/a>).)*First in main column, modified in workspace/s', $content);
        self::assertStringNotContainsString('uid=112"', $content);
    }

    public static function linkHandlerIsNotDisplayedInTabOfInvalidHostDataProvider(): array
    {
        return [
            'host does not list records of pages' => ['TCEMAIN.linkHandler.content.displayIn = url', 'content'],
            'host does not exist' => ['TCEMAIN.linkHandler.content.displayIn = unknown', 'content'],
            'hosted link handler does not link records' => ['TCEMAIN.linkHandler.telephone.displayIn = page', 'telephone'],
        ];
    }

    #[Test]
    #[DataProvider('linkHandlerIsNotDisplayedInTabOfInvalidHostDataProvider')]
    public function linkHandlerIsNotDisplayedInTabOfInvalidHost(string $pageTsConfig, string $identifier): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['TSconfig' => $pageTsConfig], ['uid' => 1]);

        $content = $this->renderLinkBrowser([]);

        self::assertStringContainsString('act=' . $identifier, $this->renderMenuUrls($content));
    }

    private function renderMenuUrls(string $content): string
    {
        preg_match_all('/href="([^"]*act[^"]*)"/', $content, $matches);
        return urldecode(html_entity_decode(implode("\n", $matches[1])));
    }

    private function renderLinkBrowser(array $queryParams, array $fieldParams = [], string $currentValue = ''): string
    {
        $request = new ServerRequest('https://www.example.com/typo3/wizard/link/browse', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute('route', new Route('/wizard/link/browse', ['_identifier' => 'wizard_link']))
            ->withQueryParams(array_merge($queryParams, [
                'P' => [
                    'table' => 'tt_content',
                    'uid' => 11,
                    'pid' => 1,
                    'field' => 'header_link',
                    'formName' => 'editform',
                    'itemName' => 'data[tt_content][11][header_link]',
                    'currentValue' => $currentValue,
                    'params' => $fieldParams,
                ],
            ]));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(LinkBrowserController::class)->mainAction($request)->getBody();
    }
}
