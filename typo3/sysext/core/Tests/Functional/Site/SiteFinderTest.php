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

namespace TYPO3\CMS\Core\Tests\Functional\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Domain\Page;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SiteFinderTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SiteFinderTestPageImport.csv');
        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, 'https://main.example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        $this->writeSiteConfiguration(
            'nested',
            $this->buildSiteConfiguration(3, 'https://nested.example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        $this->writeSiteConfiguration(
            'broken-nested',
            $this->buildSiteConfiguration(5, 'https:///'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        $this->writeSiteConfiguration(
            'deleted-root',
            $this->buildSiteConfiguration(10, 'https://deleted.example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
    }

    public static function getSiteByPageResolvesSiteDataProvider(): iterable
    {
        yield 'site root page' => [['uid' => 1, 'pid' => 0], 'main'];
        yield 'page below site root' => [['uid' => 2, 'pid' => 1], 'main'];
        yield 'nested site root page' => [['uid' => 3, 'pid' => 2], 'nested'];
        yield 'page below nested site root' => [['uid' => 4, 'pid' => 3], 'nested'];
        yield 'translated page' => [['uid' => 8, 'pid' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 2], 'main'];
        yield 'deleted site root page' => [['uid' => 10, 'pid' => 0], 'deleted-root'];
    }

    #[DataProvider('getSiteByPageResolvesSiteDataProvider')]
    #[Test]
    public function getSiteByPageResolvesSite(array $pageRecord, string $expectedSiteIdentifier): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByPage(new Page($pageRecord));
        self::assertSame($expectedSiteIdentifier, $site->getIdentifier());
    }

    #[Test]
    public function getSiteByPageDoesNotLookUpThePageItself(): void
    {
        // Page 99 does not exist in the database, only its parent is resolved
        $site = $this->get(SiteFinder::class)->getSiteByPage(new Page(['uid' => 99, 'pid' => 4]));
        self::assertSame('nested', $site->getIdentifier());
    }

    public static function getSiteByPageThrowsExceptionDataProvider(): iterable
    {
        yield 'invalid nested site root page' => [['uid' => 5, 'pid' => 1]];
        yield 'page below invalid nested site root' => [['uid' => 6, 'pid' => 5]];
        yield 'root level page without site' => [['uid' => 7, 'pid' => 0]];
    }

    #[DataProvider('getSiteByPageThrowsExceptionDataProvider')]
    #[Test]
    public function getSiteByPageThrowsExceptionIfNoValidSiteIsFound(array $pageRecord): void
    {
        $this->expectException(SiteNotFoundException::class);
        $this->get(SiteFinder::class)->getSiteByPage(new Page($pageRecord));
    }

    public static function getSiteByPageIdResolvesSiteDataProvider(): iterable
    {
        yield 'site root page' => [1, 'main'];
        yield 'page below site root' => [2, 'main'];
        yield 'nested site root page' => [3, 'nested'];
        yield 'page below nested site root' => [4, 'nested'];
        yield 'translated page' => [8, 'main'];
        yield 'deleted site root page' => [10, 'deleted-root'];
    }

    #[DataProvider('getSiteByPageIdResolvesSiteDataProvider')]
    #[Test]
    public function getSiteByPageIdResolvesSite(int $pageId, string $expectedSiteIdentifier): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByPageId($pageId);
        self::assertSame($expectedSiteIdentifier, $site->getIdentifier());
    }

    public static function getSiteByPageIdThrowsExceptionDataProvider(): iterable
    {
        yield 'invalid nested site root page' => [5];
        yield 'page below invalid nested site root' => [6];
        yield 'root level page without site' => [7];
    }

    #[DataProvider('getSiteByPageIdThrowsExceptionDataProvider')]
    #[Test]
    public function getSiteByPageIdThrowsExceptionIfNoValidSiteIsFound(int $pageId): void
    {
        $this->expectException(SiteNotFoundException::class);
        $this->get(SiteFinder::class)->getSiteByPageId($pageId);
    }

    #[Test]
    public function getSiteByPageIdUsesGivenRootLineForSiteRootPage(): void
    {
        // When the nested site root page is resolved with a root line leading to the main site
        $site = $this->get(SiteFinder::class)->getSiteByPageId(3, [['uid' => 1]]);

        // Then the given root line decides, not the site of the page itself
        self::assertSame('main', $site->getIdentifier());
    }

    #[Test]
    public function getSiteByPageIdWithoutMountPointParameterResolvesMountedSiteRoot(): void
    {
        // Given mount points are enabled and page 3 is mounted by page 9 below the main site
        $GLOBALS['TYPO3_CONF_VARS']['FE']['enable_mount_pids'] = true;

        // When the site root page 3 is resolved without its MP parameter
        $site = $this->get(SiteFinder::class)->getSiteByPageId(3);

        // Then its own site is found
        self::assertSame('nested', $site->getIdentifier());
    }

    #[Test]
    public function getSiteByPageIdWithMountPointParameterResolvesSiteOfMountPoint(): void
    {
        // Given mount points are enabled and page 3 is mounted by page 9 below the main site
        $GLOBALS['TYPO3_CONF_VARS']['FE']['enable_mount_pids'] = true;

        // When the site root page 3 is resolved with its MP parameter
        $site = $this->get(SiteFinder::class)->getSiteByPageId(3, null, '3-9');

        // Then the root line via the mount point decides, not the page itself
        self::assertSame('main', $site->getIdentifier());
    }

    #[Test]
    public function getSiteByPageWithMountPointParameterResolvesSiteOfMountPoint(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['FE']['enable_mount_pids'] = true;

        $site = $this->get(SiteFinder::class)->getSiteByPage(new Page(['uid' => 3, 'pid' => 2]), '3-9');

        self::assertSame('main', $site->getIdentifier());
    }

    public static function getSiteByPageIdResolvesSiteOfPageAncestryDataProvider(): iterable
    {
        yield 'site root page' => [1, false, 'main'];
        yield 'page below site root' => [2, false, 'main'];
        yield 'page below nested site root' => [4, false, 'nested'];
        yield 'deleted page, resolved with deleted pages' => [11, true, 'nested'];
        yield 'page new in a workspace' => [12, false, 'nested'];
    }

    #[DataProvider('getSiteByPageIdResolvesSiteOfPageAncestryDataProvider')]
    #[Test]
    public function getSiteByPageIdResolvesSiteOfPageAncestry(int $pageId, bool $includeDeleted, string $expectedSiteIdentifier): void
    {
        $ancestry = $this->get(PageAncestryResolver::class)->resolve($pageId, 0, $includeDeleted);
        $site = $this->get(SiteFinder::class)->getSiteByPageId($pageId, $ancestry);
        self::assertSame($expectedSiteIdentifier, $site->getIdentifier());
    }

    public static function getSiteByPageIdThrowsExceptionForPageAncestryDataProvider(): iterable
    {
        yield 'page below invalid nested site root' => [6, false];
        yield 'root level page without site' => [7, false];
        yield 'deleted page' => [11, false];
    }

    #[DataProvider('getSiteByPageIdThrowsExceptionForPageAncestryDataProvider')]
    #[Test]
    public function getSiteByPageIdThrowsExceptionIfPageAncestryHasNoValidSite(int $pageId, bool $includeDeleted): void
    {
        $ancestry = $this->get(PageAncestryResolver::class)->resolve($pageId, 0, $includeDeleted);
        $this->expectException(SiteNotFoundException::class);
        $this->get(SiteFinder::class)->getSiteByPageId($pageId, $ancestry);
    }

    #[Test]
    public function getSiteByPageIdDoesNotFindSiteOfDeletedPageWithoutPageAncestry(): void
    {
        $this->expectException(SiteNotFoundException::class);
        $this->get(SiteFinder::class)->getSiteByPageId(11);
    }
}
