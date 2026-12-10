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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\RecordFieldResolver;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional tests for columnsOverrides support in DataHandler.
 *
 * These tests verify that DataHandler respects type-specific TCA columnsOverrides
 * during copy, move, delete, and other operations.
 */
final class ColumnsOverridesTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DA' => ['id' => 1, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_admin.csv');
        $this->importCSVDataSet(__DIR__ . '/DataSet/ColumnsOverridesPages.csv');
        $this->writeSiteConfiguration(
            'test-site',
            $this->buildSiteConfiguration(1, 'https://test.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
            ],
        );
    }

    #[Test]
    public function copyRecordRespectsColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        // Set up TCA with type-specific columnsOverrides
        $GLOBALS['TCA']['tt_content']['types']['text']['columnsOverrides'] = [
            'bodytext' => [
                'config' => [
                    'min' => 10,
                ],
            ],
        ];
        $GLOBALS['TCA']['tt_content']['types']['textpic']['columnsOverrides'] = [
            'bodytext' => [
                'config' => [
                    'min' => 30,
                ],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        // Create record of type 'text'
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'text',
                    'header' => 'Test Content',
                    'bodytext' => "Line 1\nLine 2",
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();
        $sourceUid = $dataHandler->substNEWwithIDs['NEW1'];

        // Copy the record
        /** @var DataHandler $dataHandler */
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [
            'tt_content' => [
                $sourceUid => [
                    'copy' => [
                        'action' => 'paste',
                        'target' => 1,
                        'update' => [
                            'CType' => 'textpic',
                            'bodytext' => "Line 1\nLine 2\nLine 3",
                        ],
                    ],
                ],
            ],
        ], $backendUser);
        $dataHandler->process_cmdmap();

        $copiedUid = $dataHandler->copyMappingArray['tt_content'][$sourceUid] ?? null;

        $record1 = BackendUtility::getRecord('tt_content', $sourceUid);
        $copiedRecord = BackendUtility::getRecord('tt_content', $copiedUid);
        self::assertEquals("Line 1\nLine 2", $record1['bodytext'], 'Record 1 is added with correct input');
        self::assertEquals('textpic', $copiedRecord['CType'], 'Copied record has a different CType');
        self::assertEquals('', $copiedRecord['bodytext'], 'Copied record has no bodytext as there are not enough characters');
    }

    #[Test]
    public function fixUniqueInSiteRespectsColumnsOverridesForSlugFields(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        // Set up type-specific slug configuration via columnsOverrides
        // doktype 1 (standard page) uses author for slug generation
        $GLOBALS['TCA']['pages']['types']['1']['columnsOverrides'] = [
            'slug' => [
                'config' => [
                    'generatorOptions' => [
                        'fields' => ['author'],
                        'fieldSeparator' => '-',
                        'prefixParentPageSlug' => true,
                    ],
                    'eval' => 'uniqueInSite',
                ],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        // Create a page with author
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'pages' => [
                'NEW1' => [
                    'pid' => 1,
                    'doktype' => 1,
                    'title' => 'Page Title',
                    'author' => 'Benni',
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();

        $pageUid = $dataHandler->substNEWwithIDs['NEW1'];
        self::assertIsInt($pageUid);

        $pageRecord = BackendUtility::getRecord('pages', $pageUid);
        // The slug should have been processed considering the columnsOverrides
        self::assertEquals('/benni', $pageRecord['slug']);
    }

    #[Test]
    public function defaultValuesRespectColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        // Set up columnsOverrides with type-specific default
        $GLOBALS['TCA']['tt_content']['types']['textmedia']['columnsOverrides'] = [
            'header_layout' => [
                'config' => [
                    'default' => 5,
                ],
            ],
        ];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        // Create a textmedia content element
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'textmedia',
                    'header' => 'Test with columnsOverrides default',
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();

        $newUid = $dataHandler->substNEWwithIDs['NEW1'];
        $record = BackendUtility::getRecord('tt_content', $newUid);

        // The columnsOverrides default should have been applied
        self::assertEquals(5, $record['header_layout']);
    }

    #[Test]
    public function newFieldArrayAppliesColumnsOverridesDefaultOfPassthroughField(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        // subheader is part of the showitem of CType "text" via the headers palette
        $GLOBALS['TCA']['tt_content']['columns']['subheader']['config'] = ['type' => 'passthrough'];
        $GLOBALS['TCA']['tt_content']['types']['text']['columnsOverrides']['subheader']['config']['default'] = 'from columnsOverrides';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'text',
                    'header' => 'Test with passthrough default',
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();

        $record = BackendUtility::getRecord('tt_content', $dataHandler->substNEWwithIDs['NEW1']);

        self::assertSame('from columnsOverrides', $record['subheader']);
    }

    #[Test]
    public function localizePrefixesFieldsOutsideOfShowitem(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $GLOBALS['TCA']['tt_content']['types']['text']['showitem'] = 'CType, header, sys_language_uid, l18n_parent';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'text',
                    'header' => 'Header',
                    'bodytext' => 'Body',
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();
        $contentUid = (int)$dataHandler->substNEWwithIDs['NEW1'];

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['tt_content' => [$contentUid => ['localize' => 1]]], $backendUser);
        $dataHandler->process_cmdmap();

        self::assertSame([], $dataHandler->errorLog);
        $translation = BackendUtility::getRecord('tt_content', $dataHandler->copyMappingArray_merged['tt_content'][$contentUid]);
        self::assertSame('[Translate to Dansk:] Header', $translation['header']);
        self::assertSame('[Translate to Dansk:] Body', $translation['bodytext']);
    }

    #[Test]
    public function inlineLocalizeSynchronizeRespectsColumnsOverridesForeignMatchFields(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->importCSVDataSet(__DIR__ . '/DataSet/ColumnsOverridesInlineChildren.csv');

        $fieldConfig = &$GLOBALS['TCA']['tt_content']['columns']['tx_testirreforeignfield_hotels']['config'];
        $GLOBALS['TCA']['tt_content']['types']['text']['columnsOverrides']['tx_testirreforeignfield_hotels']['config']['foreign_match_fields'] = $fieldConfig['foreign_match_fields'];
        unset($fieldConfig['foreign_match_fields'], $fieldConfig);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [
            'tt_content' => [
                10 => [
                    'inlineLocalizeSynchronize' => [
                        'field' => 'tx_testirreforeignfield_hotels',
                        'language' => 1,
                        'action' => 'localize',
                    ],
                ],
            ],
        ], $backendUser);
        $dataHandler->process_cmdmap();

        self::assertSame([], $dataHandler->errorLog);
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_testirreforeignfield_hotel');
        $localizedHotelOrigins = $queryBuilder->select('l18n_parent')
            ->from('tx_testirreforeignfield_hotel')
            ->where($queryBuilder->expr()->eq('sys_language_uid', 1))
            ->executeQuery()
            ->fetchFirstColumn();
        self::assertSame([1], array_map(intval(...), $localizedHotelOrigins));
    }

    #[Test]
    public function undeleteRestoresInlineChildrenMatchedByColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->overrideForeignMatchFieldsOfHotels();
        [$contentUid, $hotelUid] = $this->createContentWithHotel($backendUser);

        $this->processCommandMap(['tt_content' => [$contentUid => ['delete' => 1]]], $backendUser);
        self::assertSame(1, (int)BackendUtility::getRecord('tx_testirreforeignfield_hotel', $hotelUid, 'deleted', '', false)['deleted']);

        $this->processCommandMap(['tt_content' => [$contentUid => ['undelete' => 1]]], $backendUser);
        self::assertSame(0, (int)BackendUtility::getRecord('tx_testirreforeignfield_hotel', $hotelUid, 'deleted', '', false)['deleted']);
    }

    #[Test]
    public function discardRemovesInlineChildrenMatchedByColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->overrideForeignMatchFieldsOfHotels();
        $backendUser->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        [$contentUid, $hotelUid] = $this->createContentWithHotel($backendUser);

        $this->processCommandMap(['tt_content' => [$contentUid => ['discard' => 1]]], $backendUser);

        self::assertNull(BackendUtility::getRecord('tt_content', $contentUid, 'uid', '', false));
        self::assertNull(BackendUtility::getRecord('tx_testirreforeignfield_hotel', $hotelUid, 'uid', '', false));
    }

    #[Test]
    public function languageOfInlineChildrenMatchedByColumnsOverridesFollowsParent(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->overrideForeignMatchFieldsOfHotels();
        [$contentUid, $hotelUid] = $this->createContentWithHotel($backendUser);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tt_content' => [$contentUid => ['sys_language_uid' => 1]]], [], $backendUser);
        $dataHandler->process_datamap();

        self::assertSame(1, (int)BackendUtility::getRecord('tt_content', $contentUid)['sys_language_uid']);
        self::assertSame(1, (int)BackendUtility::getRecord('tx_testirreforeignfield_hotel', $hotelUid)['sys_language_uid']);
    }

    #[Test]
    public function referenceIndexContainsInlineChildrenMatchedByColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->overrideForeignMatchFieldsOfHotels();
        [$contentUid, $hotelUid] = $this->createContentWithHotel($backendUser);

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_refindex');
        $referencedHotelUids = $queryBuilder->select('ref_uid')
            ->from('sys_refindex')
            ->where(
                $queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter('tt_content')),
                $queryBuilder->expr()->eq('recuid', $contentUid),
                $queryBuilder->expr()->eq('field', $queryBuilder->createNamedParameter('tx_testirreforeignfield_hotels')),
                $queryBuilder->expr()->eq('ref_table', $queryBuilder->createNamedParameter('tx_testirreforeignfield_hotel')),
            )
            ->executeQuery()
            ->fetchFirstColumn();
        self::assertSame([$hotelUid], array_map(intval(...), $referencedHotelUids));
    }

    #[Test]
    public function hasColumnsOverridesReportsTablesWithTypeSpecificFieldConfiguration(): void
    {
        $subject = $this->get(RecordFieldResolver::class);
        self::assertTrue($subject->hasColumnsOverrides('tt_content'));
        self::assertFalse($subject->hasColumnsOverrides('tx_testirreforeignfield_hotel'));
    }

    #[Test]
    public function removingInlineChildMatchedByColumnsOverridesRemovesItsSynchronizedTranslation(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $GLOBALS['TCA']['tt_content']['columns']['tx_testirreforeignfield_hotels']['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->overrideForeignMatchFieldsOfHotels();
        [$contentUid, $hotelUid] = $this->createContentWithHotel($backendUser);
        $this->processCommandMap(['tt_content' => [$contentUid => ['localize' => 1]]], $backendUser);
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_testirreforeignfield_hotel');
        $localizedHotelUid = (int)$queryBuilder->select('uid')
            ->from('tx_testirreforeignfield_hotel')
            ->where(
                $queryBuilder->expr()->eq('l18n_parent', $hotelUid),
                $queryBuilder->expr()->eq('sys_language_uid', 1),
            )
            ->executeQuery()
            ->fetchOne();
        self::assertGreaterThan(0, $localizedHotelUid);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tt_content' => [$contentUid => ['tx_testirreforeignfield_hotels' => '']]], [], $backendUser);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame(1, (int)BackendUtility::getRecord('tx_testirreforeignfield_hotel', $localizedHotelUid, 'deleted', '', false)['deleted']);
    }

    #[Test]
    public function publishAppliesSortingOfInlineChildrenMatchedByColumnsOverrides(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->overrideForeignMatchFieldsOfHotels();
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'text',
                    'header' => 'Content with hotels',
                    'tx_testirreforeignfield_hotels' => 'NEW2,NEW3',
                ],
            ],
            'tx_testirreforeignfield_hotel' => [
                'NEW2' => ['pid' => 1, 'title' => 'Hotel 1'],
                'NEW3' => ['pid' => 1, 'title' => 'Hotel 2'],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();
        $contentUid = (int)$dataHandler->substNEWwithIDs['NEW1'];
        $firstHotelUid = (int)$dataHandler->substNEWwithIDs['NEW2'];
        $secondHotelUid = (int)$dataHandler->substNEWwithIDs['NEW3'];

        $backendUser->workspace = 1;
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(1));
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tt_content' => [$contentUid => ['tx_testirreforeignfield_hotels' => $secondHotelUid . ',' . $firstHotelUid]]], [], $backendUser);
        $dataHandler->process_datamap();
        $versionUid = (int)BackendUtility::getWorkspaceVersionOfRecord(1, 'tt_content', $contentUid, 'uid')['uid'];

        $this->processCommandMap([
            'tt_content' => [
                $contentUid => ['version' => ['action' => 'publish', 'swapWith' => $versionUid]],
            ],
        ], $backendUser);

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_testirreforeignfield_hotel');
        $queryBuilder->getRestrictions()->removeAll();
        $liveHotelUids = $queryBuilder->select('uid')
            ->from('tx_testirreforeignfield_hotel')
            ->where(
                $queryBuilder->expr()->eq('parentid', $contentUid),
                $queryBuilder->expr()->eq('t3ver_wsid', 0),
                $queryBuilder->expr()->eq('deleted', 0),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();
        self::assertSame([$secondHotelUid, $firstHotelUid], array_map(intval(...), $liveHotelUids));
    }

    private function overrideForeignMatchFieldsOfHotels(): void
    {
        $GLOBALS['TCA']['tt_content']['types']['text']['columnsOverrides']['tx_testirreforeignfield_hotels']['config']['foreign_match_fields']['parentidentifier'] = 'text.hotels';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    /**
     * @return array{0: int, 1: int} uids of the content element of type "text" and its hotel
     */
    private function createContentWithHotel(BackendUserAuthentication $backendUser): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'tt_content' => [
                'NEW1' => [
                    'pid' => 1,
                    'CType' => 'text',
                    'header' => 'Content with hotel',
                    'tx_testirreforeignfield_hotels' => 'NEW2',
                ],
            ],
            'tx_testirreforeignfield_hotel' => [
                'NEW2' => [
                    'pid' => 1,
                    'title' => 'Hotel',
                ],
            ],
        ], [], $backendUser);
        $dataHandler->process_datamap();
        $contentUid = (int)$dataHandler->substNEWwithIDs['NEW1'];
        $hotelUid = (int)$dataHandler->substNEWwithIDs['NEW2'];
        self::assertSame('text.hotels', BackendUtility::getRecord('tx_testirreforeignfield_hotel', $hotelUid, 'parentidentifier', '', false)['parentidentifier']);
        return [$contentUid, $hotelUid];
    }

    private function processCommandMap(array $commandMap, BackendUserAuthentication $backendUser): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commandMap, $backendUser);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }
}
