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

namespace TYPO3\CMS\Core\Domain\Repository;

use Doctrine\DBAL\Platforms\TrimMode;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Fetches the ancestors of a record in a table that references itself through a field
 * holding the uid of the parent record - "sys_category.parent" - with one recursive
 * common table expression (CTE). It is the counterpart of RecordDescendantsRepository.
 *
 * Records are resolved as the backend shows them in a tree: records marked as deleted
 * end the ancestry, while hidden records and their start and end time are not evaluated.
 * In a workspace, a record with a workspace version is found at the position of its
 * version, and records new in the workspace are part of the ancestry.
 *
 * @internal The building block for backend and frontend consumers, not part of the public API yet
 */
#[Autoconfigure(public: true)]
final readonly class RecordAncestryRepository
{
    public const int MAX_TRAVERSAL_LEVELS = 100;

    private const string CTE_NAME = 'record_ancestry';

    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Returns the uids of the ancestors of a record, ordered from its parent up to the
     * record on the top level, without the record itself. The ancestry ends at a deleted
     * record or a record that does not exist, and before a record that is already part of
     * it, if the parent field references form a cycle.
     *
     * @return list<int>
     */
    public function findAncestorUids(string $table, string $parentField, int $uid, int $workspaceId): array
    {
        if ($uid <= 0) {
            return [];
        }
        $schema = $this->tcaSchemaFactory->get($table);
        $workspaceId = $schema->hasCapability(TcaSchemaCapability::Workspace) ? $workspaceId : 0;
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->typo3_withRecursive(
            self::CTE_NAME,
            false,
            $this->createPartQueryBuilder($queryBuilder, $schema, $parentField, $workspaceId, $uid),
            $this->createPartQueryBuilder($queryBuilder, $schema, $parentField, $workspaceId, null),
            array_map(
                $queryBuilder->quoteIdentifier(...),
                ['uid', '__CTE_PARENT__', '__CTE_LEVEL__', '__CTE_PATH__', '__CTE_IS_CYCLE__']
            ),
        );
        $uids = $queryBuilder
            ->select('uid')
            ->from(self::CTE_NAME)
            ->where(
                $queryBuilder->expr()->gt('__CTE_LEVEL__', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('__CTE_IS_CYCLE__', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('__CTE_LEVEL__')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map(intval(...), $uids);
    }

    /**
     * Creates the initial part of the CTE - the given record - if a uid is given, and the
     * recursive part - the parents of the records found so far - if not. The named
     * parameters are created in $cte, the query the SQL is executed with.
     */
    private function createPartQueryBuilder(QueryBuilder $cte, TcaSchema $schema, string $parentField, int $workspaceId, ?int $uid): QueryBuilder
    {
        $table = $schema->getName();
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $isInitial = $uid !== null;
        $recordUid = $cte->quoteIdentifier('record.uid');
        // The parent of a record with a workspace version is taken from the version
        $parent = $workspaceId === 0
            ? $cte->quoteIdentifier('record.' . $parentField)
            : $expr->if(
                $expr->isNull('version.uid'),
                $cte->quoteIdentifier('record.' . $parentField),
                $cte->quoteIdentifier('version.' . $parentField),
            );
        $queryBuilder->selectLiteral(
            $expr->as($recordUid, 'uid'),
            $expr->castInt(sprintf('(%s)', $parent), '__CTE_PARENT__'),
            $isInitial
                ? $expr->castInt('0', '__CTE_LEVEL__')
                : $expr->castInt(sprintf('(%s + 1)', $expr->castInt($cte->quoteIdentifier('ancestor.__CTE_LEVEL__'))), '__CTE_LEVEL__'),
            $isInitial
                ? $expr->castText($recordUid, '__CTE_PATH__')
                : $expr->castText(
                    $expr->concat(
                        $expr->trim('ancestor.__CTE_PATH__', TrimMode::TRAILING, ' '),
                        $cte->quote(','),
                        $recordUid
                    ),
                    '__CTE_PATH__'
                ),
            $isInitial
                ? $expr->castInt('0 <> 0', '__CTE_IS_CYCLE__')
                : $expr->as(
                    sprintf('%s <> 0', $expr->castInt(sprintf('(%s)', $expr->inSet('ancestor.__CTE_PATH__', $recordUid, true)))),
                    '__CTE_IS_CYCLE__'
                ),
        );
        $constraints = [];
        if ($isInitial) {
            $queryBuilder->from($table, 'record');
            $constraints[] = $expr->eq('record.uid', $cte->createNamedParameter($uid, Connection::PARAM_INT));
        } else {
            $queryBuilder
                ->from(self::CTE_NAME, 'ancestor')
                ->innerJoin('ancestor', $table, 'record', $expr->eq('record.uid', $cte->quoteIdentifier('ancestor.__CTE_PARENT__')));
            $constraints[] = $expr->eq('ancestor.__CTE_IS_CYCLE__', $cte->createNamedParameter(0, Connection::PARAM_INT));
            $constraints[] = $expr->lt('ancestor.__CTE_LEVEL__', $cte->createNamedParameter(self::MAX_TRAVERSAL_LEVELS, Connection::PARAM_INT));
        }
        if ($schema->hasCapability(TcaSchemaCapability::SoftDelete)) {
            $constraints[] = $expr->eq(
                'record.' . $schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName(),
                $cte->createNamedParameter(0, Connection::PARAM_INT)
            );
        }
        if ($schema->hasCapability(TcaSchemaCapability::Workspace)) {
            // Live records, and records new in the workspace, which are their own live record
            $constraints[] = $expr->eq('record.t3ver_oid', $cte->createNamedParameter(0, Connection::PARAM_INT));
            $constraints[] = $expr->in('record.t3ver_wsid', $cte->createNamedParameter(array_values(array_unique([0, $workspaceId])), Connection::PARAM_INT_ARRAY));
        }
        if ($workspaceId > 0) {
            $versionConstraints = [
                $expr->eq('version.t3ver_oid', $cte->quoteIdentifier('record.uid')),
                $expr->eq('version.t3ver_wsid', $cte->createNamedParameter($workspaceId, Connection::PARAM_INT)),
            ];
            if ($schema->hasCapability(TcaSchemaCapability::SoftDelete)) {
                $versionConstraints[] = $expr->eq(
                    'version.' . $schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName(),
                    $cte->createNamedParameter(0, Connection::PARAM_INT)
                );
            }
            $queryBuilder->leftJoin('record', $table, 'version', (string)$expr->and(...$versionConstraints));
        }
        return $queryBuilder->where(...$constraints);
    }
}
