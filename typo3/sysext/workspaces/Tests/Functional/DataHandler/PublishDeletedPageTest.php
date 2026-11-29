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

namespace TYPO3\CMS\Workspaces\Tests\Functional\DataHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\CMS\Workspaces\Service\WorkspaceService;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Publishes the deletion of page 3 from workspace 92, after records have been moved away from
 * the page in the workspace. In live, these records are located on page 3 until their move is
 * published, and they must not be deleted along with the page.
 *
 * Page tree in live: 1 > 2 > 3 > 4, 1 > 5 > 6, 7
 */
final class PublishDeletedPageTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_csv',
    ];

    private ActionService $actionService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnSubpage.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnMovedSubpage.csv');
        $this->switchUser(1);
        $this->actionService = new ActionService();
    }

    private function switchUser(int $userId): void
    {
        $this->get('cache.runtime')->flush();
        $backendUser = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $backendUser->setWorkspace(92);
        self::assertSame(92, $backendUser->workspace);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(92));
    }

    private function setUpNonAdminPublishers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/NonAdminPublishers.csv');
        $this->update('sys_workspace', 92, ['adminusers' => 'be_users_2,be_users_3']);
        foreach ([1, 2, 3, 4, 5] as $pageId) {
            $this->update('pages', $pageId, ['perms_everybody' => Permission::ALL]);
        }
    }

    /**
     * @return string[] Error log of the DataHandler
     */
    private function publish(array $commandMap): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commandMap);
        $dataHandler->process_cmdmap();
        return $dataHandler->errorLog;
    }

    /**
     * @return string[] Error log of the DataHandler
     */
    private function publishDeletionOfPage(int $pageId): array
    {
        return $this->publish(['pages' => [$pageId => $this->createSwapCommand('pages', $pageId)]]);
    }

    private function resolveVersionId(string $table, int $liveId): int
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['uid'], $table, ['t3ver_oid' => $liveId, 't3ver_wsid' => 92])
            ->fetchAssociative();
        self::assertIsArray($row, sprintf('No workspace version found for %s:%d', $table, $liveId));
        return (int)$row['uid'];
    }

    private function createSwapCommand(string $table, int $liveId): array
    {
        return ['version' => ['action' => 'swap', 'swapWith' => $this->resolveVersionId($table, $liveId)]];
    }

    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }

    private function fetchRecord(string $table, int $uid): ?array
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['*'], $table, ['uid' => $uid])
            ->fetchAssociative();
        return $row === false ? null : $row;
    }

    private function assertPageIsDeleted(int $pageId): void
    {
        self::assertNull($this->fetchRecord('pages', $pageId), sprintf('Page %d is deleted', $pageId));
    }

    private function assertLiveRecordIsOnPage(int $expectedPageId, string $table, int $uid): void
    {
        $record = $this->fetchRecord($table, $uid);
        self::assertIsArray($record, sprintf('%s:%d is not deleted', $table, $uid));
        self::assertSame(0, (int)$record['t3ver_wsid']);
        self::assertSame($expectedPageId, (int)$record['pid'], sprintf('%s:%d is on page %d', $table, $uid, $expectedPageId));
    }

    private function assertMoveIsPending(int $expectedPageId, string $table, int $uid): void
    {
        self::assertSame($expectedPageId, (int)$this->fetchRecord($table, $this->resolveVersionId($table, $uid))['pid']);
    }

    /**
     * @param string[] $errorLog
     */
    private function assertDeletionOfPageIsRefused(int $pageId, string $movedRecord, array $errorLog): void
    {
        self::assertStringContainsString(
            sprintf('The deletion of page %d can not be published before %s', $pageId, $movedRecord),
            implode("\n", $errorLog)
        );
        self::assertIsArray($this->fetchRecord('pages', $pageId), sprintf('Page %d is not deleted', $pageId));
        $this->resolveVersionId('pages', $pageId);
    }

    /**
     * @return list<array{tablename: string, recuid: int}>
     */
    private function fetchLogEntries(string $details): array
    {
        $rows = $this->getConnectionPool()->getConnectionForTable('sys_log')
            ->select(['tablename', 'recuid'], 'sys_log', ['details' => $details], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
        return array_map(static fn(array $row): array => ['tablename' => (string)$row['tablename'], 'recuid' => (int)$row['recuid']], $rows);
    }

    /**
     * @param string[] $errorLog
     */
    private function assertMoveCanNotBePublishedAlong(string $movedRecord, int $pageId, string $reason, array $errorLog): void
    {
        self::assertStringContainsString(
            sprintf('The move of %s can not be published along with the deletion of page %d: %s', $movedRecord, $pageId, $reason),
            implode("\n", $errorLog)
        );
    }

    #[Test]
    public function moveOfSubpageIsPublishedAlong(): void
    {
        $this->actionService->moveRecord('pages', 4, 5);
        $this->actionService->modifyRecord('tt_content', 11, ['header' => 'Changed in workspace']);
        $newPageId = (int)$this->actionService->createNewRecord('pages', 4, ['title' => 'New child', 'hidden' => 0])['pages'][0];
        $this->actionService->deleteRecord('pages', 3);
        $contentVersionId = $this->resolveVersionId('tt_content', 11);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'pages', 4);
        $this->assertLiveRecordIsOnPage(4, 'tt_content', 11);
        $contentVersion = $this->fetchRecord('tt_content', $contentVersionId);
        self::assertSame('Changed in workspace', $contentVersion['header'] ?? null, 'Changed content element is kept in workspace');
        self::assertSame(92, (int)$contentVersion['t3ver_wsid']);
        $newPage = $this->fetchRecord('pages', $newPageId);
        self::assertSame(4, (int)($newPage['pid'] ?? 0), 'New page is kept in workspace');
        self::assertSame(92, (int)$newPage['t3ver_wsid']);
    }

    #[Test]
    public function moveOfContentIsPublishedAlong(): void
    {
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);

        $this->actionService->publishRecord('pages', 3);

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', 10);
    }

    #[Test]
    public function inlineChildOfMovedContentIsPublishedAlong(): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $GLOBALS['BE_USER']->setWorkspace(0);
        $dataHandler->start([
            'tt_content' => ['NEW1' => ['pid' => 3, 'header' => 'Parent', 'tx_testirrecsv_hotels' => 'NEW2']],
            'tx_testirrecsv_hotel' => ['NEW2' => ['pid' => 3, 'title' => 'Child']],
        ], []);
        $dataHandler->process_datamap();
        $GLOBALS['BE_USER']->setWorkspace(92);
        $parentId = (int)$dataHandler->substNEWwithIDs['NEW1'];
        $childId = (int)$dataHandler->substNEWwithIDs['NEW2'];
        $this->actionService->moveRecord('tt_content', $parentId, 5);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', $parentId);
        $this->assertLiveRecordIsOnPage(5, 'tx_testirrecsv_hotel', $childId);
    }

    /**
     * Page 8 leaves the deleted subtree together with its moved parent page 4,
     * so its own move is not needed to keep it and stays in the workspace.
     */
    #[Test]
    public function moveBelowMovedSubpageStaysInWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageBelowMovedSubpage.csv');
        $this->actionService->moveRecord('pages', 4, 5);
        $this->actionService->moveRecord('pages', 8, 7);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'pages', 4);
        $this->assertLiveRecordIsOnPage(4, 'pages', 8);
        $this->assertMoveIsPending(7, 'pages', 8);
    }

    #[Test]
    public function moveOfContentOnSubpageMovedWithinDeletedPageIsPublishedAlong(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SecondSubpage.csv');
        $this->actionService->moveRecord('pages', 4, 9);
        $this->actionService->moveRecord('tt_content', 11, 5);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertPageIsDeleted(4);
        $this->assertPageIsDeleted(9);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', 11);
    }

    /**
     * Page 4 is moved to its sibling page 9, which is moved away itself.
     */
    #[Test]
    public function moveOfSubpageToMovedSubpageIsPublishedAlong(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SecondSubpage.csv');
        $this->actionService->moveRecord('pages', 4, 9);
        $this->actionService->moveRecord('pages', 9, 5);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'pages', 9);
        $this->assertLiveRecordIsOnPage(9, 'pages', 4);
    }

    /**
     * Page 4 is moved below its own subpage 8, which leaves the deleted page.
     */
    #[Test]
    public function movesOfSwappedParentAndChildPageArePublishedAlong(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageBelowMovedSubpage.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SecondSubpage.csv');
        $this->actionService->moveRecord('pages', 8, 5);
        $this->actionService->moveRecord('pages', 4, 8);
        $this->actionService->moveRecord('pages', 9, 4);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'pages', 8);
        $this->assertLiveRecordIsOnPage(8, 'pages', 4);
        $this->assertLiveRecordIsOnPage(4, 'pages', 9);
    }

    /**
     * Publishing the move of the translation alone would separate it from its parent record.
     */
    #[Test]
    public function deletionOfTranslatedPageIsRefusedIfMoveOfTranslatedContentIsPending(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedPageWithContent.csv');
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 13);

        $this->assertDeletionOfPageIsRefused(13, 'tt_content:14', $this->publishDeletionOfPage(13));

        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 14);
    }

    #[Test]
    public function translationOfPageIsKeptIfDeletionOfPageIsRefused(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedPageWithContent.csv');
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $this->actionService->moveRecord('pages', 4, $newPageId);
        $this->actionService->deleteRecord('pages', 3);

        $errorLog = $this->publish(['pages' => [
            13 => $this->createSwapCommand('pages', 13),
            3 => $this->createSwapCommand('pages', 3),
        ]]);

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        $this->assertLiveRecordIsOnPage(2, 'pages', 13);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 14);
        $this->resolveVersionId('pages', 13);
    }

    #[Test]
    public function translationOfPageIsDeletedWithPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedPageWithContent.csv');
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publish($this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92)));

        $this->assertPageIsDeleted(3);
        $this->assertPageIsDeleted(13);
        self::assertNull($this->fetchRecord('tt_content', 14));
        self::assertSame([], $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92));
    }

    public static function orderOfDeletedPagesDataProvider(): array
    {
        return [
            'old page first' => [[3, 5]],
            'new page first' => [[5, 3]],
        ];
    }

    /**
     * Content element 10 is deleted in the workspace with its new page, so it is deleted in
     * live as well, regardless of the order in which the deletions are published.
     *
     * @param int[] $pageIds
     */
    #[DataProvider('orderOfDeletedPagesDataProvider')]
    #[Test]
    public function contentMovedToDeletedPageIsDeletedWithItsLivePage(array $pageIds): void
    {
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->actionService->deleteRecord('pages', 5);
        $commandMap = [];
        foreach ($pageIds as $pageId) {
            $commandMap['pages'][$pageId] = $this->createSwapCommand('pages', $pageId);
        }

        self::assertSame([], $this->publish($commandMap));

        $this->assertPageIsDeleted(3);
        $this->assertPageIsDeleted(5);
        self::assertNull($this->fetchRecord('tt_content', 10));
    }

    /**
     * Page 5 is not deleted in live as long as its deletion is not published, and it is
     * back when this deletion is discarded.
     */
    #[Test]
    public function contentMovedToPageWithPendingDeletionIsPublishedAlong(): void
    {
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->actionService->deleteRecord('pages', 5);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', 10);
        $this->actionService->clearWorkspaceRecord('pages', 5);
        $this->assertLiveRecordIsOnPage(1, 'pages', 5);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', 10);
    }

    /**
     * The deletion of page 5 is refused, because page 6 is moved to a page new in the workspace.
     */
    #[Test]
    public function contentMovedToPageWhoseDeletionIsRefusedIsPublishedAlong(): void
    {
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $this->actionService->moveRecord('pages', 6, $newPageId);
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->actionService->deleteRecord('pages', 5);

        $errorLog = $this->publish(['pages' => [
            3 => $this->createSwapCommand('pages', 3),
            5 => $this->createSwapCommand('pages', 5),
        ]]);

        $this->assertDeletionOfPageIsRefused(5, 'pages:6', $errorLog);
        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'tt_content', 10);
    }

    /**
     * Page 6 is moved into the deleted subtree in the workspace. As long as this move is
     * not published, page 6 is not deleted in live, and neither is content element 10.
     */
    #[Test]
    public function contentMovedToPageMovedIntoDeletedPageIsPublishedAlongIfThatMoveIsNotPublished(): void
    {
        $this->actionService->moveRecord('tt_content', 10, 6);
        $this->actionService->moveRecord('pages', 6, 4);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(5, 'pages', 6);
        $this->assertLiveRecordIsOnPage(6, 'tt_content', 10);
        $this->assertMoveIsPending(4, 'pages', 6);
        $this->actionService->clearWorkspaceRecord('pages', 6);
        $this->assertLiveRecordIsOnPage(5, 'pages', 6);
        $this->assertLiveRecordIsOnPage(6, 'tt_content', 10);
    }

    #[Test]
    public function contentMovedToPageMovedIntoDeletedPageIsDeletedWithThatPage(): void
    {
        $this->actionService->moveRecord('tt_content', 10, 6);
        $this->actionService->moveRecord('pages', 6, 4);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publish(['pages' => [
            3 => $this->createSwapCommand('pages', 3),
            6 => $this->createSwapCommand('pages', 6),
        ]]));

        $this->assertPageIsDeleted(3);
        $this->assertPageIsDeleted(6);
        self::assertNull($this->fetchRecord('tt_content', 10));
    }

    #[Test]
    public function deletionIsRefusedIfMoveOfPageIntoDeletedPageIsNotPublished(): void
    {
        $this->update('sys_workspace', 92, ['publish_access' => WorkspaceService::PUBLISH_ACCESS_ONLY_IN_PUBLISH_STAGE]);
        $this->actionService->moveRecord('tt_content', 10, 6);
        $this->actionService->moveRecord('pages', 6, 4);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', $this->resolveVersionId('pages', 3), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);
        $this->update('tt_content', $this->resolveVersionId('tt_content', 10), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);

        $errorLog = $this->publish(['pages' => [
            3 => $this->createSwapCommand('pages', 3),
            6 => $this->createSwapCommand('pages', 6),
        ]]);

        $this->assertDeletionOfPageIsRefused(3, 'tt_content:10', $errorLog);
        $this->assertLiveRecordIsOnPage(5, 'pages', 6);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertMoveIsPending(6, 'tt_content', 10);
    }

    #[Test]
    public function contentMovedToPageDeletedInLiveIsDeletedWithItsLivePage(): void
    {
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->actionService->deleteRecord('pages', 5);

        self::assertSame([], $this->publishDeletionOfPage(5));
        self::assertSame([], $this->publishDeletionOfPage(3));

        $this->assertPageIsDeleted(3);
        self::assertNull($this->fetchRecord('tt_content', 10));
    }

    #[Test]
    public function deletionIsRefusedIfMoveIsNotInPublishStage(): void
    {
        $this->update('sys_workspace', 92, ['publish_access' => WorkspaceService::PUBLISH_ACCESS_ONLY_IN_PUBLISH_STAGE]);
        $this->actionService->moveRecord('pages', 4, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', $this->resolveVersionId('pages', 3), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);

        $errorLog = $this->publish($this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92));

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        $this->assertMoveCanNotBePublishedAlong('pages:4', 3, 'Records in workspace #92 can only be published when in "Publish" stage', $errorLog);
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertMoveIsPending(5, 'pages', 4);
    }

    #[Test]
    public function moveStaysInWorkspaceIfDeletionIsNotInPublishStage(): void
    {
        $this->update('sys_workspace', 92, ['publish_access' => WorkspaceService::PUBLISH_ACCESS_ONLY_IN_PUBLISH_STAGE]);
        $this->actionService->moveRecord('pages', 4, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', $this->resolveVersionId('pages', 4), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);

        self::assertNotSame([], $this->publishDeletionOfPage(3));

        $this->assertLiveRecordIsOnPage(2, 'pages', 3);
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertMoveIsPending(5, 'pages', 4);
    }

    /**
     * The move of content element 10 could be published, but not the one of page 4.
     */
    #[Test]
    public function deletionIsRefusedIfUserMayNotEditMovedSubpage(): void
    {
        $this->setUpNonAdminPublishers();
        $this->actionService->moveRecord('pages', 4, 5);
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', 4, ['perms_everybody' => Permission::PAGE_SHOW]);
        $this->switchUser(2);

        $errorLog = $this->publishDeletionOfPage(3);

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        $this->assertMoveCanNotBePublishedAlong('pages:4', 3, 'Error: You cannot swap versions for record pages:4 you do not have access to edit', $errorLog);
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertMoveIsPending(5, 'pages', 4);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertMoveIsPending(5, 'tt_content', 10);
    }

    #[Test]
    public function deletionIsRefusedIfUserMayNotModifyTableOfMovedRecord(): void
    {
        $this->setUpNonAdminPublishers();
        $this->actionService->moveRecord('tt_content', 10, 5);
        $this->actionService->deleteRecord('pages', 3);
        $this->switchUser(3);

        $errorLog = $this->publishDeletionOfPage(3);

        $this->assertDeletionOfPageIsRefused(3, 'tt_content:10', $errorLog);
        $this->assertMoveCanNotBePublishedAlong('tt_content:10', 3, 'You are not allowed to modify records of table "tt_content"', $errorLog);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertMoveIsPending(5, 'tt_content', 10);
    }

    #[Test]
    public function deletionIsRefusedIfRecordIsMovedToPageNewInWorkspace(): void
    {
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $this->actionService->moveRecord('pages', 4, $newPageId);
        $this->actionService->moveRecord('tt_content', 10, $newPageId);
        $this->actionService->deleteRecord('pages', 3);

        $errorLog = $this->publishDeletionOfPage(3);

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        $this->assertMoveCanNotBePublishedAlong('pages:4', 3, sprintf('Page %d is new in the workspace and is not published as well', $newPageId), $errorLog);
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertMoveIsPending($newPageId, 'pages', 4);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertMoveIsPending($newPageId, 'tt_content', 10);
    }

    #[Test]
    public function moveToPageNewInWorkspaceIsPublishedAlongIfThisPageIsPublished(): void
    {
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $this->actionService->moveRecord('pages', 4, $newPageId);
        $this->actionService->moveRecord('tt_content', 10, $newPageId);
        $this->actionService->deleteRecord('pages', 3);

        self::assertSame([], $this->publish(['pages' => [
            3 => $this->createSwapCommand('pages', 3),
            $newPageId => ['version' => ['action' => 'swap', 'swapWith' => $newPageId]],
        ]]));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(1, 'pages', $newPageId);
        $this->assertLiveRecordIsOnPage($newPageId, 'pages', 4);
        $this->assertLiveRecordIsOnPage($newPageId, 'tt_content', 10);
    }

    #[Test]
    public function requestedMoveStaysInWorkspaceIfItsNewPageIsNotPublished(): void
    {
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $this->actionService->moveRecord('pages', 4, $newPageId);
        $this->actionService->moveRecord('tt_content', 10, $newPageId);
        $this->actionService->deleteRecord('pages', 3);

        $errorLog = $this->publish([
            'pages' => [
                3 => $this->createSwapCommand('pages', 3),
                4 => $this->createSwapCommand('pages', 4),
            ],
            'tt_content' => [10 => $this->createSwapCommand('tt_content', 10)],
        ]);

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        self::assertSame(
            [['tablename' => 'pages', 'recuid' => 4], ['tablename' => 'tt_content', 'recuid' => 10]],
            $this->fetchLogEntries('The move of {table}:{uid} was not published, because it depends on the deletion of page {deletedPageId}')
        );
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertMoveIsPending($newPageId, 'pages', 4);
        $this->assertLiveRecordIsOnPage(3, 'tt_content', 10);
        $this->assertMoveIsPending($newPageId, 'tt_content', 10);
    }

    /**
     * Page 4 is moved below its own subpage 8, whose move is not in the publish stage.
     */
    #[Test]
    public function requestedMoveStaysInWorkspaceIfMoveOfItsNewParentPageIsNotPublished(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageBelowMovedSubpage.csv');
        $this->update('sys_workspace', 92, ['publish_access' => WorkspaceService::PUBLISH_ACCESS_ONLY_IN_PUBLISH_STAGE]);
        $this->actionService->moveRecord('pages', 8, 5);
        $this->actionService->moveRecord('pages', 4, 8);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', $this->resolveVersionId('pages', 3), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);
        $this->update('pages', $this->resolveVersionId('pages', 4), ['t3ver_stage' => StagesService::STAGE_PUBLISH_ID]);

        $errorLog = $this->publish($this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92));

        $this->assertDeletionOfPageIsRefused(3, 'pages:4', $errorLog);
        $this->assertLiveRecordIsOnPage(3, 'pages', 4);
        $this->assertLiveRecordIsOnPage(4, 'pages', 8);
    }

    #[Test]
    public function translationOfPageIsDeletedWithPageByUserWithoutDeletePermission(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedPageWithContent.csv');
        $this->setUpNonAdminPublishers();
        // Versions of workspace 91 are discarded along with the live page
        $this->update('sys_workspace', 91, ['adminusers' => 'be_users_2']);
        foreach ([1, 2, 3, 4, 5, 13] as $pageId) {
            $this->update('pages', $pageId, ['perms_everybody' => Permission::ALL & ~Permission::PAGE_DELETE]);
        }
        $this->actionService->deleteRecord('pages', 3);
        $this->switchUser(2);

        $this->publish($this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92));

        $this->assertPageIsDeleted(3);
        $this->assertPageIsDeleted(13);
    }

    #[Test]
    public function entireWorkspaceIsPublishedByNonAdmin(): void
    {
        $this->setUpNonAdminPublishers();
        $newPageId = (int)$this->actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $newContentId = (int)$this->actionService->createNewRecord('tt_content', $newPageId, ['header' => 'New in workspace'])['tt_content'][0];
        $this->actionService->moveRecord('pages', 4, $newPageId);
        $this->actionService->moveRecord('tt_content', 10, $newPageId);
        $this->actionService->deleteRecord('pages', 3);
        $this->update('pages', $newPageId, ['perms_everybody' => Permission::ALL]);
        $this->switchUser(2);

        self::assertSame([], $this->publish($this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92)));

        $this->assertPageIsDeleted(3);
        $this->assertLiveRecordIsOnPage(1, 'pages', $newPageId);
        $this->assertLiveRecordIsOnPage($newPageId, 'tt_content', $newContentId);
        $this->assertLiveRecordIsOnPage($newPageId, 'pages', 4);
        $this->assertLiveRecordIsOnPage($newPageId, 'tt_content', 10);
    }
}
