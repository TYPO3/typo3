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

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\DBAL\Schema\Table;

/**
 * Routes every table introspection entry point through a single post-processing method.
 *
 * TYPO3 has to adjust introspection results that doctrine/dbal does not provide by itself, most
 * notably the column comment based Doctrine type override removed with `doctrine/dbal 4`.
 *
 * This used to be implemented by overriding the `_getPortable*()` hooks. Those belong to the
 * deprecated {@see AbstractSchemaManager::listTables()} code path and are not consulted by the
 * `introspect*()` methods, which resolve metadata through
 * {@see \Doctrine\DBAL\Platforms\AbstractPlatform::createMetadataProvider()} instead. Decorating the
 * metadata provider is not possible either: the platforms narrow the return type of that method to
 * their concrete provider, and those are `final readonly`.
 *
 * Post-processing the introspected {@see Table} objects is therefore the remaining extension point.
 * It only touches public, non-deprecated API, and {@see \Doctrine\DBAL\Schema\Column} is mutable, so
 * no object has to be rebuilt.
 *
 * @internal for use in the extended {@see AbstractSchemaManager} hierarchy, not part of public Core API.
 */
trait IntrospectedTablePostProcessingTrait
{
    /**
     * @return list<Table>
     */
    public function introspectTables(): array
    {
        return array_map(
            fn(Table $table): Table => $this->processIntrospectedTable($table),
            parent::introspectTables(),
        );
    }

    /**
     * doctrine builds the table from {@see introspectTableColumns()}, so the columns are already
     * processed and only the table level adjustments are left. Processing them twice is not
     * idempotent on every platform.
     */
    public function introspectTableByUnquotedName(string $tableName, ?string $schemaName = null): Table
    {
        return $this->processIntrospectedTableStructure(parent::introspectTableByUnquotedName($tableName, $schemaName));
    }

    /**
     * Columns are already processed, see {@see introspectTableByUnquotedName()}.
     */
    public function introspectTableByQuotedName(string $tableName, ?string $schemaName = null): Table
    {
        return $this->processIntrospectedTableStructure(parent::introspectTableByQuotedName($tableName, $schemaName));
    }

    /**
     * The deprecated entry point builds the table from `listTableColumns()`, which does not pass
     * {@see introspectTableColumns()}, so the columns have to be processed here.
     */
    public function introspectTable(string $name): Table
    {
        return $this->processIntrospectedTable(parent::introspectTable($name));
    }

    /**
     * Both `introspectTableColumnsBy*Name()` variants delegate here, so overriding this single
     * method covers the whole column introspection API.
     *
     * @return list<Column>
     */
    public function introspectTableColumns(OptionallyQualifiedName $tableName): array
    {
        return $this->processIntrospectedColumns(
            $tableName->getUnqualifiedName()->getValue(),
            parent::introspectTableColumns($tableName),
        );
    }

    /**
     * For tables whose columns have not been processed yet.
     */
    protected function processIntrospectedTable(Table $table): Table
    {
        $this->processIntrospectedColumns($table->getName(), $table->getColumns());
        return $this->processIntrospectedTableStructure($table);
    }

    /**
     * Table level adjustments, applied once the columns are processed. Nothing to do by default.
     */
    protected function processIntrospectedTableStructure(Table $table): Table
    {
        return $table;
    }

    /**
     * Applies the TYPO3 specific adjustments to freshly introspected columns. The columns are
     * mutated in place and returned for convenience.
     *
     * @param list<Column> $columns
     * @return list<Column>
     */
    abstract protected function processIntrospectedColumns(string $tableName, array $columns): array;
}
