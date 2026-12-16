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

namespace TYPO3\CMS\Core\Authentication;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\Event\AfterGroupsResolvedEvent;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A provider for resolving fe_groups / be_groups, including nested sub groups.
 *
 * Subgroups are fetched recursively with one query. A subgroup included by several
 * groups is listed for each of them, a group is not listed below itself.
 *
 * @internal this is not part of TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
readonly class GroupResolver
{
    private const string SOURCE_FIELD = 'usergroup';
    private const string RECURSIVE_SOURCE_FIELD = 'subgroup';
    private const string CTE_NAME = 'group_tree';

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Fetch all group records for a given user recursive.
     *
     * Note order is important: A user with main groups "1,2", where 1 has sub group 3,
     * results in "3,1,2" as record list array - sub groups are listed before the group
     * that includes the sub group.
     *
     * @param array $userRecord Used for context in PSR-14 event
     * @param string $sourceTable The database table to look up: be_groups / fe_groups depending on context
     * @param Context|null $context Visibility and date aspects decide which groups are resolved, default restrictions apply if not given
     * @return array List of group records. Note the ordering note above.
     */
    public function resolveGroupsForUser(array $userRecord, string $sourceTable, ?Context $context = null): array
    {
        $originalGroupIds = GeneralUtility::intExplode(',', (string)($userRecord[self::SOURCE_FIELD] ?? ''), true);
        $resolvedGroups = $this->orderGroupsRecursive($this->fetchGroupsWithSubgroups($sourceTable, $originalGroupIds, $context), $originalGroupIds);
        $event = $this->eventDispatcher->dispatch(new AfterGroupsResolvedEvent($sourceTable, $resolvedGroups, $originalGroupIds, $userRecord));
        return $event->getGroups();
    }

    /**
     * This works the other way around: Find all users that belong to some groups. Because groups are nested,
     * we need to find all groups and subgroups first, because maybe a user is only part of a higher group,
     * instead of a "All editors" group.
     *
     * @param int[] $groupIds a list of IDs of groups
     * @param string $sourceTable e.g. be_groups or fe_groups
     * @param string $userSourceTable e.g. be_users or fe_users
     * @return array full user records
     */
    public function findAllUsersInGroups(array $groupIds, string $sourceTable, string $userSourceTable): array
    {
        // Ensure the given groups exist
        $mainGroups = $this->fetchRowsFromDatabase($sourceTable, $groupIds);
        $groupIds = array_map(intval(...), array_column($mainGroups, 'uid'));
        if (empty($groupIds)) {
            return [];
        }
        $parentGroupIds = $this->fetchParentGroupIds($sourceTable, $groupIds);
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($userSourceTable);
        $queryBuilder
            ->select('*')
            ->from($userSourceTable);

        $constraints = [];
        foreach ($groupIds as $groupUid) {
            $constraints[] = $queryBuilder->expr()->inSet(self::SOURCE_FIELD, (string)$groupUid);
        }
        foreach ($parentGroupIds as $groupUid) {
            $constraints[] = $queryBuilder->expr()->inSet(self::SOURCE_FIELD, (string)$groupUid);
        }

        $users = $queryBuilder
            ->where(
                $queryBuilder->expr()->or(...$constraints)
            )
            ->executeQuery()
            ->fetchAllAssociative();
        return !empty($users) ? $users : [];
    }

    /**
     * Find the uids of all groups which include one of the given groups as subgroup,
     * recursively. Members of these groups inherit the given groups.
     *
     * @param int[] $groupIds
     * @param string $sourceTable e.g. be_groups or fe_groups
     * @return int[] uids of the including groups, without the given groups, ordered by uid
     */
    public function findAllParentGroupIds(array $groupIds, string $sourceTable): array
    {
        $groupIds = array_map(intval(...), $groupIds);
        return $this->fetchParentGroupIds($sourceTable, $groupIds);
    }

    /**
     * Lists the given groups in the given order, each preceded by its subgroups, recursively.
     * A group is not listed below itself, a subgroup included by several groups is listed
     * for each of them.
     *
     * @param array<int, array<string, mixed>> $groups Group records by uid, as fetchGroupsWithSubgroups() returns them
     * @param int[] $groupIds
     * @param int[] $processedGroupIds
     */
    protected function orderGroupsRecursive(array $groups, array $groupIds, array $processedGroupIds = []): array
    {
        $validGroups = [];
        foreach ($groupIds as $groupId) {
            // Database did not find the record
            if (!is_array($groups[$groupId] ?? null)) {
                continue;
            }
            // Record was already processed, continue to avoid adding this group again
            if (in_array($groupId, $processedGroupIds, true)) {
                continue;
            }
            // Add sub groups first
            $subgroupIds = GeneralUtility::intExplode(',', (string)($groups[$groupId][self::RECURSIVE_SOURCE_FIELD] ?? ''), true);
            if (!empty($subgroupIds)) {
                $subgroups = $this->orderGroupsRecursive($groups, $subgroupIds, array_merge($processedGroupIds, [$groupId]));
                $validGroups = array_merge($validGroups, $subgroups);
            }
            // Add main group after sub groups have been added
            $validGroups[] = $groups[$groupId];
        }
        return $validGroups;
    }

    /**
     * Fetches the given groups and their subgroups, recursively, with one query. A group not
     * matching the restrictions of the table, such as a hidden group, is left out together
     * with the subgroups only it includes.
     *
     * @param int[] $groupIds
     * @return array<int, array<string, mixed>> Group records by uid
     */
    protected function fetchGroupsWithSubgroups(string $sourceTable, array $groupIds, ?Context $context = null): array
    {
        if ($groupIds === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $expr = $queryBuilder->expr();
        $initial = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $this->applyContextRestrictions($initial, $context);
        $initial
            ->select('uid')
            ->from($sourceTable)
            ->where($expr->in('uid', $queryBuilder->createNamedParameter($groupIds, Connection::PARAM_INT_ARRAY)));
        $recursive = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $this->applyContextRestrictions($recursive, $context);
        $recursive
            ->select('child.uid')
            ->from(self::CTE_NAME, 'found')
            ->innerJoin('found', $sourceTable, 'parent', $expr->eq('parent.uid', $queryBuilder->quoteIdentifier('found.uid')))
            ->innerJoin('parent', $sourceTable, 'child', $expr->inSet('parent.' . self::RECURSIVE_SOURCE_FIELD, $queryBuilder->quoteIdentifier('child.uid'), true));
        $queryBuilder->typo3_withRecursive(self::CTE_NAME, true, $initial, $recursive, [$queryBuilder->quoteIdentifier('uid')]);
        $this->applyContextRestrictions($queryBuilder, $context);
        $result = $queryBuilder
            ->select('*')
            ->from($sourceTable)
            ->where($expr->in($sourceTable . '.uid', 'SELECT ' . $queryBuilder->quoteIdentifier('uid') . ' FROM ' . $queryBuilder->quoteIdentifier(self::CTE_NAME)))
            ->executeQuery();
        $groups = [];
        while ($row = $result->fetchAssociative()) {
            $groups[(int)$row['uid']] = $row;
        }
        return $groups;
    }

    /**
     * Restricts the query by the visibility and date aspects of the given context,
     * keeps the default restrictions if no context is given.
     */
    protected function applyContextRestrictions(QueryBuilder $queryBuilder, ?Context $context): void
    {
        if ($context === null) {
            return;
        }
        $visibilityAspect = $context->getAspect('visibility');
        $restrictions = $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        if (!$visibilityAspect->includeHiddenContent()) {
            $restrictions->add(new HiddenRestriction());
        }
        if (!$visibilityAspect->includeScheduledRecords()) {
            $accessTime = $context->getAspect('date')->getTimestampWithMinutePrecision();
            $restrictions->add(new StartTimeRestriction($accessTime));
            $restrictions->add(new EndTimeRestriction($accessTime));
        }
    }

    /**
     * Does the database query. Does not care about ordering, this is done by caller.
     *
     * @return array Full records with record uid as key
     */
    protected function fetchRowsFromDatabase(string $sourceTable, array $groupIds): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $result = $queryBuilder
            ->select('*')
            ->from($sourceTable)
            ->where(
                $queryBuilder->expr()->in(
                    'uid',
                    $queryBuilder->createNamedParameter(
                        $groupIds,
                        Connection::PARAM_INT_ARRAY
                    )
                )
            )
            ->executeQuery();
        $groups = [];
        while ($row = $result->fetchAssociative()) {
            $groups[(int)$row['uid']] = $row;
        }
        return $groups;
    }

    /**
     * Finds the groups including one of the given groups as subgroup, recursively, with one
     * query. A group not matching the restrictions of the table, such as a hidden group, is
     * left out together with the groups only including it.
     *
     * @param int[] $groupIds
     * @return int[] uids of the including groups, without the given groups, ordered by uid
     */
    protected function fetchParentGroupIds(string $sourceTable, array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $expr = $queryBuilder->expr();
        $initial = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $initial
            ->select('parent.uid')
            ->from($sourceTable, 'parent')
            ->where($expr->or(...array_map(
                static fn(int $groupId): string => $expr->inSet('parent.' . self::RECURSIVE_SOURCE_FIELD, (string)$groupId),
                $groupIds
            )));
        $recursive = $this->connectionPool->getQueryBuilderForTable($sourceTable);
        $recursive
            ->select('parent.uid')
            ->from(self::CTE_NAME, 'found')
            ->innerJoin('found', $sourceTable, 'parent', $expr->inSet('parent.' . self::RECURSIVE_SOURCE_FIELD, $queryBuilder->quoteIdentifier('found.uid'), true));
        $queryBuilder->typo3_withRecursive(self::CTE_NAME, true, $initial, $recursive, [$queryBuilder->quoteIdentifier('uid')]);
        $parentGroupIds = $queryBuilder
            ->select('uid')
            ->from(self::CTE_NAME)
            ->where($expr->notIn('uid', $queryBuilder->createNamedParameter($groupIds, Connection::PARAM_INT_ARRAY)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map(intval(...), $parentGroupIds);
    }
}
