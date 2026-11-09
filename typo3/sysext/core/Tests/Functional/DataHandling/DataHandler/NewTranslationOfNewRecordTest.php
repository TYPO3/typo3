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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\Tca\TcaPreparation;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NewTranslationOfNewRecordTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF8'],
        'CH' => ['id' => 2, 'title' => 'Schweizerdeutsch', 'locale' => 'de_CH.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $this->importCSVDataSet(__DIR__ . '/DataSet/NewTranslationOfNewRecord/Page.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
                $this->buildLanguageConfiguration('CH', '/ch/', ['DE']),
            ],
        );
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function translationsOfNewRecordsPointToTheirOwnParent(): void
    {
        $this->processNewRecordsWithTranslations();

        self::assertSame(
            [
                ['title' => 'Hotel A', 'parent' => '', 'source' => ''],
                ['title' => 'Hotel A DE', 'parent' => 'Hotel A', 'source' => 'Hotel A'],
                ['title' => 'Hotel B', 'parent' => '', 'source' => ''],
                ['title' => 'Hotel B DE', 'parent' => 'Hotel B', 'source' => 'Hotel B'],
            ],
            $this->getHotels()
        );
    }

    #[Test]
    public function translationsOfNewRecordsPointToTheirOwnParentWithPassthroughParentField(): void
    {
        $GLOBALS['TCA']['tx_testirreforeignfield_hotel']['columns']['l18n_parent'] = [
            'config' => ['type' => 'passthrough', 'default' => 0],
        ];
        $GLOBALS['TCA'] = new TcaPreparation()->prepare($GLOBALS['TCA']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $this->processNewRecordsWithTranslations();

        self::assertSame(
            [
                ['title' => 'Hotel A', 'parent' => '', 'source' => ''],
                ['title' => 'Hotel A DE', 'parent' => 'Hotel A', 'source' => 'Hotel A'],
                ['title' => 'Hotel B', 'parent' => '', 'source' => ''],
                ['title' => 'Hotel B DE', 'parent' => 'Hotel B', 'source' => 'Hotel B'],
            ],
            $this->getHotels()
        );
    }

    #[Test]
    public function translationOfNewTranslationPointsToItsOwnSource(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(
            [
                'tx_testirreforeignfield_hotel' => [
                    'NEW1' => ['pid' => 1, 'sys_language_uid' => 0, 'title' => 'Hotel A'],
                    'NEW2' => ['pid' => 1, 'sys_language_uid' => 1, 'title' => 'Hotel A DE', 'l18n_parent' => 'NEW1', 'l10n_source' => 'NEW1'],
                    'NEW3' => ['pid' => 1, 'sys_language_uid' => 2, 'title' => 'Hotel A CH', 'l18n_parent' => 'NEW1', 'l10n_source' => 'NEW2'],
                ],
            ],
            []
        );
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame(
            [
                ['title' => 'Hotel A', 'parent' => '', 'source' => ''],
                ['title' => 'Hotel A DE', 'parent' => 'Hotel A', 'source' => 'Hotel A'],
                ['title' => 'Hotel A CH', 'parent' => 'Hotel A', 'source' => 'Hotel A DE'],
            ],
            $this->getHotels()
        );
    }

    private function processNewRecordsWithTranslations(): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(
            [
                'tx_testirreforeignfield_hotel' => [
                    'NEW1' => ['pid' => 1, 'sys_language_uid' => 0, 'title' => 'Hotel A'],
                    'NEW2' => ['pid' => 1, 'sys_language_uid' => 1, 'title' => 'Hotel A DE', 'l18n_parent' => 'NEW1', 'l10n_source' => 'NEW1'],
                    'NEW3' => ['pid' => 1, 'sys_language_uid' => 0, 'title' => 'Hotel B'],
                    'NEW4' => ['pid' => 1, 'sys_language_uid' => 1, 'title' => 'Hotel B DE', 'l18n_parent' => 'NEW3', 'l10n_source' => 'NEW3'],
                ],
            ],
            []
        );
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @return list<array{title: string, parent: string, source: string}>
     */
    private function getHotels(): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_testirreforeignfield_hotel');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'title', 'l18n_parent', 'l10n_source')
            ->from('tx_testirreforeignfield_hotel')
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $titles = array_column($rows, 'title', 'uid');
        return array_map(
            static fn(array $row): array => [
                'title' => $row['title'],
                'parent' => (string)($titles[$row['l18n_parent']] ?? ''),
                'source' => (string)($titles[$row['l10n_source']] ?? ''),
            ],
            $rows
        );
    }
}
