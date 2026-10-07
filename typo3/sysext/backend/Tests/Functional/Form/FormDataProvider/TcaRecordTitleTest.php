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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\FormDataProvider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRawRecord;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TcaRecordTitleTest extends FunctionalTestCase
{
    private const array TCA = [
        'ctrl' => [
            'label' => 'title',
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
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectItems/be_users.csv');
    }

    #[DataProvider('addDataReturnsRecordTitleForCountryTypeDataProvider')]
    #[Test]
    public function addDataReturnsRecordTitleForCountryType(string $locale, string $labelField, string $inputCountry, string $expectedLabel): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create($locale);
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);

        $tca = [
            'ctrl' => [
                'label' => 'aField',
            ],
            'columns' => [
                'aField' => [
                    'config' => [
                        'type' => 'country',
                        'labelField' => $labelField,
                    ],
                ],
            ],
            'types' => [
                '0' => ['showitem' => 'aField'],
            ],
        ];
        $input = [
            'tableName' => 'aTable',
            'isInlineChild' => false,
            'databaseRow' => [
                'uid' => '1',
                'aField' => $inputCountry,
            ],
            'rawRecord' => new RawRecord(1, 0, ['aField' => $inputCountry], new ComputedProperties(), 'aTable'),
            'processedTca' => $tca,
            'tcaSchemata' => $this->get(TcaSchemaBuilder::class)->buildFromStructure(['aTable' => $tca]),
        ];

        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame($expectedLabel, $result['recordTitle']);
    }

    public static function addDataReturnsRecordTitleForCountryTypeDataProvider(): \Generator
    {
        yield 'Germany, localized name (in english)' => [
            'locale' => 'en',
            'labelField' => 'localizedName',
            'inputCountry' => 'DE',
            'expectedLabel' => 'Germany',
        ];
        yield 'Germany, localized name (in german)' => [
            'locale' => 'de_DE',
            'labelField' => 'localizedName',
            'inputCountry' => 'DE',
            'expectedLabel' => 'Deutschland',
        ];
        yield 'Germany, english / default name' => [
            'locale' => 'en',
            'labelField' => 'name',
            'inputCountry' => 'DE',
            'expectedLabel' => 'Germany',
        ];
        yield 'Germany, official name' => [
            'locale' => 'en',
            'labelField' => 'officialName',
            'inputCountry' => 'DE',
            'expectedLabel' => 'Federal Republic of Germany',
        ];
        yield 'Austria, localized official name' => [
            'locale' => 'en',
            'labelField' => 'localizedOfficialName',
            'inputCountry' => 'AT',
            'expectedLabel' => 'Republic of Austria',
        ];
        yield 'Austria, localized official name (german)' => [
            'locale' => 'de_DE',
            'labelField' => 'localizedOfficialName',
            'inputCountry' => 'AT',
            'expectedLabel' => 'Republik Österreich',
        ];
        yield 'Denmark, iso2' => [
            'locale' => 'en',
            'labelField' => 'iso2',
            'inputCountry' => 'AT',
            'expectedLabel' => 'AT',
        ];
        yield 'Denmark, iso3' => [
            'locale' => 'en',
            'labelField' => 'iso3',
            'inputCountry' => 'AT',
            'expectedLabel' => 'AUT',
        ];
        yield 'Invalid Country' => [
            'locale' => 'en',
            'labelField' => 'iso3',
            'inputCountry' => 'NOTHING',
            'expectedLabel' => 'NOTHING',
        ];
    }

    #[Test]
    public function addDataThrowsExceptionWithMissingLabel(): void
    {
        $tca = self::TCA;
        unset($tca['ctrl']['label']);
        $input = $this->getInput('default', $tca);
        // The label of the schema is evaluated, not the one of processedTca
        $input['processedTca']['ctrl']['label'] = 'title';
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1443706103);
        $this->get(TcaRecordTitle::class)->addData($input);
    }

    #[Test]
    public function addDataResolvesRecordTitleFromRawRecord(): void
    {
        $input = $this->getInput();
        $input['databaseRow']['title'] = 'Processed title';
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('Title', $result['recordTitle']);
    }

    #[Test]
    public function addDataUsesRecordTypeOfRawRecord(): void
    {
        $input = $this->getInput();
        // The record type of the raw record differs from the value of the type field
        $input['rawRecord'] = new RawRecord(1, 0, $input['rawRecord']->toArray(), new ComputedProperties(), 'tx_virtual.special');
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('First category', $result['recordTitle']);
    }

    #[Test]
    public function addDataThrowsExceptionWithoutRawRecord(): void
    {
        $input = $this->getInput();
        $input['rawRecord'] = null;
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1791451388);
        $this->get(TcaRecordTitle::class)->addData($input);
    }

    #[Test]
    public function addDataReturnsUidOfNotYetPersistedRecord(): void
    {
        $input = $this->getInput();
        $input['processedTca']['ctrl']['label'] = 'uid';
        $tca = self::TCA;
        $tca['ctrl']['label'] = 'uid';
        $input['tcaSchemata'] = $this->get(TcaSchemaBuilder::class)->buildFromStructure(['tx_virtual' => $tca]);
        $input['databaseRow']['uid'] = 'NEW123';
        $input['recordTypeValue'] = 'default';
        $input = $this->get(DatabaseRawRecord::class)->addData($input);
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('NEW123', $result['recordTitle']);
    }

    #[Test]
    public function addDataPassesRawRowToLabelUserFunction(): void
    {
        $tca = self::TCA;
        $tca['ctrl']['label_userFunc'] = static function (array &$parameters): void {
            $parameters['title'] = $parameters['row']['category'] . ' ' . $parameters['options']['suffix'];
        };
        $tca['ctrl']['label_userFunc_options'] = ['suffix' => 'with options'];
        $input = $this->getInput('default', $tca);
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('first with options', $result['recordTitle']);
    }

    #[Test]
    public function addDataPassesRawRowToLabelUserFunctionOfRecordType(): void
    {
        $tca = self::TCA;
        $tca['types']['special']['label_userFunc'] = static function (array &$parameters): void {
            $parameters['title'] = 'special ' . $parameters['row']['category'];
        };
        $input = $this->getInput('special', $tca);
        // As merged by TcaTypesCtrlOverrides
        $input['processedTca']['ctrl']['label_userFunc'] = $tca['types']['special']['label_userFunc'];
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('special first', $result['recordTitle']);
    }

    #[Test]
    public function addDataPassesProcessedDatabaseRowToFormattedLabelUserFunctionOfInlineChild(): void
    {
        $input = $this->getInput();
        $input['isInlineChild'] = true;
        $input['inlineParentConfig'] = ['foreign_label' => 'title'];
        $input['processedTca']['ctrl']['formattedLabel_userFunc'] = static function (array &$parameters): void {
            $parameters['title'] = 'formatted ' . implode(',', $parameters['row']['category']);
        };
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('formatted first', $result['recordTitle']);
    }

    #[Test]
    public function addDataResolvesForeignLabelOfInlineChild(): void
    {
        $input = $this->getInput();
        $input['isInlineChild'] = true;
        $input['inlineParentConfig'] = ['foreign_label' => 'category'];
        $input['processedTca']['ctrl']['label_userFunc'] = static function (array &$parameters): void {
            $parameters['title'] = 'Value that must not be used';
        };
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('First category', $result['recordTitle']);
    }

    #[Test]
    public function addDataResolvesSymmetricLabelOfInlineChild(): void
    {
        $input = $this->getInput();
        $input['isInlineChild'] = true;
        $input['isOnSymmetricSide'] = true;
        $input['inlineParentConfig'] = ['foreign_label' => 'title', 'symmetric_label' => 'category'];
        $result = $this->get(TcaRecordTitle::class)->addData($input);
        self::assertSame('First category', $result['recordTitle']);
    }

    #[Test]
    public function addDataStopsAtCyclicRelations(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);
        $GLOBALS['TCA']['pages']['ctrl']['label'] = 'shortcut';
        unset($GLOBALS['TCA']['pages']['ctrl']['label_alt']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 2, 'pid' => 0, 'title' => 'Page 2', 'doktype' => 4, 'shortcut' => 3]);
        $connection->insert('pages', ['uid' => 3, 'pid' => 0, 'title' => 'Page 3', 'doktype' => 4, 'shortcut' => 2]);
        $rawRow = ['uid' => 2, 'pid' => 0, 'doktype' => 4, 'shortcut' => 3];
        $input = [
            'tableName' => 'pages',
            'isInlineChild' => false,
            'databaseRow' => $rawRow,
            'rawRecord' => new RawRecord(2, 0, $rawRow, new ComputedProperties(), 'pages.4'),
            'processedTca' => $GLOBALS['TCA']['pages'],
            'tcaSchemata' => $this->get(TcaSchemaFactory::class),
        ];

        // Page 2 shows the title of page 3, which shows page 2 again, which is only referenced by its uid
        self::assertSame('[2]', $this->get(TcaRecordTitle::class)->addData($input)['recordTitle']);
    }

    private function getInput(string $recordType = 'default', array $tca = self::TCA): array
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $rawRow = ['uid' => 1, 'pid' => 0, 'title' => 'Title', 'category' => 'first', 'record_type' => $recordType];
        return [
            'tableName' => 'tx_virtual',
            'isInlineChild' => false,
            'isOnSymmetricSide' => false,
            'inlineParentConfig' => [],
            'databaseRow' => ['category' => ['first'], 'record_type' => [$recordType]] + $rawRow,
            'rawRecord' => new RawRecord(1, 0, $rawRow, new ComputedProperties(), 'tx_virtual.' . $recordType),
            'processedTca' => $tca,
            'tcaSchemata' => $this->get(TcaSchemaBuilder::class)->buildFromStructure(['tx_virtual' => $tca]),
        ];
    }
}
