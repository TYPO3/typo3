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

namespace TYPO3\CMS\Reports\Tests\Unit\Report\Status;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Schema\Parser\Lexer;
use TYPO3\CMS\Core\Database\Schema\Parser\Parser;
use TYPO3\CMS\Reports\Report\Status\DeclaredCollations;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DeclaredCollationsTest extends UnitTestCase
{
    private const STATEMENTS = [
        'CREATE TABLE sys_refindex (
            hash varchar(32) DEFAULT \'\' NOT NULL CHARACTER SET ascii COLLATE ascii_bin,
            tablename varchar(255) DEFAULT \'\' NOT NULL
        );',
        'CREATE TABLE be_users (
            user_settings json
        );',
        'CREATE TABLE tx_charsetonly (
            slug varchar(32) DEFAULT \'\' NOT NULL CHARACTER SET ascii
        );',
        'CREATE TABLE tx_collationonly (
            code varchar(32) DEFAULT \'\' NOT NULL COLLATE utf8mb4_bin
        );',
        'CREATE TABLE tx_tablelevel (
            title varchar(255) DEFAULT \'\' NOT NULL
        ) CHARACTER SET latin1 COLLATE latin1_german1_ci;',
    ];

    private DeclaredCollations $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $parser = new Parser(new Lexer());
        $tables = [];
        foreach (self::STATEMENTS as $statement) {
            $tables = [...$tables, ...$parser->parse($statement)];
        }
        $this->subject = DeclaredCollations::fromTables($tables);
    }

    public static function columnCollationDataProvider(): array
    {
        return [
            'declared collation' => ['sys_refindex', 'hash', 'ascii_bin', true],
            'table and column names are case-insensitive' => ['SYS_REFINDEX', 'HASH', 'ascii_bin', true],
            'collation deviating from the declared one' => ['sys_refindex', 'hash', 'ascii_general_ci', false],
            'column without declaration' => ['sys_refindex', 'tablename', 'latin1_swedish_ci', false],
            'unknown table' => ['tx_unknown', 'foo', 'latin1_swedish_ci', false],
            'any collation of a declared charset' => ['tx_charsetonly', 'slug', 'ascii_general_ci', true],
            'collation of another charset than the declared one' => ['tx_charsetonly', 'slug', 'latin1_bin', false],
            'json column with platform enforced collation' => ['be_users', 'user_settings', 'utf8mb4_bin', true],
            'collate without character set' => ['tx_collationonly', 'code', 'utf8mb4_bin', true],
            'table level declaration' => ['tx_tablelevel', 'title', 'latin1_german1_ci', true],
            'collation deviating from the table level declaration' => ['tx_tablelevel', 'title', 'latin1_swedish_ci', false],
        ];
    }

    #[DataProvider('columnCollationDataProvider')]
    #[Test]
    public function isColumnCollationDeclaredRespectsDeclarations(string $table, string $column, string $collation, bool $expected): void
    {
        self::assertSame($expected, $this->subject->isColumnCollationDeclared($table, $column, $collation));
    }

    public static function tableCollationDataProvider(): array
    {
        return [
            'declared collation' => ['tx_tablelevel', 'latin1_german1_ci', true],
            'collation deviating from the declared one' => ['tx_tablelevel', 'latin1_swedish_ci', false],
            'table without declaration' => ['sys_refindex', 'latin1_swedish_ci', false],
        ];
    }

    #[DataProvider('tableCollationDataProvider')]
    #[Test]
    public function isTableCollationDeclaredRespectsDeclarations(string $table, string $collation, bool $expected): void
    {
        self::assertSame($expected, $this->subject->isTableCollationDeclared($table, $collation));
    }
}
