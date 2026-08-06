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

namespace TYPO3\CMS\Core\Database\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Database\Schema\Information\ColumnInfo;
use TYPO3\CMS\Core\Database\Schema\Information\TableInfo;
use TYPO3\CMS\Core\Package\Cache\PackageDependentCacheIdentifier;

/**
 * This wrapper of SchemaManager contains some internal caches to avoid performance issues for recurring calls to
 * specific schema related information. This should only be used in context where no changes are expected to happen.
 *
 * @internal This class is only for internal core usage and is not part of the public core API.
 */
final class SchemaInformation
{
    private string $connectionIdentifier;

    public function __construct(
        private readonly Connection $connection,
        private readonly FrontendInterface $runtime,
        private readonly FrontendInterface $cache,
        private readonly PackageDependentCacheIdentifier $packageDependentCacheIdentifier,
    ) {
        $this->connectionIdentifier = $this->packageDependentCacheIdentifier
            ->withPrefix(str_replace(
                ['.', ':', '/', '\\', '!', '?'],
                '_',
                (string)($connection->getParams()['dbname'] ?? 'generic')
            ))
            // hash connection params, which holds various information like host,
            // port etc. to get a descriptive hash for this connection.
            ->withAdditionalHashedIdentifier(serialize($connection->getParams()))
            ->toString();
    }

    /**
     * Similar to doctrine DBAL/AbstractSchemaManager, but with a cache-layer.
     * This is used core internally to auto-add types, for instance in Connection::insert().
     *
     * @return string[]
     */
    public function listTableNames(): array
    {
        $identifier = $this->connectionIdentifier . '-tablenames';
        // Level 1 cache
        $tableNames = $this->runtime->get($identifier);
        if (is_array($tableNames)) {
            return $tableNames;
        }
        // Level 2 cache
        $tableNames = $this->cache->get($identifier);
        if (is_array($tableNames)) {
            // Retrieved from level 2, set to level 1 cache.
            $this->runtime->set($identifier, $tableNames);
            return $tableNames;
        }
        return $this->buildTableNames();
    }

    /**
     * @param string $tableName
     * @return array<string, ColumnInfo>
     */
    public function listTableColumnInfos(string $tableName): array
    {
        return $this->getTableInfo($tableName)->getColumnInfos();
    }

    /**
     * @param string $tableName
     * @return string[]
     */
    public function listTableColumnNames(string $tableName): array
    {
        return $this->getTableInfo($tableName)->getColumnNames();
    }

    public function getTableInfo(string $tableName): TableInfo
    {
        $identifier = $this->connectionIdentifier . '-tableinfo-' . $tableName;
        $tableInfo = $this->runtime->get($identifier);
        // Level 1 cache
        if ($tableInfo instanceof TableInfo) {
            return $tableInfo;
        }
        // Level 2 cache
        $tableInfo = $this->cache->get($identifier);
        if ($tableInfo instanceof TableInfo) {
            // Retrieved from level 2, set to level 1 cache.
            $this->runtime->set($identifier, $tableInfo);
            return $tableInfo;
        }
        return $this->buildTableInformation($tableName);
    }

    /**
     * @return string[]
     */
    private function buildTableNames(): array
    {
        $identifier = $this->connectionIdentifier . '-tablenames';
        // Doctrine returns name objects here. Convert them to plain strings right away, keeping the
        // payload of this cache - and the public API of this class - unchanged. `getValue()` is used
        // instead of `toString()`, as the latter would add identifier quotes to the name.
        $names = array_map(
            static function (OptionallyQualifiedName $tableName): string {
                $qualifier = $tableName->getQualifier();
                return ($qualifier !== null ? $qualifier->getValue() . '.' : '')
                    . $tableName->getUnqualifiedName()->getValue();
            },
            $this->connection->createSchemaManager()->introspectTableNames()
        );
        // Level 1 cache
        $this->runtime->set($identifier, $names);
        // Level 2 cache
        $this->cache->set($identifier, $names);
        return $names;
    }

    private function buildTableInformation(string $tableName): TableInfo
    {
        $identifier = $this->connectionIdentifier . '-tableinfo-' . $tableName;
        // Transform doctrine columns into ColumnInfo and add to new associative array using column name with
        // unmodified casing as array keys and not the lowercased from doctrine dbal associative array, which
        // leads to comparison issues in the core using the names. We need the untouched casing.
        $columns = $this->connection->createSchemaManager()->introspectTableColumnsByUnquotedName($tableName);
        $columnInfos = [];
        foreach ($columns as $column) {
            $columnInfo = ColumnInfo::convertFromDoctrineColumn($column);
            $columnInfos[$columnInfo->name] = $columnInfo;
        }
        $tableInfo = new TableInfo(
            name: $tableName,
            columnInfos: $columnInfos,
        );
        // Level 1 cache
        $this->runtime->set($identifier, $tableInfo);
        // Level 2 cache
        $this->cache->set($identifier, $tableInfo);
        return $tableInfo;
    }
}
