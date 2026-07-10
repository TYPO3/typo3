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

namespace TYPO3\CMS\Backend\Tests\Functional\Record;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Record\RecordValueRenderer;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordValueRendererTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    #[Test]
    public function getProcessedTitleForRecordReturnsLabelFieldValue(): void
    {
        $record = $this->createRecord(['title' => 'Title', 'category' => 'first']);
        self::assertSame('Title', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $this->getSchema()));
    }

    #[Test]
    public function getProcessedTitleForRecordUsesFieldConfigurationOfGivenSchemaForLabelAlt(): void
    {
        // "tx_virtual" is not part of the global TCA, like the tables of the site configuration
        $record = $this->createRecord(['title' => '', 'category' => 'first']);
        self::assertSame('First category', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $this->getSchema()));
    }

    #[Test]
    public function getProcessedTitleForRecordReturnsEmptyStringIfNoTitleCanBeResolved(): void
    {
        $record = $this->createRecord(['title' => '', 'category' => '']);
        self::assertSame('', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $this->getSchema()));
    }

    #[Test]
    public function getProcessedTitleForRecordUsesRecordTypeOfRecordObject(): void
    {
        // The record type of the record object is used, not the value of the type field
        $record = new RawRecord(
            1,
            0,
            ['title' => 'Title', 'category' => 'first', 'record_type' => 'default'],
            new ComputedProperties(),
            'tx_virtual.special'
        );
        self::assertSame('First category', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $this->getSchema()));
    }

    #[Test]
    public function getProcessedTitleForRecordFieldReturnsProcessedFieldValue(): void
    {
        $record = $this->createRecord(['title' => 'Title', 'category' => 'first']);
        self::assertSame('First category', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecordField($record, 'category', $this->getSchema()));
    }

    #[Test]
    public function getProcessedTitleForRecordReturnsItemLabelOfRadioFieldOfGivenSchema(): void
    {
        $schema = $this->buildSchema(
            ['label' => 'mode'],
            ['mode' => ['config' => ['type' => 'radio', 'items' => [['label' => 'Foo', 'value' => '1'], ['label' => 'Bar', 'value' => '2']]]]]
        );
        $record = new RawRecord(1, 0, ['mode' => '2'], new ComputedProperties(), 'tx_virtual');
        self::assertSame('Bar', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[Test]
    public function getProcessedTitleForRecordReturnsUidOfNotYetPersistedRecord(): void
    {
        $schema = $this->buildSchema(['label' => 'uid'], ['title' => ['config' => ['type' => 'input']]]);
        $record = new RawRecord(0, 0, ['uid' => 'NEW123', 'title' => 'Title'], new ComputedProperties(), 'tx_virtual');
        self::assertSame('NEW123', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[Test]
    public function getProcessedTitleForRecordUsesLabelAltIfLabelFieldHasNoRelations(): void
    {
        $schema = $this->buildSchema(
            ['label' => 'relations', 'label_alt' => 'title'],
            [
                'relations' => ['config' => ['type' => 'group', 'allowed' => 'pages']],
                'title' => ['config' => ['type' => 'input']],
            ]
        );
        $record = new RawRecord(0, 0, ['uid' => 'NEW123', 'relations' => '', 'title' => 'Title'], new ComputedProperties(), 'tx_virtual');
        self::assertSame('Title', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[Test]
    public function getProcessedTitleForRecordUsesLabelAltIfLabelFieldHasNoRelationsWithPostProcessValueHook(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_befunc.php']['postProcessValue'][] = static function (array $parameters): string {
            return $parameters['value'] === '' ? '' : '<' . $parameters['value'] . '>';
        };
        $schema = $this->buildSchema(
            ['label' => 'relations', 'label_alt' => 'title'],
            [
                'relations' => ['config' => ['type' => 'group', 'allowed' => 'pages']],
                'title' => ['config' => ['type' => 'input']],
            ]
        );
        $record = new RawRecord(1, 0, ['relations' => '', 'title' => 'Title'], new ComputedProperties(), 'tx_virtual');
        $title = $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema);
        unset($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_befunc.php']['postProcessValue']);
        self::assertSame('<Title>', $title);
    }

    #[Test]
    public function getProcessedTitleForRecordStripsTagsAndTrimsLabelFieldValue(): void
    {
        $schema = $this->buildSchema(['label' => 'text'], ['text' => ['config' => ['type' => 'text']]]);
        $record = new RawRecord(1, 0, ['text' => '  <p>Text</p> '], new ComputedProperties(), 'tx_virtual');
        self::assertSame('Text', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[Test]
    public function getProcessedTitleForRecordFormatsDateTimeObjectOfLabelField(): void
    {
        $schema = $this->buildSchema(['label' => 'date'], ['date' => ['config' => ['type' => 'datetime', 'format' => 'time', 'dbType' => 'datetime']]]);
        $record = new RawRecord(1, 0, ['date' => new \DateTimeImmutable('2024-01-01 13:37:00')], new ComputedProperties(), 'tx_virtual');
        self::assertSame('13:37', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    public static function getProcessedTitleForRecordFormatsLabelFieldValueDataProvider(): \Generator
    {
        yield 'checkbox without items' => [
            'config' => ['type' => 'check'],
            'value' => '1',
            'expected' => 'Yes',
        ];
        yield 'checkbox with multiple items' => [
            'config' => ['type' => 'check', 'items' => [['label' => 'First'], ['label' => 'Second'], ['label' => 'Third']]],
            'value' => '5',
            'expected' => 'First, Third',
        ];
        yield 'time with seconds' => [
            'config' => ['type' => 'datetime', 'format' => 'timesec', 'dbType' => 'time'],
            'value' => '13:37:42',
            'expected' => '13:37:42',
        ];
        yield 'password' => [
            'config' => ['type' => 'password'],
            'value' => '$argon2i$v=19$m=65536,t=16,p=1$hash',
            'expected' => '********',
        ];
        yield 'number zero' => [
            'config' => ['type' => 'number'],
            'value' => '0',
            'expected' => '0',
        ];
        yield 'coordinate' => [
            'config' => ['type' => 'coordinate'],
            'value' => '{"lat":48.2082,"lng":16.3738}',
            'expected' => '48.2082, 16.3738',
        ];
        yield 'coordinate decoded by FormEngine' => [
            'config' => ['type' => 'coordinate'],
            'value' => ['lat' => 48.2082, 'lng' => -16.3738],
            'expected' => '48.2082, -16.3738',
        ];
        yield 'coordinate with scale' => [
            'config' => ['type' => 'coordinate', 'scale' => 2],
            'value' => ['lat' => 48.2082, 'lng' => 16.3738],
            'expected' => '48.21, 16.37',
        ];
        yield 'coordinate without value' => [
            'config' => ['type' => 'coordinate'],
            'value' => null,
            'expected' => '',
        ];
        yield 'coordinate out of range' => [
            'config' => ['type' => 'coordinate'],
            'value' => ['lat' => 200, 'lng' => 0],
            'expected' => '',
        ];
    }

    #[DataProvider('getProcessedTitleForRecordFormatsLabelFieldValueDataProvider')]
    #[Test]
    public function getProcessedTitleForRecordFormatsLabelFieldValue(array $config, mixed $value, string $expected): void
    {
        $schema = $this->buildSchema(['label' => 'field'], ['field' => ['config' => $config]]);
        $record = new RawRecord(1, 0, ['field' => $value], new ComputedProperties(), 'tx_virtual');
        self::assertSame($expected, $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    public static function getProcessedTitleForRecordEvaluatesLabelAltForceDataProvider(): \Generator
    {
        yield 'empty additional field is skipped' => [
            'row' => ['title' => 'Title', 'subtitle' => '', 'description' => 'Description'],
            'expected' => 'Title, Description',
        ];
        yield 'label field value "0" is kept' => [
            'row' => ['title' => '0', 'subtitle' => 'Subtitle', 'description' => ''],
            'expected' => '0, Subtitle',
        ];
        yield 'additional field value "0" is kept' => [
            'row' => ['title' => '', 'subtitle' => '0', 'description' => 'Description'],
            'expected' => '0, Description',
        ];
        yield 'less-than and greater-than signs of input fields are kept, tags of text fields are stripped' => [
            'row' => ['title' => 'Kids <12 years', 'subtitle' => 'a<b and c>d', 'description' => '<p>Description</p>'],
            'expected' => 'Kids <12 years, a<b and c>d, Description',
        ];
        yield 'text field consisting of whitespace in tags is skipped' => [
            'row' => ['title' => 'Title', 'subtitle' => '', 'description' => "<p>\n</p>"],
            'expected' => 'Title',
        ];
    }

    #[Test]
    public function getProcessedTitleForRecordFallsBackToLabelAltIfLabelFieldConsistsOfWhitespaceInTags(): void
    {
        $schema = $this->buildSchema(
            ['label' => 'description', 'label_alt' => 'title'],
            [
                'description' => ['config' => ['type' => 'text']],
                'title' => ['config' => ['type' => 'input']],
            ]
        );
        $record = new RawRecord(1, 0, ['description' => '<p> </p>', 'title' => 'Title'], new ComputedProperties(), 'tx_virtual');
        self::assertSame('Title', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[DataProvider('getProcessedTitleForRecordEvaluatesLabelAltForceDataProvider')]
    #[Test]
    public function getProcessedTitleForRecordEvaluatesLabelAltForce(array $row, string $expected): void
    {
        $schema = $this->buildSchema(
            ['label' => 'title', 'label_alt' => 'subtitle,description', 'label_alt_force' => true],
            [
                'title' => ['config' => ['type' => 'input']],
                'subtitle' => ['config' => ['type' => 'input']],
                'description' => ['config' => ['type' => 'text']],
            ]
        );
        $record = new RawRecord(1, 0, $row, new ComputedProperties(), 'tx_virtual');
        self::assertSame($expected, $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record, $schema));
    }

    #[Test]
    public function getProcessedTitleForRecordThrowsExceptionForSchemaOfRecordType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1791409498);
        $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord(
            $this->createRecord(['title' => 'Title', 'category' => 'first']),
            $this->getSchema()->getSubSchema('special')
        );
    }

    #[Test]
    public function getProcessedTitleForRecordThrowsExceptionIfSchemaDoesNotMatchTableOfRecord(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1791409498);
        $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord(
            new RawRecord(1, 0, ['title' => 'Title'], new ComputedProperties(), 'tx_other'),
            $this->getSchema()
        );
    }

    #[Test]
    public function getProcessedTitleForRecordUsesSchemaOfTableOfRecordIfNoSchemaIsGiven(): void
    {
        $record = new RawRecord(1, 0, ['title' => 'Page title', 'doktype' => 1], new ComputedProperties(), 'pages.1');
        self::assertSame('Page title', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecord($record));
    }

    #[Test]
    public function getProcessedTitleForRecordFieldUsesSchemaOfTableOfRecordIfNoSchemaIsGiven(): void
    {
        $record = new RawRecord(1, 0, ['title' => 'Page title', 'nav_title' => 'Navigation title'], new ComputedProperties(), 'pages');
        self::assertSame('Navigation title', $this->get(RecordValueRenderer::class)->getProcessedTitleForRecordField($record, 'nav_title'));
    }

    private function buildSchema(array $ctrl, array $columns): TcaSchema
    {
        return $this->get(TcaSchemaBuilder::class)->buildFromStructure([
            'tx_virtual' => [
                'ctrl' => $ctrl,
                'columns' => $columns,
                'types' => ['0' => ['showitem' => implode(',', array_keys($columns))]],
            ],
        ])->get('tx_virtual');
    }

    private function getSchema(): TcaSchema
    {
        return $this->get(TcaSchemaBuilder::class)->buildFromStructure([
            'tx_virtual' => [
                'ctrl' => [
                    'label' => 'title',
                    'label_alt' => 'category',
                    'type' => 'record_type',
                ],
                'columns' => [
                    'title' => ['config' => ['type' => 'input']],
                    'category' => ['config' => ['type' => 'select', 'items' => [['label' => 'First category', 'value' => 'first']]]],
                    'record_type' => ['config' => ['type' => 'select', 'items' => []]],
                ],
                'types' => [
                    'default' => ['showitem' => 'title,category,record_type'],
                    'special' => ['showitem' => 'title,category,record_type', 'label' => 'category'],
                ],
            ],
        ])->get('tx_virtual');
    }

    private function createRecord(array $properties): RawRecord
    {
        return new RawRecord(1, 0, $properties + ['record_type' => 'default'], new ComputedProperties(), 'tx_virtual.default');
    }
}
