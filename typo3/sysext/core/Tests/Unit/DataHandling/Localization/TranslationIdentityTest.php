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

namespace TYPO3\CMS\Core\Tests\Unit\DataHandling\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\Localization\TranslationIdentity;
use TYPO3\CMS\Core\Schema\FieldTypeFactory;
use TYPO3\CMS\Core\Schema\RelationMapBuilder;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TranslationIdentityTest extends UnitTestCase
{
    private TranslationIdentity $subject;
    private TcaSchemaFactory $tcaSchemaFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->expects($this->never())->method('getQueryBuilderForTable');
        $this->subject = new TranslationIdentity($connectionPool);
        $cache = self::createStub(PhpFrontend::class);
        $cache->method('has')->willReturn(false);
        $this->tcaSchemaFactory = new TcaSchemaFactory(
            new TcaSchemaBuilder(
                new RelationMapBuilder(self::createStub(FlexFormTools::class)),
                new FieldTypeFactory(),
            ),
            '',
            $cache
        );
        $this->tcaSchemaFactory->load([
            'not_language_aware' => [
                'ctrl' => [],
                'columns' => [
                    'title' => ['config' => ['type' => 'input']],
                ],
            ],
            'with_source' => [
                'ctrl' => [
                    'languageField' => 'sys_language_uid',
                    'transOrigPointerField' => 'l10n_parent',
                    'translationSource' => 'l10n_source',
                ],
                'columns' => [
                    'sys_language_uid' => ['config' => ['type' => 'language']],
                    'l10n_parent' => ['config' => ['type' => 'select', 'renderType' => 'selectSingle', 'foreign_table' => 'with_source']],
                    'l10n_source' => ['config' => ['type' => 'passthrough']],
                ],
            ],
            'without_source' => [
                'ctrl' => [
                    'languageField' => 'sys_language_uid',
                    'transOrigPointerField' => 'l10n_parent',
                ],
                'columns' => [
                    'sys_language_uid' => ['config' => ['type' => 'language']],
                    'l10n_parent' => ['config' => ['type' => 'select', 'renderType' => 'selectSingle', 'foreign_table' => 'without_source']],
                ],
            ],
        ]);
    }

    public static function getTranslationParentDataProvider(): iterable
    {
        yield 'not language aware' => ['not_language_aware', ['sys_language_uid' => 1, 'l10n_parent' => 3, 'l10n_source' => 4], 0];
        yield 'parent decides over source' => ['with_source', ['sys_language_uid' => 1, 'l10n_parent' => 3, 'l10n_source' => 4], 3];
        yield 'source of a copy in free mode' => ['with_source', ['sys_language_uid' => 1, 'l10n_parent' => 0, 'l10n_source' => 4], 4];
        yield 'no parent and no source' => ['with_source', ['sys_language_uid' => 1], 0];
        yield 'negative source' => ['with_source', ['sys_language_uid' => 1, 'l10n_parent' => 0, 'l10n_source' => -1], 0];
        yield 'source ignored without source field' => ['without_source', ['sys_language_uid' => 1, 'l10n_parent' => 0, 'l10n_source' => 4], 0];
    }

    #[DataProvider('getTranslationParentDataProvider')]
    #[Test]
    public function getTranslationParentReturnsRecordTheRowIsTranslationOf(string $table, array $row, int $expected): void
    {
        self::assertSame($expected, $this->subject->getTranslationParent($this->getSchema($table), $row));
    }

    public static function getConnectedParentDataProvider(): iterable
    {
        yield 'not language aware' => ['not_language_aware', ['sys_language_uid' => 1, 'l10n_parent' => 3], 0];
        yield 'connected translation' => ['with_source', ['sys_language_uid' => 1, 'l10n_parent' => 3, 'l10n_source' => 4], 3];
        yield 'copy in free mode' => ['with_source', ['sys_language_uid' => 1, 'l10n_parent' => 0, 'l10n_source' => 4], 0];
        yield 'default language' => ['with_source', ['sys_language_uid' => 0, 'l10n_parent' => 3], 0];
        yield 'all languages' => ['with_source', ['sys_language_uid' => -1, 'l10n_parent' => 3], 0];
    }

    #[DataProvider('getConnectedParentDataProvider')]
    #[Test]
    public function getConnectedParentReturnsDefaultLanguageRecordTheRowIsConnectedTo(string $table, array $row, int $expected): void
    {
        self::assertSame($expected, $this->subject->getConnectedParent($this->getSchema($table), $row));
    }

    #[Test]
    public function findTranslationRowsReturnsNothingForSchemaWithoutLanguageSupport(): void
    {
        self::assertSame([], $this->subject->findTranslationRows($this->getSchema('not_language_aware'), 1, null, null, [], 0, false));
    }

    private function getSchema(string $table): TcaSchema
    {
        return $this->tcaSchemaFactory->get($table);
    }
}
