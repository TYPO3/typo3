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

namespace TYPO3\CMS\Backend\Tests\Functional\Utility;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\PagePathRenderer;
use TYPO3\CMS\Core\Domain\Page;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Pins the behaviour of BackendUtility::BEgetRootLine() and the rootline based
 * BackendUserAuthentication::isInWebMount() a replacement has to match.
 */
final class BackendUtilityRootLineTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RootLine.csv');
    }

    #[Test]
    #[IgnoreDeprecations]
    public function rootLineIsOrderedFromPageButKeyedFromRootIncludingVirtualTreeRoot(): void
    {
        $this->setUpBackendUser(1);
        self::assertSame([3 => 3, 2 => 2, 1 => 1, 0 => 0], $this->uids(BackendUtility::BEgetRootLine(3)));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function deletedAncestorEndsRootLineWithoutVirtualTreeRoot(): void
    {
        $this->setUpBackendUser(1);
        self::assertSame([0 => 5], $this->uids(BackendUtility::BEgetRootLine(5)));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function deletedAncestorIsIncludedWithoutDeleteClause(): void
    {
        $this->setUpBackendUser(1);
        self::assertSame([3 => 5, 2 => 4, 1 => 1, 0 => 0], $this->uids(BackendUtility::BEgetRootLine(5, '', false, [], false)));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function clauseEndsRootLineAtFirstNonMatchingAncestor(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        $clause = ' AND ' . $backendUser->getPagePermsClause(Permission::PAGE_SHOW);
        self::assertSame([0 => 7], $this->uids(BackendUtility::BEgetRootLine(7, $clause)));
    }

    #[Test]
    public function pageIsInWebMountIfAllPagesUpToTheMountAreReadable(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        self::assertSame(1, $backendUser->isInWebMount(3));
    }

    #[Test]
    public function readablePageIsNotInWebMountIfAnAncestorIsUnreadable(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        self::assertNull($backendUser->isInWebMount(7));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function workspaceOverlayFollowsMovedPage(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->workspace = 1;
        $rootLine = BackendUtility::BEgetRootLine(3, '', true);
        self::assertSame([3 => 3, 2 => 6, 1 => 1, 0 => 0], $this->uids($rootLine));
        self::assertSame(6, (int)$rootLine[3]['pid']);
        self::assertSame(2, (int)$rootLine[3]['_ORIG_pid']);
        self::assertSame(4, (int)$rootLine[3]['t3ver_state']);
    }

    #[Test]
    #[IgnoreDeprecations]
    public function withoutWorkspaceOverlayLivePositionIsUsed(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->workspace = 1;
        self::assertSame([3 => 3, 2 => 2, 1 => 1, 0 => 0], $this->uids(BackendUtility::BEgetRootLine(3)));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function workspaceDeletePlaceholderAncestorStaysInRootLine(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->workspace = 1;
        $rootLine = BackendUtility::BEgetRootLine(9, '', true);
        self::assertSame([3 => 9, 2 => 2, 1 => 1, 0 => 0], $this->uids($rootLine));
        self::assertSame(2, (int)$rootLine[2]['t3ver_state']);
    }

    #[Test]
    #[IgnoreDeprecations]
    public function pageCreatedInWorkspaceIsResolvedFromLive(): void
    {
        $this->setUpBackendUser(1);
        self::assertSame([4 => 12, 3 => 3, 2 => 2, 1 => 1, 0 => 0], $this->uids(BackendUtility::BEgetRootLine(12)));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function permissionsAreEvaluatedOnLiveAncestorInWorkspace(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        $backendUser->workspace = 1;
        $clause = ' AND ' . $backendUser->getPagePermsClause(Permission::PAGE_SHOW);
        self::assertSame([0 => 7], $this->uids(BackendUtility::BEgetRootLine(7, $clause, true)));
        self::assertNull($backendUser->isInWebMount(7));
    }

    public static function pagePathIsRenderedAsRecordPathDataProvider(): iterable
    {
        yield 'page' => [1, 0, 3, false, '/Root/Sub/SubSub/'];
        yield 'virtual tree root' => [1, 0, 0, false, '/'];
        yield 'missing page' => [1, 0, 4711, false, '/'];
        yield 'page below deleted page' => [1, 0, 5, false, '/Below deleted/'];
        yield 'translated page' => [1, 0, 14, false, '/Root/Sub translated/'];
        yield 'page shown to admin' => [1, 0, 7, true, '/Root/Restricted/Below restricted/'];
        yield 'pages shown to editor' => [2, 0, 3, true, '/Root/Sub/SubSub/'];
        yield 'page below page not shown to editor' => [2, 0, 7, true, '/Below restricted/'];
        yield 'page not shown to editor' => [2, 0, 6, true, '/'];
        yield 'page not shown to editor without restriction' => [2, 0, 7, false, '/Root/Restricted/Below restricted/'];
        yield 'page moved in workspace' => [1, 1, 3, false, '/Root/Restricted readable in workspace/SubSub moved below Restricted/'];
        yield 'page new in workspace' => [1, 1, 12, false, '/Root/Restricted readable in workspace/SubSub moved below Restricted/New in workspace/'];
        yield 'page below page deleted in workspace' => [1, 1, 9, false, '/Root/Sub deleted/Below workspace-deleted/'];
        yield 'page below page not shown to editor in workspace' => [2, 1, 7, true, '/Below restricted/'];
        yield 'workspace version of page' => [1, 1, 13, false, '/Root/Restricted readable in workspace/'];
    }

    #[DataProvider('pagePathIsRenderedAsRecordPathDataProvider')]
    #[Test]
    #[IgnoreDeprecations]
    public function pagePathIsRenderedAsRecordPath(int $backendUserId, int $workspaceId, int $pageId, bool $shownToUser, string $expected): void
    {
        $backendUser = $this->setUpBackendUser($backendUserId);
        $backendUser->workspace = $workspaceId;
        $resolver = $this->get(PageAncestryResolver::class);
        $pagePath = $shownToUser
            ? $resolver->resolveShownPath($backendUser, $pageId)
            : $resolver->resolvePath($pageId, $workspaceId);
        $clause = $shownToUser ? $backendUser->getPagePermsClause(Permission::PAGE_SHOW) : '';
        self::assertSame($expected, $this->get(PagePathRenderer::class)->renderText($pagePath));
        self::assertSame($expected, BackendUtility::getRecordPath($pageId, $clause, 1000));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function pagePathTitlesAreLimited(): void
    {
        $this->setUpBackendUser(1);
        $pagePath = $this->get(PageAncestryResolver::class)->resolvePath(3, 0);
        self::assertSame('/Roo.../Sub/Sub.../', $this->get(PagePathRenderer::class)->renderText($pagePath, 3));
        self::assertSame('/Roo.../Sub/Sub.../', BackendUtility::getRecordPath(3, '', 3));
    }

    #[Test]
    public function pagePathIsCompleteIfItStartsOnTheRootLevel(): void
    {
        $backendUser = $this->setUpBackendUser(2);
        $resolver = $this->get(PageAncestryResolver::class);
        self::assertTrue($resolver->resolvePath(3, 0)->isComplete());
        self::assertSame([1, 2, 3], array_map(static fn(Page $page): int => $page->getUid(), $resolver->resolvePath(3, 0)->getPages()));
        self::assertFalse($resolver->resolvePath(5, 0)->isComplete());
        self::assertFalse($resolver->resolveShownPath($backendUser, 7)->isComplete());
        self::assertCount(1, $resolver->resolveShownPath($backendUser, 7));
    }

    /**
     * @return array<int, int>
     */
    private function uids(array $rootLine): array
    {
        return array_map(static fn(array $page): int => (int)$page['uid'], $rootLine);
    }
}
