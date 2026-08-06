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

namespace TYPO3\CMS\Core\Database\Schema\SchemaManager;

use Doctrine\DBAL\Platforms\MariaDBPlatform as DoctrineMariaDBPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\MySQLSchemaManager as DoctrineMySQLSchemaManager;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\BlobType;
use Doctrine\DBAL\Types\JsonType;
use Doctrine\DBAL\Types\TextType;
use TYPO3\CMS\Core\Database\Schema\Types\SetType;

/**
 * Extends the doctrine MySQLSchemaManager to restore introspection details TYPO3 relies on and
 * `doctrine/dbal 4` does not provide:
 *
 * - the `(DC2Type:<name>)` column comment type override,
 * - the values of `SET` columns: doctrine parses `ENUM` only, and the `COLUMN_TYPE` expression a
 *   `SET` would have to be parsed from is not carried on the introspected column,
 * - unquoting of `TEXT`/`BLOB`/`JSON` column defaults on Oracle MySQL, which reports them as an
 *   escaped and charset prefixed literal. MariaDB is already normalized by doctrine.
 *
 * Note: MySQLSchemaManager is used for both MySQL and MariaDB, doctrine provides no dedicated
 *       MariaDB schema manager.
 *
 * @internal not part of the public Core API.
 */
class MySQLSchemaManager extends DoctrineMySQLSchemaManager
{
    use ColumnTypeCommentTrait;
    use IntrospectedTablePostProcessingTrait;

    private const array MYSQL_ESCAPE_SEQUENCES = [
        '\\0' => "\0",
        "\\'" => "'",
        '\\"' => '"',
        '\\b' => "\b",
        '\\n' => "\n",
        '\\r' => "\r",
        '\\t' => "\t",
        '\\Z' => "\x1a",
        '\\\\' => '\\',
        '\\%' => '%',
        '\\_' => '_',

        // internally
        "''" => "'",
    ];

    private const array MYSQL_UNQUOTE_SEQUENCES = [
        "\\'" => "'",
        '\\"' => '"',
    ];

    protected function processIntrospectedTableStructure(Table $table): Table
    {
        return $this->concatenateIndexColumnPrefixLengths($table);
    }

    /**
     * MySQL index prefix lengths are reported as a separate `lengths` index option, while TYPO3
     * compares them concatenated to the column name (`slug(127)`), which is also how they are
     * written in `ext_tables.sql`. Without this alignment every prefixed index is detected as
     * changed on each database compare.
     *
     * @todo Adapt TYPO3 schema comparison to use the `lengths` index option instead, then drop this.
     */
    private function concatenateIndexColumnPrefixLengths(Table $table): Table
    {
        $indexes = [];
        $hasPrefixLength = false;
        foreach ($table->getIndexes() as $index) {
            if ($index->isPrimary()) {
                // Rebuilding the table re-adds the primary index from its constraint.
                continue;
            }
            $options = $index->getOptions();
            $lengths = $options['lengths'] ?? [];
            unset($options['lengths']);
            $columns = $index->getUnquotedColumns();
            foreach ($columns as $position => $columnName) {
                if (($lengths[$position] ?? null) === null) {
                    continue;
                }
                $columns[$position] = $columnName . '(' . $lengths[$position] . ')';
                $hasPrefixLength = true;
            }
            $indexes[] = new Index(
                $index->getName(),
                $columns,
                $index->isUnique(),
                $index->isPrimary(),
                $index->getFlags(),
                $options,
            );
        }
        if (!$hasPrefixLength) {
            return $table;
        }

        return new Table(
            $table->getName(),
            $table->getColumns(),
            $indexes,
            $table->getUniqueConstraints(),
            $table->getForeignKeys(),
            $table->getOptions(),
            null,
            $table->getPrimaryKeyConstraint(),
        );
    }

    /**
     * @param list<Column> $columns
     * @return list<Column>
     */
    protected function processIntrospectedColumns(string $tableName, array $columns): array
    {
        $setValues = null;
        foreach ($columns as $column) {
            $this->applyTypeFromColumnComment($column);
            if ($column->getType() instanceof SetType) {
                // Fetched lazily: the query is only needed for the rare tables actually using `SET`.
                $setValues ??= $this->fetchSetColumnValues($tableName);
                if (isset($setValues[$column->getName()])) {
                    $column->setValues($setValues[$column->getName()]);
                }
            }
            $this->applyTextAndBlobColumnDefault($column);
        }
        return $columns;
    }

    /**
     * Oracle MySQL reports `TEXT`/`BLOB`/`JSON` defaults from `information_schema` as an escaped
     * literal, optionally prefixed with the introducer of its character set, for example
     * `_utf8mb4\'foo\'`.
     */
    private function applyTextAndBlobColumnDefault(Column $column): void
    {
        if ($this->platform instanceof DoctrineMariaDBPlatform) {
            return;
        }
        $type = $column->getType();
        if (!($type instanceof TextType || $type instanceof BlobType || $type instanceof JsonType)) {
            return;
        }
        $default = $column->getDefault();
        if (!is_string($default)) {
            return;
        }
        $column->setDefault($this->normalizeTextAndBlobColumnDefault($default));
    }

    private function normalizeTextAndBlobColumnDefault(string $columnDefault): ?string
    {
        if ($columnDefault === 'NULL') {
            return null;
        }
        if (str_starts_with($columnDefault, '_')) {
            $columnDefault = substr($columnDefault, (mb_strpos($columnDefault, '\'') - 1));
        }
        if ($columnDefault === "\'\'") {
            return '';
        }
        if (preg_match("/^\\\'(.*)\\\'$/", trim($columnDefault), $matches) === 1) {
            return strtr(
                strtr($matches[1], self::MYSQL_ESCAPE_SEQUENCES),
                // MySQL saves quoted single-quote as escaped single-quote in the INFORMATION SCHEMA table, even
                // if it has been provided with double-quote quoting and is inconsistent for itself and enforces
                // a additional unquoting after the un-escaping step
                self::MYSQL_UNQUOTE_SEQUENCES
            );
        }
        return $columnDefault;
    }

    /**
     * @return array<string, list<string>> column name => values
     */
    private function fetchSetColumnValues(string $tableName): array
    {
        $sql = 'SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS'
            . " WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND DATA_TYPE = 'set'";

        $values = [];
        foreach ($this->connection->iterateNumeric($sql, [$this->connection->getDatabase(), $tableName]) as $row) {
            $values[(string)$row[0]] = $this->parseSetExpression((string)$row[1]);
        }
        return $values;
    }

    /**
     * Adopted from {@see \Doctrine\DBAL\Platforms\MySQL\MySQLMetadataProvider::parseEnumExpression()}.
     *
     * @return list<string>
     */
    private function parseSetExpression(string $expression): array
    {
        $result = preg_match_all("/'([^']*(?:''[^']*)*)'/", $expression, $matches);
        assert($result !== false);

        return array_map(
            static fn(string $match): string => strtr($match, ["''" => "'"]),
            $matches[1],
        );
    }
}
