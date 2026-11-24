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
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\WebMountSiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WebMountSiteFinderTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WebMountSiteFinderTestImport.csv');
        $sites = [
            'site-a' => 2,
            'nested' => 4,
            'site-b' => 6,
            'site-c' => 9,
            'site-d' => 11,
        ];
        foreach ($sites as $identifier => $rootPageId) {
            $this->writeSiteConfiguration(
                $identifier,
                $this->buildSiteConfiguration($rootPageId, 'https://' . $identifier . '.example.com/'),
                [$this->buildDefaultLanguageConfiguration('EN', '/')]
            );
        }
    }

    #[Test]
    public function getSitesForBackendUserReturnsAllSitesForAdmin(): void
    {
        $backendUser = $this->setUpBackendUser(1);

        $identifiers = array_keys($this->createSubject()->getSitesForBackendUser($backendUser));
        sort($identifiers);

        self::assertSame(['nested', 'site-a', 'site-b', 'site-c', 'site-d'], $identifiers);
    }

    public static function getSitesForBackendUserReturnsSitesOfWebMountsDataProvider(): iterable
    {
        yield 'no web mount' => [[], []];
        yield 'web mount above site roots' => [[1], ['nested', 'site-a', 'site-b']];
        yield 'web mount on a site root' => [[6], ['site-b']];
        yield 'web mount below a site root' => [[7], ['site-b']];
        yield 'web mount in a site above a nested site root' => [[3], ['nested', 'site-a']];
        yield 'web mount on a nested site root' => [[4], ['nested']];
        yield 'web mount below a nested site root' => [[5], ['nested']];
        yield 'web mount outside any site' => [[8], []];
        yield 'site root below the web mount without read access' => [[10], []];
        yield 'several web mounts' => [[7, 5], ['nested', 'site-b']];
    }

    /**
     * @param list<int> $webMounts
     * @param list<string> $expectedIdentifiers
     */
    #[DataProvider('getSitesForBackendUserReturnsSitesOfWebMountsDataProvider')]
    #[Test]
    public function getSitesForBackendUserReturnsSitesOfWebMounts(array $webMounts, array $expectedIdentifiers): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')
            ->update('be_users', ['db_mountpoints' => implode(',', $webMounts)], ['uid' => 2]);
        $backendUser = $this->setUpBackendUser(2);

        $identifiers = array_keys($this->createSubject()->getSitesForBackendUser($backendUser));
        sort($identifiers);

        self::assertSame($expectedIdentifiers, $identifiers);
    }

    /**
     * In the workspace, the root page of site B is moved out of the web mount and the root
     * page of site C is moved below it. In live, the web mount gives access to site B instead.
     */
    #[Test]
    public function getSitesForBackendUserFollowsSiteRootPagesMovedInWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WebMountSiteFinderTestWorkspaceImport.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')
            ->update('be_users', ['db_mountpoints' => '1'], ['uid' => 2]);
        $backendUser = $this->setUpBackendUser(2);
        $backendUser->workspace = 1;

        $identifiers = array_keys($this->createSubject()->getSitesForBackendUser($backendUser));
        sort($identifiers);

        self::assertSame(['nested', 'site-a', 'site-c'], $identifiers);
    }

    private function createSubject(): WebMountSiteFinder
    {
        return new WebMountSiteFinder($this->get(SiteFinder::class), $this->get(ConnectionPool::class));
    }
}
