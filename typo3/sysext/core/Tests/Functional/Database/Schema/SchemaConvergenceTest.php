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

namespace TYPO3\CMS\Core\Tests\Functional\Database\Schema;

use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * A schema update has to converge: applying what the comparison reports must leave nothing behind
 * that the next comparison reports again.
 */
final class SchemaConvergenceTest extends AbstractSchemaBasedTestCase
{
    protected array $tablesToDrop = ['a_test_table'];

    /**
     * SQLite cannot alter a table in place, it rebuilds it - and it works out which indexes the
     * rebuilt table keeps by resolving their columns against the columns of the table. An index
     * whose columns cannot be resolved that way is dropped although it was no part of the change,
     * the next comparison offers it again, and that rebuild drops the one which was just added. The
     * two then keep replacing each other and the update never finishes.
     */
    #[Test]
    public function addingAnIndexKeepsTheIndexesThatWereAlreadyThere(): void
    {
        $schemaMigrator = $this->createSchemaMigrator();
        $this->prepareTestTable($schemaMigrator, __DIR__ . '/../Fixtures/newTable.sql');

        $sqlCode = (string)file_get_contents(__DIR__ . '/../Fixtures/addColumnWithIndex.sql');
        $this->verifyMigrationResult(
            $schemaMigrator->install($this->createSqlReader()->getCreateTableStatementArray($sqlCode))
        );

        // Not looked up by name: SQLite needs index names to be unique for the whole database, so
        // the comparison gives them a suffix there.
        $indexedColumns = array_map(
            static fn($index): array => $index->getColumns(),
            array_values($this->getTableDetails('a_test_table')->getIndexes())
        );
        self::assertContains(['sorting'], $indexedColumns, 'the added index is missing');
        self::assertContains(['pid'], $indexedColumns, 'an index that was no part of the change was dropped');

        // Nothing may be left over. This is what makes a second run a no-op instead of the start of
        // an endless back and forth between two rebuilds.
        $this->verifyCleanDatabaseState($sqlCode);
    }

    /**
     * doctrine/dbal maps a PostgreSQL "jsonb" column to the Doctrine type "json". The comparison
     * declares a column by its type, so it took the column for "json" and offered to change it to
     * "jsonb" again after every update.
     */
    #[Test]
    public function jsonbColumnIsIntrospectedWithTheTypeItWasCreatedWith(): void
    {
        $schemaManager = $this->getSchemaManager();
        $table = new Table('a_test_table');
        $table->addColumn('uid', Types::INTEGER, ['notnull' => true]);
        $table->addColumn('test_field', Types::JSONB, ['notnull' => false]);
        $table->setPrimaryKey(['uid']);
        $schemaManager->createTable($table);

        $platform = $this->get(ConnectionPool::class)->getConnectionByName('Default')->getDatabasePlatform();
        // The schema comparison introspects all tables at once, which resolves the types differently than
        // introspecting a single table
        $introspectedTables = array_filter(
            $schemaManager->introspectTables(),
            static fn(Table $table): bool => $table->getName() === 'a_test_table'
        );
        $introspectedType = array_values($introspectedTables)[0]->getColumn('test_field')->getType();

        self::assertSame(
            Type::getType(Types::JSONB)->getSQLDeclaration([], $platform),
            $introspectedType->getSQLDeclaration([], $platform)
        );
    }
}
