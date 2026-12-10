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

namespace TYPO3\CMS\Backend\Tests\Functional\Search\LiveSearch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Search\LiveSearch\PageRecordProvider;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\DemandProperty;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\DemandPropertyName;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\SearchDemand;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageRecordProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    #[Test]
    public function liveSearchFindsInMountPageForNonAdmin(): void
    {
        self::assertGreaterThan(0, $this->countForBackendUser(2, 'InMountPage'));
    }

    private function countForBackendUser(int $userUid, string $query, int $workspaceId = 0): int
    {
        $backendUser = $this->setUpBackendUser($userUid);
        $backendUser->workspace = $workspaceId;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $searchDemand = new SearchDemand([
            new DemandProperty(DemandPropertyName::query, $query),
        ]);
        return $this->get(PageRecordProvider::class)->count($searchDemand);
    }

    #[Test]
    public function liveSearchExcludesOutOfMountPageForNonAdmin(): void
    {
        self::assertSame(0, $this->countForBackendUser(2, 'OutOfMountPage'));
    }

    #[Test]
    public function liveSearchExcludesShowablePageForNonAdminWithoutPageMounts(): void
    {
        self::assertSame(0, $this->countForBackendUser(3, 'OutOfMountChildPage'));
    }

    #[Test]
    public function liveSearchFindsOutOfMountPageForAdmin(): void
    {
        self::assertGreaterThan(0, $this->countForBackendUser(1, 'OutOfMountPage'));
    }

    #[Test]
    public function editActionOpensPageInPageModuleContext(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $searchDemand = new SearchDemand([
            new DemandProperty(DemandPropertyName::query, 'InMountPage'),
        ]);

        $resultItems = $this->get(PageRecordProvider::class)->find($searchDemand);

        $actions = json_decode(json_encode($resultItems[0]), true)['actions'];
        $editAction = array_values(array_filter($actions, static fn(array $action): bool => $action['identifier'] === 'edit'))[0];
        self::assertStringContainsString('module=web_layout', $editAction['url']);
    }

    #[Test]
    public function liveSearchFindsPageBelowNewWorkspacePageForNonAdminInWorkspace(): void
    {
        self::assertSame(1, $this->countForBackendUser(2, 'BelowWorkspacePage', 1));
    }

    public static function liveSearchMatchesLikeWildcardsLiterallyDataProvider(): array
    {
        return [
            'underscore' => ['under_scored'],
            'percent sign' => ['100%'],
        ];
    }

    #[DataProvider('liveSearchMatchesLikeWildcardsLiterallyDataProvider')]
    #[Test]
    public function liveSearchMatchesLikeWildcardsLiterally(string $query): void
    {
        self::assertSame(1, $this->countForBackendUser(1, $query));
    }

    /**
     * "InMountPage" (uid 10) lives inside the editor's page mount (page 1). "OutOfMountPage"
     * (uid 20) grants SHOW to everybody but lives outside the mount. Editor (uid 2) is a non-admin
     * with page 1 as DB mount; the out-of-mount page must not be found (the count path must apply
     * the same page-id restriction as the find path). Editor (uid 3) has no page mounts at all;
     * "OutOfMountChildPage" (uid 21, below page 20) grants SHOW to everybody but must not be found.
     * "BelowWorkspacePage" (uid 13) lies below "InMountWorkspacePage" (uid 12), both only exist
     * in workspace 1.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageRecordProviderAccess.csv');
    }
}
