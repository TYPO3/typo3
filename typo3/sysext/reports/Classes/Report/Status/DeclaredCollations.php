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

namespace TYPO3\CMS\Reports\Report\Status;

use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\JsonType;

/**
 * The CHARACTER SET / COLLATE declarations of the expected schema. A table or
 * column whose collation deviates from the connection's defaultTableOptions
 * on purpose - for example sys_refindex.hash using "CHARACTER SET ascii
 * COLLATE ascii_bin" - is declared here and must not be reported as error.
 *
 * @internal
 */
final readonly class DeclaredCollations
{
    /**
     * @param array<string, array{collation: string, charset: string}> $tables
     * @param array<string, array<string, array{collation: string, charset: string}|null>> $columns
     *        null marks a column whose collation the platform enforces
     */
    private function __construct(
        private array $tables,
        private array $columns,
    ) {}

    /**
     * @param iterable<Table> $tables
     */
    public static function fromTables(iterable $tables): self
    {
        $declaredTables = [];
        $declaredColumns = [];
        foreach ($tables as $table) {
            $tableName = strtolower($table->getName());
            $tableOptions = $table->getOptions();
            $tableDeclaration = [
                'collation' => strtolower((string)($tableOptions['collate'] ?? '')),
                'charset' => strtolower((string)($tableOptions['charset'] ?? '')),
            ];
            if ($tableDeclaration['collation'] !== '' || $tableDeclaration['charset'] !== '') {
                $declaredTables[$tableName] = $tableDeclaration;
            }
            foreach ($table->getColumns() as $column) {
                $columnName = strtolower($column->getName());
                if ($column->getType() instanceof JsonType) {
                    // MariaDB implements "json" as LONGTEXT and enforces the collation
                    // utf8mb4_bin on it, which can not be influenced at all.
                    $declaredColumns[$tableName][$columnName] = null;
                    continue;
                }
                $platformOptions = $column->getPlatformOptions();
                $columnDeclaration = [
                    'collation' => strtolower((string)($platformOptions['collation'] ?? '')),
                    'charset' => strtolower((string)($platformOptions['charset'] ?? '')),
                ];
                if ($columnDeclaration['collation'] !== '' || $columnDeclaration['charset'] !== '') {
                    $declaredColumns[$tableName][$columnName] = $columnDeclaration;
                }
            }
        }
        return new self($declaredTables, $declaredColumns);
    }

    public function isTableCollationDeclared(string $tableName, string $collation): bool
    {
        $declaration = $this->tables[strtolower($tableName)] ?? null;
        return $declaration !== null && $this->matches(strtolower($collation), $declaration);
    }

    /**
     * A column without a declaration of its own falls back to the declaration of its table.
     */
    public function isColumnCollationDeclared(string $tableName, string $columnName, string $collation): bool
    {
        $tableName = strtolower($tableName);
        $columnName = strtolower($columnName);
        if (array_key_exists($columnName, $this->columns[$tableName] ?? [])) {
            $declaration = $this->columns[$tableName][$columnName];
            return $declaration === null || $this->matches(strtolower($collation), $declaration);
        }
        return $this->isTableCollationDeclared($tableName, $collation);
    }

    /**
     * @param array{collation: string, charset: string} $declaration
     */
    private function matches(string $collation, array $declaration): bool
    {
        if ($declaration['collation'] !== '') {
            return $collation === $declaration['collation'];
        }
        // Only a charset is declared: any collation of that charset is valid,
        // since collation names are prefixed with the charset name.
        return str_starts_with($collation, $declaration['charset'] . '_');
    }
}
