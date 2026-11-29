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

namespace TYPO3\CMS\Workspaces\DataHandler;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Platform\PlatformInformation;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Publishing the deletion of a page deletes its live subtree recursively. Pages and records
 * moved away from that subtree in the workspace are located in it in live until their move
 * is published. This class finds these moves.
 *
 * @internal
 */
readonly class DeletedPageMoveResolver
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Finds the pending moves which have to be published to keep the moved records when the live
     * page is deleted. After publishing all of them, each record has a live rootline.
     *
     * Moves to a page within the deleted subtree, or to a page deleted in live, are left out, as
     * the record is deleted there as well. The target page is evaluated at its position after the
     * commands of this run: it keeps its live position, unless its move is published in this run
     * or it is moved out of the deleted subtree. A page which is only deleted in the workspace
     * still exists in live, so moves to it are found. If its deletion is published in the same
     * run, the record is deleted along with it.
     *
     * @param array $commandMap Commands processed before the deletion, shaped like DataHandler::$cmdmap
     * @return array<string, non-empty-list<array{uid: int, pid: int, t3ver_oid: int}>> Move versions by table
     */
    public function findMovesOutOfPage(int $pageId, int $workspace, array $commandMap = []): array
    {
        $page = BackendUtility::getRecord('pages', $pageId);
        if ($page === null) {
            return [];
        }
        $languageCapability = $this->tcaSchemaFactory->get('pages')->getCapability(TcaSchemaCapability::Language);
        $defaultLanguagePageId = (int)$page[$languageCapability->getTranslationOriginPointerField()->getName()];
        $moves = [];
        $language = null;
        if ($defaultLanguagePageId > 0) {
            // Deleting a translated page deletes the records of this language on the page only
            $pageIds = [$defaultLanguagePageId];
            $language = (int)$page[$languageCapability->getLanguageField()->getName()];
        } else {
            $pageIds = [];
            $pageIdsOfLevel = [$pageId];
            while ($pageIdsOfLevel !== []) {
                $pageIds = [...$pageIds, ...$pageIdsOfLevel];
                $subpageIds = $this->fetchLiveSubpageIds($pageIdsOfLevel);
                foreach ($this->fetchMoves('pages', $pageIdsOfLevel, $pageId, $workspace, $commandMap) as $move) {
                    $moves['pages'][] = $move;
                    if ($this->isLocatedOutsideOfPage($move['pid'], $pageId)) {
                        // The subtree leaves the deleted page with this move. Otherwise the new parent
                        // page has to be moved as well, possibly out of the subtree of this page.
                        $subpageIds = array_diff($subpageIds, [$move['t3ver_oid']]);
                    }
                }
                $pageIdsOfLevel = array_diff($subpageIds, $pageIds);
            }
        }
        foreach ($this->tcaSchemaFactory->all() as $table => $schema) {
            if ($table === 'pages' || !$schema->isWorkspaceAware() || ($language !== null && !$schema->isLanguageAware())) {
                continue;
            }
            $movesOfTable = $this->fetchMoves($table, $pageIds, $pageId, $workspace, $commandMap, $language);
            if ($movesOfTable !== []) {
                $moves[$table] = $movesOfTable;
            }
        }
        return $moves;
    }

    /**
     * Whether a page exists in live, and not within the subtree of the other page.
     */
    public function isLocatedOutsideOfPage(int $pageId, int $otherPageId): bool
    {
        $rootline = $this->getLiveRootline($pageId);
        return $rootline !== null && !in_array($otherPageId, $rootline, true);
    }

    /**
     * Whether a version is published by the "version" command with action "swap" or "publish".
     *
     * @param array{uid: int, t3ver_oid: int} $version
     */
    public function isPublishRequested(string $table, array $version, array $commandMap): bool
    {
        $properties = $commandMap[$table][$version['t3ver_oid']]['version'] ?? [];
        return in_array($properties['action'] ?? '', ['publish', 'swap'], true)
            && (int)($properties['swapWith'] ?? 0) === $version['uid'];
    }

    /**
     * Fetches the moves of records from the given live pages to a page that is kept when the
     * page is deleted.
     *
     * @param int[] $pageIds
     * @return list<array{uid: int, pid: int, t3ver_oid: int}>
     */
    private function fetchMoves(string $table, array $pageIds, int $deletedPageId, int $workspace, array $commandMap, ?int $language = null): array
    {
        $rows = $this->fetchByIds($table, $pageIds, function (QueryBuilder $queryBuilder, string $pageIds) use ($table, $workspace, $language): void {
            $queryBuilder
                ->select('version.uid', 'version.pid', 'version.t3ver_oid')
                ->from($table, 'version')
                ->join('version', $table, 'live', $queryBuilder->expr()->eq('live.uid', $queryBuilder->quoteIdentifier('version.t3ver_oid')))
                ->where(
                    $queryBuilder->expr()->eq('version.t3ver_wsid', $queryBuilder->createNamedParameter($workspace, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('version.t3ver_state', $queryBuilder->createNamedParameter(VersionState::MOVE_POINTER->value, Connection::PARAM_INT)),
                    $queryBuilder->expr()->neq('version.pid', $queryBuilder->quoteIdentifier('live.pid')),
                    $queryBuilder->expr()->in('live.pid', $pageIds)
                )
                ->orderBy('version.uid');
            if ($language !== null) {
                $languageField = $this->tcaSchemaFactory->get($table)->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
                $queryBuilder->andWhere($queryBuilder->expr()->eq('live.' . $languageField, $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)));
            }
        });
        $rows = array_map(static fn(array $row): array => array_map(intval(...), $row), $rows);
        $keptTargets = array_filter(
            array_unique(array_column($rows, 'pid')),
            function (int $targetPageId) use ($deletedPageId, $workspace, $commandMap): bool {
                $rootline = $this->getRootlineAfterRun($targetPageId, $deletedPageId, $workspace, $commandMap);
                return $rootline !== null && !in_array($deletedPageId, $rootline, true);
            }
        );
        return array_values(array_filter($rows, static fn(array $row): bool => in_array($row['pid'], $keptTargets, true)));
    }

    /**
     * @return int[]|null Page ids up to the root, null if a page does not exist or is deleted in live
     */
    private function getRootlineAfterRun(int $pageId, int $deletedPageId, int $workspace, array $commandMap): ?array
    {
        $rootline = [];
        while ($pageId > 0 && !in_array($pageId, $rootline, true)) {
            $rootline[] = $pageId;
            $page = BackendUtility::getRecord('pages', $pageId, 'uid,pid,t3ver_wsid');
            if ($page === null || !in_array((int)$page['t3ver_wsid'], [0, $workspace], true)) {
                return null;
            }
            $version = BackendUtility::getWorkspaceVersionOfRecord($workspace, 'pages', $pageId, 'uid,pid,t3ver_state');
            if (is_array($version)
                && VersionState::tryFrom((int)$version['t3ver_state']) === VersionState::MOVE_POINTER
                && ($this->isPublishRequested('pages', ['uid' => (int)$version['uid'], 't3ver_oid' => $pageId], $commandMap)
                    // A page within the deleted subtree is either moved out of it or deleted with it
                    || in_array($deletedPageId, $this->getLiveRootline($pageId) ?? [], true))
            ) {
                $pageId = (int)$version['pid'];
            } else {
                $pageId = (int)$page['pid'];
            }
        }
        return $rootline;
    }

    /**
     * @return int[]|null Page ids up to the root, null if the page does not exist in live
     */
    private function getLiveRootline(int $pageId): ?array
    {
        $rootline = [];
        while ($pageId > 0 && !in_array($pageId, $rootline, true)) {
            $rootline[] = $pageId;
            $page = BackendUtility::getRecord('pages', $pageId, 'pid,t3ver_wsid');
            if ($page === null || (int)$page['t3ver_wsid'] !== 0) {
                return null;
            }
            $pageId = (int)$page['pid'];
        }
        return $rootline;
    }

    /**
     * @param int[] $pageIds
     * @return int[]
     */
    private function fetchLiveSubpageIds(array $pageIds): array
    {
        $rows = $this->fetchByIds('pages', $pageIds, static function (QueryBuilder $queryBuilder, string $pageIds): void {
            $queryBuilder
                ->select('uid')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('pid', $pageIds),
                    $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
                );
        });
        return array_map(intval(...), array_column($rows, 'uid'));
    }

    /**
     * @param int[] $ids
     * @param \Closure(QueryBuilder, string): void $buildQuery Receives the placeholder for the list of ids
     */
    private function fetchByIds(string $table, array $ids, \Closure $buildQuery): array
    {
        $rows = [];
        $connection = $this->connectionPool->getConnectionForTable($table);
        // Leave some room for the other parameters of the queries
        $chunkSize = PlatformInformation::getMaxBindParameters($connection->getDatabasePlatform()) - 10;
        foreach (array_chunk($ids, $chunkSize) as $chunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $buildQuery($queryBuilder, $queryBuilder->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY));
            $rows = [...$rows, ...$queryBuilder->executeQuery()->fetchAllAssociative()];
        }
        return $rows;
    }
}
