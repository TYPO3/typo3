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
use TYPO3\CMS\Backend\Controller\LinkPreviewController;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LinkPreviewControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_groups_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_link_preview.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_link_preview.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
        );
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function pageLinkIsResolvedToTitlePathAndFrontendUrl(): void
    {
        $result = $this->resolve('t3://page?uid=3');

        self::assertSame('page', $result['type']);
        self::assertSame('Team', $result['title']);
        self::assertSame('/Home/About us/Team/', $result['path']);
        self::assertSame('https://example.com/about-us/team', $result['url']);
    }

    #[Test]
    public function pageLinkKeepsFragmentAndParametersInFrontendUrl(): void
    {
        $result = $this->resolve('t3://page?uid=2&foo=bar#c13');

        self::assertSame('About us', $result['title']);
        self::assertStringStartsWith('https://example.com/about-us?foo=bar', $result['url']);
        self::assertStringEndsWith('#c13', $result['url']);
    }

    #[Test]
    public function unknownPageIsReportedAsNotFound(): void
    {
        $result = $this->resolve('t3://page?uid=999');

        self::assertSame('page', $result['type']);
        self::assertNull($result['title']);
        self::assertNull($result['url']);
    }

    public static function externalLinksAreReturnedAsIsDataProvider(): array
    {
        return [
            'url' => ['https://typo3.org/', 'https://typo3.org/', 'https://typo3.org/'],
            'mail' => ['mailto:info@example.com', 'info@example.com', 'mailto:info@example.com'],
            'telephone' => ['tel:+4912345', '+4912345', 'tel:+4912345'],
        ];
    }

    #[Test]
    #[DataProvider('externalLinksAreReturnedAsIsDataProvider')]
    public function externalLinksAreReturnedAsIs(string $href, string $expectedTitle, string $expectedUrl): void
    {
        $result = $this->resolve($href);

        self::assertSame($expectedTitle, $result['title']);
        self::assertSame($expectedUrl, $result['url']);
    }

    #[Test]
    public function unresolvableLinkYieldsEmptyResult(): void
    {
        $result = $this->resolve('t3://doesnotexist?uid=1');

        self::assertNull($result['type']);
        self::assertNull($result['title']);
        self::assertNull($result['url']);
    }

    public static function malformedLinksYieldEmptyResultDataProvider(): array
    {
        return [
            'array as url' => ['t3://url?url[]=x'],
            'array as email' => ['t3://email?email[]=x'],
            'folder with path traversal' => ['t3://folder?storage=1&identifier=/../etc/'],
        ];
    }

    #[Test]
    #[DataProvider('malformedLinksYieldEmptyResultDataProvider')]
    public function malformedLinkYieldsEmptyResult(string $href): void
    {
        $result = $this->resolve($href);

        self::assertNull($result['title']);
        self::assertNull($result['url']);
    }

    #[Test]
    public function recordLinkIsResolvedToTitleAndPathOfRecordPage(): void
    {
        $result = $this->resolve('t3://record?identifier=category&uid=1', 3);

        self::assertSame('record', $result['type']);
        self::assertSame('Developers', $result['title']);
        self::assertSame('/Home/About us/Team/', $result['path']);
        self::assertSame('mimetypes-x-sys_category', $result['icon']);
        self::assertNull($result['url']);
    }

    #[Test]
    public function recordLinkIsResolvedForEditorWithAccessToTableAndPage(): void
    {
        $this->setUpBackendUser(3);
        $result = $this->resolve('t3://record?identifier=category&uid=1', 3);

        self::assertSame('Developers', $result['title']);
        self::assertStringEndsWith('/About us/Team/', $result['path']);
    }

    #[Test]
    public function recordLinkToPageIsResolvedToPathOfLinkedPage(): void
    {
        $result = $this->resolve('t3://record?identifier=subpage&uid=3', 3);

        self::assertSame('Team', $result['title']);
        self::assertSame('/Home/About us/Team/', $result['path']);
    }

    #[Test]
    public function rootLevelRecordLinkIsResolvedForEditorWithAccessToTable(): void
    {
        $this->setUpBackendUser(3);
        $result = $this->resolve('t3://record?identifier=category&uid=4', 3);

        self::assertSame('Global', $result['title']);
        self::assertSame('/', $result['path']);
    }

    public static function recordLinkIsNotResolvedDataProvider(): array
    {
        return [
            'identifier without link handler' => ['t3://record?identifier=pages&uid=3', 3],
            'link handler not configured in page context' => ['t3://record?identifier=category&uid=1', 0],
            'record does not exist' => ['t3://record?identifier=category&uid=999', 3],
            'record is deleted' => ['t3://record?identifier=category&uid=3', 3],
            'link handler table without TCA' => ['t3://record?identifier=broken&uid=1', 3],
        ];
    }

    #[Test]
    #[DataProvider('recordLinkIsNotResolvedDataProvider')]
    public function recordLinkIsNotResolved(string $href, int $pageId): void
    {
        $result = $this->resolve($href, $pageId);

        self::assertNull($result['title']);
        self::assertNull($result['path']);
        self::assertNull($result['url']);
    }

    public static function recordWithoutAccessIsNotDisclosedDataProvider(): array
    {
        return [
            'no access to the table' => [4, 't3://record?identifier=category&uid=1'],
            'no access to the page of the record' => [3, 't3://record?identifier=category&uid=2'],
            'no access at all' => [2, 't3://record?identifier=category&uid=1'],
            'no access to the linked page itself' => [3, 't3://record?identifier=subpage&uid=4'],
        ];
    }

    #[Test]
    #[DataProvider('recordWithoutAccessIsNotDisclosedDataProvider')]
    public function recordWithoutAccessIsNotDisclosed(int $backendUserId, string $href): void
    {
        $this->setUpBackendUser($backendUserId);
        $result = $this->resolve($href, 3);

        self::assertSame('record', $result['type']);
        self::assertNull($result['title']);
        self::assertNull($result['path']);
        self::assertSame('actions-link', $result['icon']);
    }

    #[Test]
    public function pageWithoutReadAccessIsNotDisclosed(): void
    {
        $this->setUpBackendUser(2);
        $result = $this->resolve('t3://page?uid=3');

        self::assertNull($result['title']);
        self::assertNull($result['path']);
    }

    public static function versionOfOtherWorkspaceIsNotDisclosedDataProvider(): array
    {
        return [
            'page link' => ['t3://page?uid=5'],
            'record link' => ['t3://record?identifier=category&uid=5'],
            'record link to a page' => ['t3://record?identifier=subpage&uid=5'],
        ];
    }

    /**
     * Records of a workspace can be addressed by their own uid, the live
     * workspace must not reveal their title or path.
     */
    #[Test]
    #[DataProvider('versionOfOtherWorkspaceIsNotDisclosedDataProvider')]
    public function versionOfOtherWorkspaceIsNotDisclosed(string $href): void
    {
        $result = $this->resolve($href, 3);

        self::assertNull($result['title']);
        self::assertNull($result['path']);
        self::assertSame('actions-link', $result['icon']);
    }

    public static function versionOfCurrentWorkspaceIsResolvedDataProvider(): array
    {
        return [
            'page link' => ['t3://page?uid=5'],
            'record link' => ['t3://record?identifier=category&uid=5'],
            'record link to a page' => ['t3://record?identifier=subpage&uid=5'],
        ];
    }

    #[Test]
    #[DataProvider('versionOfCurrentWorkspaceIsResolvedDataProvider')]
    public function versionOfCurrentWorkspaceIsResolved(string $href): void
    {
        $GLOBALS['BE_USER']->workspace = 1;
        $result = $this->resolve($href, 3);

        self::assertSame('Draft', $result['title']);
        self::assertNotNull($result['path']);
    }

    public static function recordDeletedInCurrentWorkspaceIsNotResolvedDataProvider(): array
    {
        return [
            'page link' => ['t3://page?uid=6', 'Archive'],
            'record link' => ['t3://record?identifier=category&uid=6', 'Retired'],
            'record link to a page' => ['t3://record?identifier=subpage&uid=6', 'Archive'],
        ];
    }

    #[Test]
    #[DataProvider('recordDeletedInCurrentWorkspaceIsNotResolvedDataProvider')]
    public function recordDeletedInCurrentWorkspaceIsNotResolved(string $href, string $liveTitle): void
    {
        self::assertSame($liveTitle, $this->resolve($href, 3)['title']);

        $GLOBALS['BE_USER']->workspace = 1;
        $result = $this->resolve($href, 3);

        self::assertNull($result['title']);
        self::assertNull($result['path']);
        self::assertSame('actions-link', $result['icon']);
    }

    private function resolve(string $href, int $pageId = 0): array
    {
        $request = new ServerRequest('https://example.com/typo3/ajax/link/preview')
            ->withQueryParams(['href' => $href, 'pid' => (string)$pageId]);
        $response = $this->get(LinkPreviewController::class)->resolveAction($request);
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
