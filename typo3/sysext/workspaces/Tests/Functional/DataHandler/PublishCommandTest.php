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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\DataHandler\CommandMap;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PublishCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    private function setUpWorkspace(int $workspaceId): ActionService
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $backendUser->workspace = $workspaceId;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));
        return new ActionService();
    }

    private function resolveVersionId(string $table, int $liveId, int $workspaceId): int
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['uid'], $table, ['t3ver_oid' => $liveId, 't3ver_wsid' => $workspaceId])
            ->fetchAssociative();
        self::assertIsArray($row, sprintf('no workspace version found for %s:%d', $table, $liveId));
        return (int)$row['uid'];
    }

    private function fetchRecord(string $table, int $uid): ?array
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['*'], $table, ['uid' => $uid])
            ->fetchAssociative();
        return $row === false ? null : $row;
    }

    private function createSwapCommand(string $table, int $liveId): array
    {
        return ['version' => ['action' => 'swap', 'swapWith' => $this->resolveVersionId($table, $liveId, 92)]];
    }

    private function publishRecord(string $table, int $liveId): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [$table => [$liveId => $this->createSwapCommand($table, $liveId)]]);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * The record is soft deleted in live, so it can be restored, and no version is left.
     */
    private function assertDeletedInLiveOnPage(string $table, int $uid, int $pid): void
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder->select('uid', 'pid', 'deleted', 't3ver_wsid', 't3ver_oid')
            ->from($table)
            ->where($queryBuilder->expr()->or(
                $queryBuilder->expr()->eq('uid', $uid),
                $queryBuilder->expr()->eq('t3ver_oid', $uid)
            ))
            ->executeQuery()
            ->fetchAllAssociative();
        self::assertSame(
            [['uid' => $uid, 'pid' => $pid, 'deleted' => 1, 't3ver_wsid' => 0, 't3ver_oid' => 0]],
            array_map(static fn(array $row): array => array_map(intval(...), $row), $rows),
            sprintf('%s:%d is deleted in live on page %d', $table, $uid, $pid)
        );
    }

    /**
     * The delete placeholder is published last, whatever its position in the command map,
     * so deleting the live page recursively does not delete the subpage moved away from it.
     */
    #[Test]
    public function subpageMovedAwayFromDeletedPageIsKept(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $actionService->moveRecord('pages', 4, 5);
        $actionService->deleteRecord('pages', 3);

        $actionService->publishRecords(['pages' => [3, 4]], false);

        self::assertNull($this->fetchRecord('pages', 3), 'Page 3 is deleted');
        $subpage = $this->fetchRecord('pages', 4);
        self::assertIsArray($subpage, 'Subpage is not deleted');
        self::assertSame(5, (int)$subpage['pid']);
        self::assertSame(0, (int)$subpage['t3ver_wsid']);
    }

    #[Test]
    public function contentMovedAwayFromDeletedPageIsKept(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnSubpage.csv');
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 3);

        $actionService->publishRecords(['pages' => [3], 'tt_content' => [10]], false);

        self::assertNull($this->fetchRecord('pages', 3), 'Page 3 is deleted');
        $content = $this->fetchRecord('tt_content', 10);
        self::assertIsArray($content, 'Content element is not deleted');
        self::assertSame(5, (int)$content['pid']);
        self::assertSame(0, (int)$content['t3ver_wsid']);
    }

    /**
     * Page 4 is located below page 3, both are deleted.
     */
    #[Test]
    public function contentMovedAwayFromNestedDeletedPagesIsKept(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnMovedSubpage.csv');
        $actionService->moveRecord('tt_content', 11, 5);
        $actionService->deleteRecord('pages', 4);
        $actionService->deleteRecord('pages', 3);

        $actionService->publishRecords(['pages' => [3, 4], 'tt_content' => [11]], false);

        self::assertNull($this->fetchRecord('pages', 3), 'Page 3 is deleted');
        self::assertNull($this->fetchRecord('pages', 4), 'Page 4 is deleted');
        self::assertSame(5, (int)($this->fetchRecord('tt_content', 11)['pid'] ?? 0));
    }

    /**
     * The move is processed before the deletion of page 3. Page 5 has been deleted in live
     * meanwhile, so the content element is deleted on page 5, as if the move had been
     * published before that deletion.
     */
    #[Test]
    public function contentMovedToPageDeletedInLiveIsDeletedOnThatPage(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnSubpage.csv');
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 3);
        $GLOBALS['BE_USER']->workspace = 0;
        $actionService->deleteRecord('pages', 5);
        $GLOBALS['BE_USER']->workspace = 92;

        $actionService->publishRecords(['pages' => [3], 'tt_content' => [10]], false);

        self::assertNull($this->fetchRecord('pages', 3), 'Page 3 is deleted');
        $this->assertDeletedInLiveOnPage('tt_content', 10, 5);
    }

    /**
     * The changed file reference of page 4 depends on the deletion of page 4, publishing it
     * publishes the deletion along with it, so it goes with the page deletions.
     */
    #[Test]
    public function recordsDependingOnPageDeletionsAreSeparatedWithThem(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file.csv');
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid' => 1, 'pid' => 4, 'uid_local' => 1, 'uid_foreign' => 4, 'tablenames' => 'pages', 'fieldname' => 'media',
        ]);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['media' => 1], ['uid' => 4]);
        $this->get(ReferenceIndex::class)->updateRefIndexTable('pages', 4);
        $actionService->modifyRecord('sys_file_reference', 1, ['title' => 'Changed in workspace']);
        $actionService->modifyRecord('tt_content', 1, ['header' => 'Changed in workspace']);
        $actionService->deleteRecord('pages', 4);
        $pageDeletion = [4 => $this->createSwapCommand('pages', 4)];
        $fileReferencePublish = [1 => $this->createSwapCommand('sys_file_reference', 1)];
        $contentPublish = [1 => $this->createSwapCommand('tt_content', 1)];

        $steps = $this->get(CommandMap::class)->separatePageDeletionsWithDependencies([
            'pages' => $pageDeletion,
            'sys_file_reference' => $fileReferencePublish,
            'tt_content' => $contentPublish,
        ], 92);

        self::assertSame(
            [
                ['pages' => [], 'sys_file_reference' => [], 'tt_content' => $contentPublish],
                ['pages' => $pageDeletion, 'sys_file_reference' => $fileReferencePublish],
            ],
            $steps
        );
    }

    /**
     * The deletion of page 5 is published before the move, as when publishing record by record.
     * The move is published and the content element is deleted along with it, as if the move had
     * been published before the deletion.
     */
    #[Test]
    public function contentMovedToPageWhoseDeletionIsPublishedFirstIsDeletedOnThatPage(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnSubpage.csv');
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 5);

        $this->publishRecord('pages', 5);
        $this->publishRecord('tt_content', 10);

        self::assertNull($this->fetchRecord('pages', 5), 'Page 5 is deleted');
        $this->assertDeletedInLiveOnPage('tt_content', 10, 5);
    }

    /**
     * Page 5 is deleted by another editor in live. The move of page 4 is published and page 4
     * is deleted with its content, as with a recursive deletion of page 5.
     */
    #[Test]
    public function subpageMovedToPageDeletedInLiveIsDeletedWithItsContent(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnMovedSubpage.csv');
        $actionService->moveRecord('pages', 4, 5);
        $GLOBALS['BE_USER']->workspace = 0;
        $actionService->deleteRecord('pages', 5);
        $GLOBALS['BE_USER']->workspace = 92;

        $this->publishRecord('pages', 4);

        $this->assertDeletedInLiveOnPage('pages', 4, 5);
        $this->assertDeletedInLiveOnPage('tt_content', 11, 4);
    }

    #[Test]
    public function pageDeletionsAreOrderedBehindTheCommandsOfAllTables(): void
    {
        $actionService = $this->setUpWorkspace(92);
        $actionService->modifyRecord('tt_content', 1, ['header' => 'Changed in workspace']);
        $actionService->modifyRecord('pages', 6, ['title' => 'Changed in workspace']);
        $actionService->deleteRecord('pages', 3);
        $actionService->deleteRecord('pages', 5);
        $contentPublish = $this->createSwapCommand('tt_content', 1);
        $changedPagePublish = $this->createSwapCommand('pages', 6);
        $firstPageDeletion = $this->createSwapCommand('pages', 3);
        $secondPageDeletion = $this->createSwapCommand('pages', 5);

        $commandMap = $this->get(CommandMap::class)->process([
            'pages' => [
                3 => $firstPageDeletion,
                5 => $secondPageDeletion,
                6 => $changedPagePublish,
            ],
            'tt_content' => [1 => $contentPublish],
        ], 92);

        self::assertSame(
            [
                'tt_content' => [1 => $contentPublish],
                'pages' => [
                    6 => $changedPagePublish,
                    3 => $firstPageDeletion,
                    5 => $secondPageDeletion,
                ],
            ],
            $commandMap
        );
    }
}
