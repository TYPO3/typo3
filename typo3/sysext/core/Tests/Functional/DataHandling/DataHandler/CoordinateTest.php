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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\DataHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Coordinate\Coordinate;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests related to DataHandler type=coordinate handling
 */
final class CoordinateTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_datahandler',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/DataSet/Coordinate.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    public static function coordinateValueIsStoredDataProvider(): array
    {
        return [
            'json string' => ['{"lat":47.0707,"lng":15.4395}'],
            'comma string' => ['47.0707,15.4395'],
            'array' => [['lat' => 47.0707, 'lng' => 15.4395]],
            'value object' => [new Coordinate(47.0707, 15.4395)],
        ];
    }

    #[DataProvider('coordinateValueIsStoredDataProvider')]
    #[Test]
    public function coordinateValueIsStored(string|array|Coordinate $value): void
    {
        $this->processDatamap(1, $value);

        self::assertSame(['lat' => 47.0707, 'lng' => 15.4395], $this->getStoredValue(1));
    }

    public static function coordinateValueIsRoundedToScaleDataProvider(): array
    {
        return [
            'default scale of 6' => [null, '{"lat":47.07071234567,"lng":-15.4395005}', ['lat' => 47.070712, 'lng' => -15.439501]],
            'configured scale' => [2, '47.0757,15.4344', ['lat' => 47.08, 'lng' => 15.43]],
            'scale 0 rounds to whole numbers' => [0, '47.5,-15.5', ['lat' => 48.0, 'lng' => -16.0]],
            'scale is limited to 10' => [15, '{"lat":0.123456789012345,"lng":0}', ['lat' => 0.123456789, 'lng' => 0.0]],
        ];
    }

    #[DataProvider('coordinateValueIsRoundedToScaleDataProvider')]
    #[Test]
    public function coordinateValueIsRoundedToScale(?int $scale, string $value, array $expected): void
    {
        if ($scale !== null) {
            $GLOBALS['TCA']['tt_content']['columns']['tx_testdatahandler_coordinate']['config']['scale'] = $scale;
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        }

        $this->processDatamap(1, $value);

        self::assertSame($expected, $this->getStoredValue(1));
    }

    #[Test]
    public function updatingCoordinateWithUnchangedValueDoesNotAddHistory(): void
    {
        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');
        $historyCount = $this->getHistoryCount(1);

        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');

        self::assertSame($historyCount, $this->getHistoryCount(1));
    }

    #[Test]
    public function updatingCoordinateWithChangedValueAddsHistory(): void
    {
        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');
        $historyCount = $this->getHistoryCount(1);

        $this->processDatamap(1, '{"lat":48.2082,"lng":16.3738}');

        self::assertSame($historyCount + 1, $this->getHistoryCount(1));
    }

    public static function invalidCoordinateValueDataProvider(): array
    {
        return [
            'not a coordinate' => ['Vienna'],
            'decimal commas' => ['47,07, 15,43'],
            'out of range' => ['{"lat":47.0707,"lng":376}'],
        ];
    }

    #[DataProvider('invalidCoordinateValueDataProvider')]
    #[Test]
    public function invalidCoordinateValueKeepsStoredValue(string $value): void
    {
        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');

        $this->processDatamap(1, $value);

        self::assertSame(['lat' => 47.0707, 'lng' => 15.4395], $this->getStoredValue(1));
    }

    #[Test]
    public function emptyCoordinateValueRemovesStoredValue(): void
    {
        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');

        $this->processDatamap(1, '');

        self::assertNull($this->getStoredValue(1));
    }

    #[Test]
    public function emptyValueOfRequiredCoordinateKeepsStoredValue(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['tx_testdatahandler_coordinate']['config']['required'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->processDatamap(1, '{"lat":47.0707,"lng":15.4395}');

        $this->processDatamap(1, '');

        self::assertSame(['lat' => 47.0707, 'lng' => 15.4395], $this->getStoredValue(1));
    }

    #[Test]
    public function emptyValueOfRequiredCoordinateInFlexFormKeepsStoredValue(): void
    {
        $dataStructure = &$GLOBALS['TCA']['tt_content']['columns']['tx_testdatahandler_coordinate_flex']['config']['ds'];
        $dataStructure = str_replace('<type>coordinate</type>', '<type>coordinate</type><required>1</required>', $dataStructure);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->processDatamap(1, $this->createFlexFormValue('48.2082,16.3738'), 'tx_testdatahandler_coordinate_flex');

        $this->processDatamap(1, $this->createFlexFormValue(''), 'tx_testdatahandler_coordinate_flex');

        self::assertSame('{"lat":48.2082,"lng":16.3738}', $this->getStoredFlexFormValue(1));
    }

    public static function coordinateValueInFlexFormIsStoredAsJsonDataProvider(): array
    {
        return [
            'valid value' => ['47.0707,15.4395', '{"lat":47.0707,"lng":15.4395}'],
            'whole numbers' => ['47,15', '{"lat":47.0,"lng":15.0}'],
            'empty value' => ['', ''],
            'invalid value keeps stored value' => ['Vienna', '{"lat":48.2082,"lng":16.3738}'],
        ];
    }

    #[DataProvider('coordinateValueInFlexFormIsStoredAsJsonDataProvider')]
    #[Test]
    public function coordinateValueInFlexFormIsStoredAsJson(string $value, string $expected): void
    {
        $this->processDatamap(1, $this->createFlexFormValue('48.2082,16.3738'), 'tx_testdatahandler_coordinate_flex');

        $this->processDatamap(1, $this->createFlexFormValue($value), 'tx_testdatahandler_coordinate_flex');

        self::assertSame($expected, $this->getStoredFlexFormValue(1));
    }

    private function getStoredFlexFormValue(int $uid): string
    {
        $flexForm = GeneralUtility::xml2array((string)$this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['tx_testdatahandler_coordinate_flex'], 'tt_content', ['uid' => $uid])
            ->fetchOne());
        return $flexForm['data']['sDEF']['lDEF']['location']['vDEF'];
    }

    private function createFlexFormValue(string $location): array
    {
        return ['data' => ['sDEF' => ['lDEF' => ['location' => ['vDEF' => $location]]]]];
    }

    private function processDatamap(int $uid, mixed $value, string $field = 'tx_testdatahandler_coordinate'): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tt_content' => [$uid => [$field => $value]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * The raw value is decoded, as some DBMS like MySQL normalize the whitespace of JSON columns
     */
    private function getStoredValue(int $uid): mixed
    {
        $rawValue = $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['tx_testdatahandler_coordinate'], 'tt_content', ['uid' => $uid])
            ->fetchOne();
        return $rawValue === null ? null : json_decode((string)$rawValue, true, 512, JSON_THROW_ON_ERROR);
    }

    private function getHistoryCount(int $uid): int
    {
        return $this->getConnectionPool()->getConnectionForTable('sys_history')
            ->count('*', 'sys_history', ['tablename' => 'tt_content', 'recuid' => $uid]);
    }
}
