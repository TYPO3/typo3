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

namespace TYPO3\CMS\Core\Resource\Search\QueryRestrictions;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform as DoctrinePostgreSQLPlatform;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionInterface;
use TYPO3\CMS\Core\Resource\Search\FileSearchDemand;
use TYPO3\CMS\Core\Schema\SearchableSchemaFieldsCollector;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Filters result by a given search term, respecting search fields defined in search demand or in TCA.
 */
readonly class SearchTermRestriction implements QueryRestrictionInterface
{
    public function __construct(
        private FileSearchDemand $searchDemand,
        private QueryBuilder $queryBuilder,
    ) {}

    public function buildExpression(array $queriedTables, ExpressionBuilder $expressionBuilder): CompositeExpression
    {
        $constraints = [];
        foreach ($queriedTables as $tableAlias => $tableName) {
            if (!in_array($tableName, ['sys_file', 'sys_file_metadata'])) {
                continue;
            }
            $constraints[] = $this->makeQuerySearchByTable($tableName, $tableAlias);
        }

        return $expressionBuilder->or(...$constraints);
    }

    /**
     * Build the MySql where clause by table.
     *
     * @param string $tableName Record table name
     */
    private function makeQuerySearchByTable(string $tableName, string $tableAlias): CompositeExpression
    {
        $constraints = [];
        $fieldsToSearchWithin = GeneralUtility::makeInstance(SearchableSchemaFieldsCollector::class)->getFields(
            $tableName,
            $this->searchDemand->getSearchFields()[$tableName] ?? []
        );
        if ($fieldsToSearchWithin->count() > 0) {
            $isPostgres = $this->queryBuilder->getConnection()->getDatabasePlatform() instanceof DoctrinePostgreSQLPlatform;
            $searchTerm = (string)$this->searchDemand->getSearchTerm();
            $searchTermParts = str_getcsv($searchTerm, ' ', '"', '\\');
            foreach ($searchTermParts as $searchTermPart) {
                $searchTermPart = trim($searchTermPart);
                if ($searchTermPart === '') {
                    continue;
                }
                $constraintsForParts = [];
                $like = '%' . addcslashes($searchTermPart, '\\_%') . '%';
                $likeParameter = $this->queryBuilder->createNamedParameter(mb_strtolower($like));
                foreach ($fieldsToSearchWithin as $fieldName => $field) {
                    $constraintsForParts[] = $this->queryBuilder->expr()->comparison(
                        sprintf(
                            'LOWER(%s)',
                            // Ensure to cast `$fieldName` to a text value, otherwise picky databases like
                            // postgres would complain about trying to use `LOWER()` on incompatible field
                            // like integer fields, something MariaDB/MySQL is silently allowed and hidden
                            // away from the consumer. We avoid doing database field type checks here for
                            // all or specific database and adding a value conversion by default for all
                            // fields to be on the safe side.
                            //
                            // The lower() construct here is used to enforce "case-insensitive" search for
                            // all database vendors unrelated to charset/collation configurations on field
                            // level.
                            $this->queryBuilder->expr()->castText($this->queryBuilder->quoteIdentifier($tableAlias . '.' . $fieldName))
                        ),
                        'LIKE',
                        $likeParameter
                    ) . ($isPostgres ? '' : ' ESCAPE ' . $this->queryBuilder->quote('\\'));
                }
                $constraints[] = $this->queryBuilder->expr()->or(...$constraintsForParts);
            }
        }

        return $this->queryBuilder->expr()->and(...$constraints);
    }
}
