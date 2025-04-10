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
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\DataHandler\CommandMap;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Scenarios for the "publish" command, which is keyed by the versioned record uid.
 * The dependency resolution in \TYPO3\CMS\Workspaces\DataHandler\CommandMap and the
 * whole \TYPO3\CMS\Workspaces\Dependency namespace address records by their versioned
 * uid as well, so no id mapping happens in between. These tests pin that invariant.
 */
final class PublishCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_csv',
        'typo3/sysext/workspaces/Tests/Functional/Fixtures/Extensions/test_workspace_dependencies',
    ];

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

    private function publish(array $commandMap): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commandMap);
        $dataHandler->process_cmdmap();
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

    private function publishRecord(string $table, int $liveId, bool $legacyCommand): void
    {
        $commandMap = [$table => [$this->resolveVersionId($table, $liveId, 92) => ['publish' => []]]];
        if ($legacyCommand) {
            $commandMap = [$table => [$liveId => ['version' => ['action' => 'swap', 'swapWith' => $this->resolveVersionId($table, $liveId, 92)]]]];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commandMap);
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

    #[Test]
    public function changedRecordIsPublishedByItsVersionedUid(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $actionService->modifyRecord('tt_content', 1, ['header' => 'Changed in workspace']);
        $versionId = $this->resolveVersionId('tt_content', 1, 91);

        $this->publish(['tt_content' => [$versionId => ['publish' => []]]]);

        $liveRecord = $this->fetchRecord('tt_content', 1);
        self::assertSame('Changed in workspace', $liveRecord['header']);
        self::assertSame(0, (int)$liveRecord['t3ver_wsid']);
    }

    /**
     * New records carry t3ver_oid=0, so the live uid the legacy "version" command
     * required had to be faked by the caller. The "publish" command resolves it.
     */
    #[Test]
    public function newRecordIsPublishedByItsVersionedUid(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $map = $actionService->createNewRecord('tt_content', 1, ['header' => 'Created in workspace']);
        $versionId = (int)$map['tt_content'][0];
        self::assertSame(0, (int)$this->fetchRecord('tt_content', $versionId)['t3ver_oid']);

        $this->publish(['tt_content' => [$versionId => ['publish' => []]]]);

        $publishedRecord = $this->fetchRecord('tt_content', $versionId);
        self::assertSame('Created in workspace', $publishedRecord['header']);
        self::assertSame(0, (int)$publishedRecord['t3ver_wsid']);
    }

    /**
     * The dependency resolver pulls dependent records into the command map even when
     * they were not part of the incoming command. This must work with the versioned
     * uid the "publish" command is keyed by.
     */
    #[Test]
    public function dependentInlineChildIsPublishedAlongWithItsParent(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $map = $actionService->createNewRecords(1, [
            'tt_content' => ['header' => 'Live parent', 'tx_testirrecsv_hotels' => '__nextUid'],
            'tx_testirrecsv_hotel' => ['title' => 'Live hotel'],
        ]);
        $liveContentId = (int)$map['tt_content'][0];
        $liveHotelId = (int)$map['tx_testirrecsv_hotel'][0];
        $this->publish([
            'tt_content' => [$liveContentId => ['publish' => []]],
            'tx_testirrecsv_hotel' => [$liveHotelId => ['publish' => []]],
        ]);

        $actionService->modifyRecord('tx_testirrecsv_hotel', $liveHotelId, ['title' => 'Hotel changed']);
        $actionService->modifyRecord('tt_content', $liveContentId, ['header' => 'Parent changed']);
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $parentVersionId = $this->resolveVersionId('tt_content', $liveContentId, 91);

        // Only the parent is requested, the child is added by dependency resolution
        $this->publish(['tt_content' => [$parentVersionId => ['publish' => []]]]);

        self::assertSame('Parent changed', $this->fetchRecord('tt_content', $liveContentId)['header']);
        self::assertSame('Hotel changed', $this->fetchRecord('tx_testirrecsv_hotel', $liveHotelId)['title']);
    }

    /**
     * A new record and its new inline child have no live counterpart at all. The
     * dependency structure is built from sys_refindex, which stores the versioned
     * uid in "recuid" / "ref_uid".
     */
    #[Test]
    public function newRecordWithNewInlineChildIsPublishedAsAWhole(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $map = $actionService->createNewRecords(1, [
            'tt_content' => ['header' => 'New parent', 'tx_testirrecsv_hotels' => '__nextUid'],
            'tx_testirrecsv_hotel' => ['title' => 'New hotel'],
        ]);
        $contentVersionId = (int)$map['tt_content'][0];
        $hotelVersionId = (int)$map['tx_testirrecsv_hotel'][0];
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->publish(['tt_content' => [$contentVersionId => ['publish' => []]]]);

        self::assertSame(0, (int)$this->fetchRecord('tt_content', $contentVersionId)['t3ver_wsid']);
        self::assertSame(0, (int)$this->fetchRecord('tx_testirrecsv_hotel', $hotelVersionId)['t3ver_wsid']);
    }

    /**
     * The legacy "version" command is keyed by the live uid, the new "publish" command
     * by the versioned uid. Both must end up as the same dependency element, so a
     * command map mixing them may not publish anything twice.
     */
    #[Test]
    public function legacyVersionCommandAndPublishCommandResolveToTheSameElement(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $actionService->modifyRecord('tt_content', 1, ['header' => 'Changed in workspace']);
        $versionId = $this->resolveVersionId('tt_content', 1, 91);

        $this->publish([
            'tt_content' => [
                $versionId => ['publish' => []],
                1 => ['version' => ['action' => 'publish', 'swapWith' => $versionId]],
            ],
        ]);

        self::assertSame('Changed in workspace', $this->fetchRecord('tt_content', 1)['header']);
        self::assertSame(0, (int)$this->fetchRecord('tt_content', 1)['t3ver_wsid']);
        self::assertNull($this->fetchRecord('tt_content', $versionId));
    }

    #[Test]
    public function requestedInlineChildPublishesItsParentAlong(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $map = $actionService->createNewRecords(1, [
            'tt_content' => ['header' => 'New parent', 'tx_testworkspacedependencies_children_list' => '__nextUid'],
            'tx_testworkspacedependencies_child' => ['title' => 'New child'],
        ]);
        $contentVersionId = (int)$map['tt_content'][0];
        $childVersionId = (int)$map['tx_testworkspacedependencies_child'][0];
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->publish(['tx_testworkspacedependencies_child' => [$childVersionId => ['publish' => []]]]);

        self::assertSame(0, (int)$this->fetchRecord('tt_content', $contentVersionId)['t3ver_wsid']);
        self::assertSame(0, (int)$this->fetchRecord('tx_testworkspacedependencies_child', $childVersionId)['t3ver_wsid']);
    }

    #[Test]
    public function fileReferenceIsPublishedAlongWithItsParent(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file.csv');
        $map = $actionService->createNewRecords(1, [
            'tt_content' => ['header' => 'New content with image', 'image' => '__nextUid'],
            'sys_file_reference' => ['uid_local' => 1],
        ]);
        $contentVersionId = (int)$map['tt_content'][0];
        $fileReferenceVersionId = (int)$map['sys_file_reference'][0];
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->publish(['tt_content' => [$contentVersionId => ['publish' => []]]]);

        self::assertSame(0, (int)$this->fetchRecord('tt_content', $contentVersionId)['t3ver_wsid']);
        self::assertSame(0, (int)$this->fetchRecord('sys_file_reference', $fileReferenceVersionId)['t3ver_wsid']);
    }

    /**
     * tt_content.tx_testworkspacedependencies_image is a type=file field with
     * "relationship" => "manyToOne".
     */
    #[Test]
    public function fileReferenceOfSingleFileFieldIsPublishedAlongWithItsParent(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file.csv');
        $map = $actionService->createNewRecords(1, [
            'tt_content' => ['header' => 'New content with single image', 'tx_testworkspacedependencies_image' => '__nextUid'],
            'sys_file_reference' => ['uid_local' => 1],
        ]);
        $contentVersionId = (int)$map['tt_content'][0];
        $fileReferenceVersionId = (int)$map['sys_file_reference'][0];
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->publish(['tt_content' => [$contentVersionId => ['publish' => []]]]);

        $publishedContent = $this->fetchRecord('tt_content', $contentVersionId);
        self::assertSame(0, (int)$publishedContent['t3ver_wsid']);
        self::assertSame(1, (int)$publishedContent['tx_testworkspacedependencies_image']);
        self::assertSame(0, (int)$this->fetchRecord('sys_file_reference', $fileReferenceVersionId)['t3ver_wsid']);
    }

    /**
     * The published content element points to a content element that only exists in
     * the workspace.
     *
     * @todo Whether group relations should be considered for dependencies up to discussion,
     *       see DependencyResolverTest.
     */
    #[Test]
    public function newRecordReferencedByGroupFieldIsNotPublishedAlong(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $targetId = (int)$actionService->createNewRecord('tt_content', 1, ['header' => 'New target'])['tt_content'][0];
        $actionService->modifyRecord('tt_content', 1, ['records' => 'tt_content_' . $targetId]);
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $versionId = $this->resolveVersionId('tt_content', 1, 91);

        $this->publish(['tt_content' => [$versionId => ['publish' => []]]]);

        self::assertSame((string)$targetId, $this->fetchRecord('tt_content', 1)['records']);
        self::assertSame(91, (int)$this->fetchRecord('tt_content', $targetId)['t3ver_wsid']);
    }

    /**
     * The published content element links to a page that only exists in the
     * workspace.
     *
     * @todo Whether soft references should be considered for dependencies up to discussion,
     *       see DependencyResolverTest.
     */
    #[Test]
    public function newPageLinkedBySoftReferenceIsNotPublishedAlong(): void
    {
        $actionService = $this->setUpWorkspace(91);
        $pageId = (int)$actionService->createNewRecord('pages', 1, ['title' => 'New page', 'hidden' => 0])['pages'][0];
        $bodytext = '<p><a href="t3://page?uid=' . $pageId . '">New page</a></p>';
        $actionService->modifyRecord('tt_content', 1, ['bodytext' => $bodytext]);
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $versionId = $this->resolveVersionId('tt_content', 1, 91);

        $this->publish(['tt_content' => [$versionId => ['publish' => []]]]);

        self::assertSame($bodytext, $this->fetchRecord('tt_content', 1)['bodytext']);
        self::assertSame(91, (int)$this->fetchRecord('pages', $pageId)['t3ver_wsid']);
    }

    public static function publishingRecordReferencedInFlexFormAlsoPublishesReferencingRecordDataProvider(): iterable
    {
        yield 'group field' => [
            'flexFormField' => 'related',
            'referencedTable' => 'tt_content',
            'referencedRecord' => ['header' => 'Referenced'],
            'flexFormValue' => 'tt_content_%d',
        ];
        yield 'soft reference in link field' => [
            'flexFormField' => 'link',
            'referencedTable' => 'pages',
            'referencedRecord' => ['title' => 'Referenced', 'hidden' => 0],
            'flexFormValue' => 't3://page?uid=%d',
        ];
    }

    /**
     * Content element A references the new record B in a FlexForm. Publishing only B
     * also publishes A.
     *
     * @todo The core listener considers relations regardless of the direction they are
     *       resolved in, see
     *       DependencyResolverTest::referencedRecordOfFlexFormResolvesTheReferencingStructure().
     */
    #[Test]
    #[DataProvider('publishingRecordReferencedInFlexFormAlsoPublishesReferencingRecordDataProvider')]
    public function publishingRecordReferencedInFlexFormAlsoPublishesReferencingRecord(
        string $flexFormField,
        string $referencedTable,
        array $referencedRecord,
        string $flexFormValue,
    ): void {
        $actionService = $this->setUpWorkspace(91);
        $referencedId = (int)$actionService->createNewRecord($referencedTable, 1, $referencedRecord)[$referencedTable][0];
        $referencingId = (int)$actionService->createNewRecord('tt_content', 1, [
            'header' => 'Referencing',
            'tx_testworkspacedependencies_flex' => [
                'data' => ['sDEF' => ['lDEF' => [$flexFormField => ['vDEF' => sprintf($flexFormValue, $referencedId)]]]],
            ],
        ])['tt_content'][0];
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->publish([$referencedTable => [$referencedId => ['publish' => []]]]);

        self::assertSame(0, (int)$this->fetchRecord($referencedTable, $referencedId)['t3ver_wsid']);
        self::assertSame(0, (int)$this->fetchRecord('tt_content', $referencingId)['t3ver_wsid']);
    }

    public static function recordReferencedInFlexFormIsPublishedAlongDataProvider(): iterable
    {
        yield 'group field' => [
            'flexFormField' => 'related',
            'referencedTable' => 'tt_content',
            'referencedRecord' => ['header' => 'Referenced'],
            'referencedChange' => ['header' => 'Referenced changed'],
            'flexFormValue' => 'tt_content_%d',
        ];
        yield 'soft reference in link field' => [
            'flexFormField' => 'link',
            'referencedTable' => 'pages',
            'referencedRecord' => ['title' => 'Referenced', 'hidden' => 0],
            'referencedChange' => ['title' => 'Referenced changed'],
            'flexFormValue' => 't3://page?uid=%d',
        ];
        yield 'soft reference in rich text field' => [
            'flexFormField' => 'text',
            'referencedTable' => 'pages',
            'referencedRecord' => ['title' => 'Referenced', 'hidden' => 0],
            'referencedChange' => ['title' => 'Referenced changed'],
            'flexFormValue' => '<p><a href="t3://page?uid=%d">Referenced</a></p>',
        ];
    }

    /**
     * Content element A references record B in a FlexForm. B has a change of its own in
     * the workspace, which is published along with A, although only A was requested.
     * The same kinds of relations in regular fields do not publish anything along, see
     * newRecordReferencedByGroupFieldIsNotPublishedAlong() and
     * newPageLinkedBySoftReferenceIsNotPublishedAlong().
     *
     * @todo Every relation of a FlexForm field is considered, regardless of the FlexForm
     *       field it originates from, see DependencyResolverTest.
     */
    #[Test]
    #[DataProvider('recordReferencedInFlexFormIsPublishedAlongDataProvider')]
    public function recordReferencedInFlexFormIsPublishedAlong(
        string $flexFormField,
        string $referencedTable,
        array $referencedRecord,
        array $referencedChange,
        string $flexFormValue,
    ): void {
        $actionService = $this->setUpWorkspace(91);
        $referencingId = (int)$actionService->createNewRecord('tt_content', 1, ['header' => 'Referencing'])['tt_content'][0];
        $referencedId = (int)$actionService->createNewRecord($referencedTable, 1, $referencedRecord)[$referencedTable][0];
        $commandMap = [];
        $commandMap['tt_content'][$referencingId]['publish'] = [];
        $commandMap[$referencedTable][$referencedId]['publish'] = [];
        $this->publish($commandMap);

        $actionService->modifyRecord($referencedTable, $referencedId, $referencedChange);
        $actionService->modifyRecord('tt_content', $referencingId, [
            'header' => 'Referencing changed',
            'tx_testworkspacedependencies_flex' => [
                'data' => ['sDEF' => ['lDEF' => [$flexFormField => ['vDEF' => sprintf($flexFormValue, $referencedId)]]]],
            ],
        ]);
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $referencingVersionId = $this->resolveVersionId('tt_content', $referencingId, 91);

        $this->publish(['tt_content' => [$referencingVersionId => ['publish' => []]]]);

        self::assertSame('Referencing changed', $this->fetchRecord('tt_content', $referencingId)['header']);
        $publishedReferencedRecord = $this->fetchRecord($referencedTable, $referencedId);
        foreach ($referencedChange as $fieldName => $value) {
            self::assertSame($value, $publishedReferencedRecord[$fieldName]);
        }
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

        $this->publish(['pages' => [
            $this->resolveVersionId('pages', 3, 92) => ['publish' => []],
            $this->resolveVersionId('pages', 4, 92) => ['publish' => []],
        ]]);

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

        $this->publish([
            'pages' => [$this->resolveVersionId('pages', 3, 92) => ['publish' => []]],
            'tt_content' => [$this->resolveVersionId('tt_content', 10, 92) => ['publish' => []]],
        ]);

        self::assertNull($this->fetchRecord('pages', 3), 'Page 3 is deleted');
        $content = $this->fetchRecord('tt_content', 10);
        self::assertIsArray($content, 'Content element is not deleted');
        self::assertSame(5, (int)$content['pid']);
        self::assertSame(0, (int)$content['t3ver_wsid']);
    }

    #[Test]
    public function subpageMovedAwayFromDeletedPageIsKeptWithLegacyCommand(): void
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
    public function contentMovedAwayFromDeletedPageIsKeptWithLegacyCommand(): void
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

        $this->publish([
            'pages' => [
                $this->resolveVersionId('pages', 3, 92) => ['publish' => []],
                $this->resolveVersionId('pages', 4, 92) => ['publish' => []],
            ],
            'tt_content' => [$this->resolveVersionId('tt_content', 11, 92) => ['publish' => []]],
        ]);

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

        $this->publish([
            'pages' => [$this->resolveVersionId('pages', 3, 92) => ['publish' => []]],
            'tt_content' => [$this->resolveVersionId('tt_content', 10, 92) => ['publish' => []]],
        ]);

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
        $pageDeletion = [$this->resolveVersionId('pages', 4, 92) => ['publish' => []]];
        $legacyFileReferencePublish = [1 => ['version' => ['action' => 'swap', 'swapWith' => $this->resolveVersionId('sys_file_reference', 1, 92)]]];
        $contentPublish = [$this->resolveVersionId('tt_content', 1, 92) => ['publish' => []]];

        $steps = $this->get(CommandMap::class)->separatePageDeletionsWithDependencies([
            'pages' => $pageDeletion,
            'sys_file_reference' => $legacyFileReferencePublish,
            'tt_content' => $contentPublish,
        ], 92);

        self::assertSame(
            [
                ['pages' => [], 'sys_file_reference' => [], 'tt_content' => $contentPublish],
                ['pages' => $pageDeletion, 'sys_file_reference' => $legacyFileReferencePublish],
            ],
            $steps
        );
    }

    public static function publishCommandIsLegacyDataProvider(): iterable
    {
        yield 'publish command' => [false];
        yield 'legacy version command' => [true];
    }

    /**
     * The deletion of page 5 is published before the move, as when publishing record by record.
     * The move is published and the content element is deleted along with it, as if the move had
     * been published before the deletion.
     */
    #[DataProvider('publishCommandIsLegacyDataProvider')]
    #[Test]
    public function contentMovedToPageWhoseDeletionIsPublishedFirstIsDeletedOnThatPage(bool $legacyCommand): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnSubpage.csv');
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 5);

        $this->publishRecord('pages', 5, $legacyCommand);
        $this->publishRecord('tt_content', 10, $legacyCommand);

        self::assertNull($this->fetchRecord('pages', 5), 'Page 5 is deleted');
        $this->assertDeletedInLiveOnPage('tt_content', 10, 5);
    }

    /**
     * Page 5 is deleted by another editor in live. The move of page 4 is published and page 4
     * is deleted with its content, as with a recursive deletion of page 5.
     */
    #[DataProvider('publishCommandIsLegacyDataProvider')]
    #[Test]
    public function subpageMovedToPageDeletedInLiveIsDeletedWithItsContent(bool $legacyCommand): void
    {
        $actionService = $this->setUpWorkspace(92);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentOnMovedSubpage.csv');
        $actionService->moveRecord('pages', 4, 5);
        $GLOBALS['BE_USER']->workspace = 0;
        $actionService->deleteRecord('pages', 5);
        $GLOBALS['BE_USER']->workspace = 92;

        $this->publishRecord('pages', 4, $legacyCommand);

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
        $contentVersionId = $this->resolveVersionId('tt_content', 1, 92);
        $changedPageVersionId = $this->resolveVersionId('pages', 6, 92);
        $legacyDeletion = ['version' => ['action' => 'swap', 'swapWith' => $this->resolveVersionId('pages', 5, 92)]];

        $commandMap = $this->get(CommandMap::class)->process([
            'pages' => [
                $this->resolveVersionId('pages', 3, 92) => ['publish' => []],
                5 => $legacyDeletion,
                $changedPageVersionId => ['publish' => []],
            ],
            'tt_content' => [$contentVersionId => ['publish' => []]],
        ], 92);

        self::assertSame(
            [
                'tt_content' => [$contentVersionId => ['publish' => []]],
                'pages' => [
                    $changedPageVersionId => ['publish' => []],
                    $this->resolveVersionId('pages', 3, 92) => ['publish' => []],
                    5 => $legacyDeletion,
                ],
            ],
            $commandMap
        );
    }
}
