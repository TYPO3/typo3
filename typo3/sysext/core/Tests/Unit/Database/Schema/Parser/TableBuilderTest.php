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

namespace TYPO3\CMS\Core\Tests\Unit\Database\Schema\Parser;

use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\DecimalType;
use Doctrine\DBAL\Types\FloatType;
use Doctrine\DBAL\Types\GuidType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\SmallIntType;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\TextType;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Schema\Parser\Lexer;
use TYPO3\CMS\Core\Database\Schema\Parser\Parser;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TableBuilderTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private Table $table;

    protected function setUp(): void
    {
        parent::setUp();
        $sqlFile = file_get_contents(__DIR__ . '/../Fixtures/tablebuilder.sql');
        $sqlReader = new SqlReader(new NoopEventDispatcher(), $this->createMock(PackageManager::class));
        $statements = $sqlReader->getCreateTableStatementArray($sqlFile);
        $parser = new Parser(new Lexer());
        $this->table = $parser->parse($statements[0])[0];
    }

    #[Test]
    public function hasExpectedTableName(): void
    {
        self::assertSame('aTestTable', $this->table->getName());
    }

    #[Test]
    public function hasExpectedTableEngine(): void
    {
        self::assertTrue($this->table->hasOption('engine'));
        self::assertSame('MyISAM', $this->table->getOption('engine'));
    }

    #[Test]
    public function hasExpectedTableCollation(): void
    {
        self::assertTrue($this->table->hasOption('charset'));
        self::assertSame('latin1', $this->table->getOption('charset'));
    }

    #[Test]
    public function hasExpectedTableCharacterSet(): void
    {
        self::assertTrue($this->table->hasOption('collate'));
        self::assertSame('latin1_german_cs', $this->table->getOption('collate'));
    }

    #[Test]
    public function hasExpectedTableRowFormat(): void
    {
        self::assertTrue($this->table->hasOption('row_format'));
        self::assertSame('DYNAMIC', $this->table->getOption('row_format'));
    }

    #[Test]
    public function hasExpectedTableAutoIncrementValue(): void
    {
        self::assertTrue($this->table->hasOption('auto_increment'));
        self::assertSame('1', $this->table->getOption('auto_increment'));
    }

    #[Test]
    public function isExpectedUidColumn(): void
    {
        $subject = $this->table->getColumn('uid');
        self::assertInstanceOf(IntegerType::class, $subject->getType());
        self::assertSame(11, $subject->getLength());
        self::assertFalse($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertNull($subject->getDefault());
        self::assertTrue($subject->getAutoincrement());
    }

    #[Test]
    public function isExpectedPidColumn(): void
    {
        $subject = $this->table->getColumn('pid');
        self::assertInstanceOf(IntegerType::class, $subject->getType());
        self::assertSame(11, $subject->getLength());
        self::assertFalse($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getAutoincrement());
        self::assertSame('0', $subject->getDefault());
    }

    #[Test]
    public function isExpectedTstampColumn(): void
    {
        $subject = $this->table->getColumn('tstamp');
        self::assertInstanceOf(IntegerType::class, $subject->getType());
        self::assertSame(11, $subject->getLength());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getAutoincrement());
        self::assertSame('0', $subject->getDefault());
    }

    #[Test]
    public function isExpectedSortingColumn(): void
    {
        $subject = $this->table->getColumn('sorting');
        self::assertInstanceOf(IntegerType::class, $subject->getType());
        self::assertSame(11, $subject->getLength());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getAutoincrement());
        self::assertSame(0, $subject->getDefault());
    }

    #[Test]
    public function isExpectedDeletedColumn(): void
    {
        $subject = $this->table->getColumn('deleted');
        self::assertInstanceOf(SmallIntType::class, $subject->getType());
        self::assertSame(1, $subject->getLength());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getAutoincrement());
        self::assertSame('0', $subject->getDefault());
    }

    #[Test]
    public function isExpectedTSconfigColumn(): void
    {
        $subject = $this->table->getColumn('TSconfig');
        self::assertInstanceOf(TextType::class, $subject->getType());
        self::assertSame(65535, $subject->getLength());
        self::assertFalse($subject->getNotnull());
        self::assertNull($subject->getDefault());
    }

    #[Test]
    public function isExpectedNoCacheColumn(): void
    {
        $subject = $this->table->getColumn('no_cache');
        self::assertInstanceOf(IntegerType::class, $subject->getType());
        self::assertSame(10, $subject->getLength());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getAutoincrement());
        self::assertSame('0', $subject->getDefault());
    }

    #[Test]
    public function isExpectedUnsignedDecimalColumn(): void
    {
        $subject = $this->table->getColumn('unsigned_decimal');
        self::assertInstanceOf(DecimalType::class, $subject->getType());
        self::assertSame(10, $subject->getPrecision());
        self::assertSame(2, $subject->getScale());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertSame('0.00', $subject->getDefault());
    }

    #[Test]
    public function isExpectedSignedDecimalColumn(): void
    {
        $subject = $this->table->getColumn('signed_decimal');
        self::assertInstanceOf(DecimalType::class, $subject->getType());
        self::assertSame(10, $subject->getPrecision());
        self::assertSame(2, $subject->getScale());
        self::assertFalse($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertSame('0.00', $subject->getDefault());
    }

    #[Test]
    public function isExpectedUnsignedDoubleColumn(): void
    {
        $subject = $this->table->getColumn('unsigned_double');
        self::assertInstanceOf(FloatType::class, $subject->getType());
        self::assertTrue($subject->getUnsigned());
        self::assertTrue($subject->getNotnull());
        self::assertSame('0', $subject->getDefault());
    }

    #[Test]
    public function isExpectedPrimaryKey(): void
    {
        $subject = $this->table->getPrimaryKey();
        self::assertInstanceOf(Index::class, $subject);
        self::assertTrue($subject->isPrimary());
        self::assertSame(['`uid`'], $subject->getColumns());
    }

    #[Test]
    public function isExpectedParentKey(): void
    {
        $subject = $this->table->getIndex('parent');
        self::assertTrue($subject->isUnique());
        self::assertSame(['`pid`', '`deleted`', '`sorting`'], $subject->getColumns());
    }

    #[Test]
    public function isExpectedNoCacheKey(): void
    {
        $subject = $this->table->getIndex('noCache');
        self::assertTrue($subject->isSimpleIndex());
        self::assertSame(['`no_cache`'], $subject->getColumns());
    }

    #[Test]
    public function isExpectedForeignKey(): void
    {
        $subject = $this->table->getForeignKey('fk_overlay');
        self::assertSame(['`pid`'], $subject->getForeignColumns());
        self::assertSame(['`uid`'], $subject->getLocalColumns());
        self::assertSame('any_foreign_table', $subject->getForeignTableName());
    }

    #[Test]
    public function hasColumnLengthOnIndex(): void
    {
        $subject = $this->table->getIndex('substring');
        self::assertSame(['`TSconfig`(80)'], $subject->getColumns());
    }

    #[Test]
    public function isExpectedTitle(): void
    {
        $subject = $this->table->getColumn('title');
        self::assertInstanceOf(StringType::class, $subject->getType());
        self::assertSame(255, $subject->getLength());
        self::assertSame('', $subject->getDefault());
        self::assertTrue($subject->getNotnull());
        self::assertFalse($subject->getFixed());
    }

    #[Test]
    public function isExpectedFixedTitle(): void
    {
        $subject = $this->table->getColumn('fixed_title');
        self::assertInstanceOf(StringType::class, $subject->getType());
        self::assertSame(200, $subject->getLength());
        self::assertSame('', $subject->getDefault());
        self::assertTrue($subject->getNotnull());
        self::assertTrue($subject->getFixed());
    }

    #[Test]
    public function isExpectedUuidOne(): void
    {
        $subject = $this->table->getColumn('uuid_one');
        self::assertInstanceOf(GuidType::class, $subject->getType());
        self::assertSame('c6e9c385-d15b-4ae1-9302-931c78f1a458', $subject->getDefault());
        self::assertTrue($subject->getNotnull());
    }

    #[Test]
    public function isExpectedUuidTwo(): void
    {
        $subject = $this->table->getColumn('uuid_two');
        self::assertInstanceOf(GuidType::class, $subject->getType());
        self::assertNull($subject->getDefault());
        self::assertFalse($subject->getNotnull());
    }

    #[Test]
    public function columnCharacterSetAndCollateSetBothPlatformOptions(): void
    {
        $subject = $this->table->getColumn('charset_collate');
        self::assertSame('ascii', $subject->getPlatformOptions()['charset'] ?? null);
        self::assertSame('ascii_bin', $subject->getPlatformOptions()['collation'] ?? null);
    }

    #[Test]
    public function columnCollateWithoutCharacterSetSetsCollationPlatformOption(): void
    {
        $subject = $this->table->getColumn('collate_only');
        self::assertSame('utf8mb4_bin', $subject->getPlatformOptions()['collation'] ?? null);
        self::assertArrayNotHasKey('charset', $subject->getPlatformOptions());
    }

    #[Test]
    public function columnCharacterSetWithoutCollateSetsOnlyCharsetPlatformOption(): void
    {
        $subject = $this->table->getColumn('charset_only');
        self::assertSame('ascii', $subject->getPlatformOptions()['charset'] ?? null);
        self::assertArrayNotHasKey('collation', $subject->getPlatformOptions());
    }
}
