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
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class CopyPageRecordAccessTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DA' => ['id' => 1, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/Import.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
            ],
        );
    }

    public static function modifiableTablesDataProvider(): array
    {
        return [
            'child tables before parent table' => [
                'pages,sys_file_reference,tx_testirreforeignfield_hotel,tx_testirreforeignfield_offer,tt_content',
                'ChildTablesFirst',
            ],
            'parent table before child tables' => [
                'pages,tt_content,sys_file_reference,tx_testirreforeignfield_hotel,tx_testirreforeignfield_offer',
                'ParentTableFirst',
            ],
        ];
    }

    #[Test]
    #[DataProvider('modifiableTablesDataProvider')]
    public function recordWithDeniedRecordTypeIsNotCopiedAndLeavesNoChildRecordsBehind(string $tablesModify, string $tableOrder): void
    {
        $this->setUpEditor($tablesModify);

        $dataHandler = $this->copyPage();

        self::assertStringContainsString('authMode', implode(LF, $dataHandler->errorLog));
        $this->assertCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/DeniedRecordTypeIsNotCopied' . $tableOrder . '.csv');
    }

    #[Test]
    #[DataProvider('modifiableTablesDataProvider')]
    public function localizedChildRecordsOfAllowedRecordAreCopiedByEditor(string $tablesModify, string $tableOrder): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/ImportLocalization.csv');
        $this->setUpEditor($tablesModify);

        $dataHandler = $this->copyPage();

        self::assertStringContainsString('authMode', implode(LF, $dataHandler->errorLog));
        $this->assertCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/LocalizedChildRecordsAreCopied' . $tableOrder . '.csv');
    }

    #[Test]
    public function allRecordsAreCopiedWithChildRecordsByAdmin(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = $this->copyPage();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/AllRecordsAreCopied.csv');
    }

    #[Test]
    public function localizedRecordsAreCopiedWithLocalizedChildRecordsByAdmin(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/ImportLocalization.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = $this->copyPage();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/LocalizedRecordsAreCopied.csv');
    }

    #[Test]
    public function childRecordOfParentOnOtherPageIsNotCopied(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/ImportParentOnOtherPage.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = $this->copyPage();

        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/CopyPageRecordAccess/ChildRecordOfParentOnOtherPageIsNotCopied.csv');
    }

    private function setUpEditor(string $tablesModify): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')
            ->update('be_groups', ['tables_modify' => $tablesModify], ['uid' => 9]);
        $backendUser = $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function copyPage(): DataHandler
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], ['pages' => [2 => ['copy' => 1]]]);
        $dataHandler->process_cmdmap();
        return $dataHandler;
    }
}
