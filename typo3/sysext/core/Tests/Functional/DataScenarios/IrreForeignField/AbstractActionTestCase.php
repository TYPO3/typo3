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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\IrreForeignField;

use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\DataScenarios\AbstractDataHandlerActionTestCase;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

abstract class AbstractActionTestCase extends AbstractDataHandlerActionTestCase
{
    use SiteBasedTestTrait;

    protected const VALUE_PageId = 89;
    protected const VALUE_PageIdTarget = 90;
    protected const VALUE_PageIdWebsite = 1;
    protected const VALUE_ContentIdFirst = 297;
    protected const VALUE_ContentIdLast = 298;
    protected const VALUE_HotelIdFirst = 3;
    protected const VALUE_HotelIdSecond = 4;
    protected const VALUE_HotelIdThird = 5;
    protected const VALUE_OfferIdLast = 8;
    protected const VALUE_LanguageId = 1;
    protected const VALUE_LanguageIdSecond = 2;

    protected const TABLE_Page = 'pages';
    protected const TABLE_Content = 'tt_content';
    protected const TABLE_Hotel = 'tx_testirreforeignfield_hotel';
    protected const TABLE_Offer = 'tx_testirreforeignfield_offer';
    protected const TABLE_Price = 'tx_testirreforeignfield_price';

    protected const FIELD_PageHotel = 'tx_testirreforeignfield_hotels';
    protected const FIELD_ContentHotel = 'tx_testirreforeignfield_hotels';
    protected const FIELD_HotelOffer = 'offers';
    protected const FIELD_OfferPrice = 'prices';

    protected const SCENARIO_DataSet = __DIR__ . '/DataSet/ImportDefault.csv';

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(static::SCENARIO_DataSet);
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DA', '/da/', ['EN']),
                $this->buildLanguageConfiguration('DE', '/de/', ['DA', 'EN']),
            ]
        );
        $this->setUpFrontendRootPage(
            1,
            [
                'EXT:core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield/Configuration/TypoScript/JsonRenderer.typoscript',
                'EXT:core/Tests/Functional/Fixtures/Extensions/test_irre_foreignfield/Configuration/TypoScript/ExtbaseJsonRenderer.typoscript',
            ]
        );
    }

    public function createParentContent(): void
    {
        $newTableIds = $this->actionService->createNewRecord(self::TABLE_Content, self::VALUE_PageId, ['header' => 'Testing #1']);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
    }

    public function modifyParentContent(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Content, self::VALUE_ContentIdLast, ['header' => 'Testing #1']);
    }

    public function deleteParentContent(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdLast);
    }

    public function deleteParentContentWithoutSoftDelete(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Content]['ctrl']['delete']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdLast);
        // Usually this is the record ID itself, but when in a workspace, the ID is the one from the versioned record
        $this->recordIds['deletedRecordId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast] ?? self::VALUE_ContentIdLast;
    }

    public function deleteParentContentWithoutCascadingDelete(): void
    {
        $GLOBALS['TCA']['tx_testirreforeignfield_hotel']['columns']['offers']['config']['behaviour']['enableCascadingDelete'] = false;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdLast);
    }

    public function deleteParentContentThenHardDeleteParentContent(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdLast);
        // Now hard delete that default language record. Recycler can trigger this.
        /** @var DataHandler $dataHandler */
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], []);
        $dataHandler->deleteAction(self::TABLE_Content, self::VALUE_ContentIdLast, true, true);
    }

    public function deleteParentContentThenUndeleteParentContent(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdLast);
        /** @var DataHandler $dataHandler */
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [],
            [self::TABLE_Content => [self::VALUE_ContentIdLast => ['undelete' => 1]]]
        );
        $dataHandler->process_cmdmap();
    }

    public function deleteChildrenThenDeleteParentContentThenUndeleteParentContent(): void
    {
        $GLOBALS['EXEC_TIME'] = 1700000000;
        $this->actionService->deleteRecord(self::TABLE_Hotel, self::VALUE_HotelIdSecond);
        $this->actionService->deleteRecord(self::TABLE_Offer, 6);
        $GLOBALS['EXEC_TIME'] = 1700000100;
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdFirst);
        $GLOBALS['EXEC_TIME'] = 1700000200;
        /** @var DataHandler $dataHandler */
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [],
            [self::TABLE_Content => [self::VALUE_ContentIdFirst => ['undelete' => 1]]]
        );
        $dataHandler->process_cmdmap();
    }

    public function deleteParentContentWithMultipleChildrenThenHardDeleteParentContent(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Content, self::VALUE_ContentIdFirst);
        // Now hard delete that default language record. Recycler can trigger this.
        /** @var DataHandler $dataHandler */
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], []);
        $dataHandler->deleteAction(self::TABLE_Content, self::VALUE_ContentIdFirst, true, true);
    }

    public function deletePageWithDirectHotelChild(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Page, self::VALUE_PageId);
    }

    public function deletePageWithDirectHotelChildThenHardDelete(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Page, self::VALUE_PageId);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], []);
        $dataHandler->deleteAction(self::TABLE_Page, self::VALUE_PageId, true, true);
    }

    public function deleteHotelWithMultipleOffers(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Hotel, self::VALUE_HotelIdFirst);
    }

    public function deleteHotelWithMultipleOffersThenHardDelete(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Hotel, self::VALUE_HotelIdFirst);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], []);
        $dataHandler->deleteAction(self::TABLE_Hotel, self::VALUE_HotelIdFirst, true, true);
    }

    public function copyParentContent(): void
    {
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageId);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    public function copyParentContentToDifferentPage(): void
    {
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdTarget);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    public function copyParentContentToDifferentLanguageWAllChildren(): void
    {
        $newTableIds = $this->actionService->copyRecord(
            self::TABLE_Content,
            self::VALUE_ContentIdLast,
            self::VALUE_PageId,
            [
                'sys_language_uid' => self::VALUE_LanguageId,
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * Translates content element 297 with its hotels in live and copies it, which copies
     * the translation along. In workspace tests the copy is made in the workspace.
     *
     * See DataSet/copyLocalizedParentContent.csv
     */
    public function copyLocalizedParentContent(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_PageId);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
        $this->recordIds['newHotelId'] = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdFirst];
    }

    /**
     * Translates content element 297 into language 1 and translates that translation into
     * language 2, so the hotels of language 2 have the hotels of language 1 as translation
     * source. Then copies the content element with both translations.
     *
     * See DataSet/copyParentContentLocalizedFromTranslation.csv
     */
    public function copyParentContentLocalizedFromTranslation(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageIdSecond);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->actionService->localizeRecord(self::TABLE_Content, $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst], self::VALUE_LanguageIdSecond);
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_PageId);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
    }

    /**
     * Translates content element 297 with its hotels in live and copies the page, which copies
     * the translation along. In workspace tests the copy is made in the workspace.
     *
     * See DataSet/copyPageWithLocalizedParentContent.csv
     */
    public function copyPageWithLocalizedParentContent(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_PageIdTarget);
        $this->recordIds['newPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    /**
     * Content element 298 is translated in live. One command map then localizes content element
     * 297 and copies content element 298 with its translation, so the copy mapping array is
     * filled with localized and with copied records.
     *
     * See DataSet/localizeParentContentNCopyLocalizedParentContent.csv
     */
    public function localizeParentContentAndCopyLocalizedParentContentInOneCommandMap(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $this->actionService->invoke(
            [],
            [
                self::TABLE_Content => [
                    self::VALUE_ContentIdFirst => ['localize' => self::VALUE_LanguageId],
                    self::VALUE_ContentIdLast => ['copy' => self::VALUE_PageId],
                ],
            ]
        );
    }

    /**
     * See DataSet/localizeParentContentSynchronization.csv
     */
    public function localizeParentContentWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Offer]['columns'][self::FIELD_OfferPrice]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * Localize content with a monoglot (non-language-aware) hotel child table.
     * The monoglot table record is not copied nor localized.
     *
     * @todo: Discussion of localizeParentContentWithMonoglotHotelChild(), localizeParentContentWithMonoglotHotelChildWithLanguageSynchronization()
     *        and localizeParentContentWithMonoglotHotelChildWithLocalizationExclude(): There are scenarios we can't discuss away where an inline
     *        parent *is* localizable and a child *is not*. DB-wise, it would be good to actually always copy those records since it allows easier
     *        querying, and it would allow for localizable->not-localizable->localizable inline children chains. This strategy requires a good
     *        synchronization strategy within DataHandler, though. So for now, we'll *not* copy "monoglot" children, but should eventually change
     *        that at some point. Also, setting l10n_mode=exclude and allowLanguageSynchronization=true (the other two tests below) don't really
     *        make much sense. Thoughts on that should be finalized when these two TCA toggles receive some general love, we might end up unsetting
     *        them for the monoglot scenario in TcaPreparation. Codewise, DataMapProcessor triggers magic for them currently. UI-wise, we should
     *        probably take care monoglot children can always *only* be edited from within the default language record?! We could sort out details
     *        here when similar thoughts on sys_language_uid=-1 have been answered and solved.
     */
    public function localizeParentContentWithMonoglotHotelChild(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * Localize content with a monoglot (non-language-aware) hotel child table
     * using allowLanguageSynchronization. The monoglot child table is kept as is
     * and not localized, but copied to the localized parent record.
     */
    public function localizeParentContentWithMonoglotHotelChildWithLanguageSynchronization(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * Restores the relations of a translation and of its child in one data-map,
     * the way an import does: both records exist already, but neither points to
     * its language parent yet, and the values use the "<table>_<uid>" form.
     */
    public function restoreTranslationAndChildPointersWithLocalizationExclude(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/ImportTranslationWithoutPointers.csv');
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [
                self::TABLE_Content => [
                    self::VALUE_ContentIdLast => [
                        self::FIELD_ContentHotel => self::TABLE_Hotel . '_' . self::VALUE_HotelIdThird,
                    ],
                    299 => [
                        'l18n_parent' => self::TABLE_Content . '_' . self::VALUE_ContentIdLast,
                        self::FIELD_ContentHotel => self::TABLE_Hotel . '_6',
                    ],
                ],
                self::TABLE_Hotel => [
                    6 => ['l18n_parent' => self::TABLE_Hotel . '_' . self::VALUE_HotelIdThird],
                ],
            ],
            []
        );
        $dataHandler->process_datamap();
    }

    /**
     * Localize content with a monoglot (non-language-aware) hotel child table
     * using l10n_mode=exclude. The monoglot child table is kept as is
     * and not localized, but copied to the localized parent record.
     */
    public function localizeParentContentWithMonoglotHotelChildWithLocalizationExclude(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * See DataSet/localizeParentContentWAllChildrenSelect.csv
     */
    public function localizeParentContentChainLanguageSynchronizationSource(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentIdFirst'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, $this->recordIds['localizedContentIdFirst'], self::VALUE_LanguageIdSecond);
        $this->recordIds['localizedContentIdSecond'] = $newTableIds[self::TABLE_Content][$this->recordIds['localizedContentIdFirst']];
        $this->actionService->modifyRecord(
            self::TABLE_Content,
            $this->recordIds['localizedContentIdSecond'],
            ['l10n_state' => [self::FIELD_ContentHotel => 'source']]
        );
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdLast, self::FIELD_ContentHotel => '5,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #2'],
            ]
        );
    }

    /**
     * See DataSet/copyParentContentToLanguageWAllChildren.csv
     */
    public function copyParentContentToLanguageWithAllChildren(): void
    {
        $newTableIds = $this->actionService->copyRecordToLanguage(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    public function localizeParentContentWithAllChildren(): void
    {
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * See DataSet/Modify/localizeParentContentNCreateNestedChildrenWLanguageSynchronization.csv
     */
    public function localizeParentContentAndCreateNestedChildrenWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Offer]['columns'][self::FIELD_OfferPrice]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentIdFirst'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];

        $newHotelId = StringUtility::getUniqueId('NEW');
        $newOfferId = StringUtility::getUniqueId('NEW');
        $newPriceId = StringUtility::getUniqueId('NEW');
        $dataMap = [
            self::TABLE_Content => [
                self::VALUE_ContentIdLast => [self::FIELD_ContentHotel => '5,' . $newHotelId],
            ],
            self::TABLE_Hotel => [
                $newHotelId => ['pid' => self::VALUE_PageId, 'title' => 'New Hotel #1', 'offers' => $newOfferId],
            ],
            self::TABLE_Offer => [
                $newOfferId => ['pid' => self::VALUE_PageId, 'title' => 'New Offer #1.1', 'prices' => $newPriceId],
            ],
            self::TABLE_Price => [
                $newPriceId => ['pid' => self::VALUE_PageId, 'title' => 'New Price #1.1.1'],
            ],
        ];
        $this->actionService->invoke($dataMap, []);
        $this->recordIds['newHoteId'] = $this->actionService->getDataHandler()->substNEWwithIDs[$newHotelId];
        $this->recordIds['newOfferId'] = $this->actionService->getDataHandler()->substNEWwithIDs[$newOfferId];
        $this->recordIds['newPriceId'] = $this->actionService->getDataHandler()->substNEWwithIDs[$newPriceId];
    }

    /**
     * See DataSet/localizeParentContentSynchronization.csv
     */
    public function localizeParentContentAndSetInvalidChildReferenceWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Offer]['columns'][self::FIELD_OfferPrice]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        // modify IRRE relation value of localized record (which should be sanitized and filtered)
        $this->actionService->modifyRecord(self::TABLE_Content, $this->recordIds['localizedContentId'], [self::FIELD_ContentHotel => '0']);
    }

    /**
     * See DataSet/localizeParentContentSynchronization.csv
     */
    public function localizeParentContentAndSetInvalidChildReferenceWithLateLanguageSynchronization(): void
    {
        // disable language synchronization
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = false;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = false;
        $GLOBALS['TCA'][self::TABLE_Offer]['columns'][self::FIELD_OfferPrice]['config']['behaviour']['allowLanguageSynchronization'] = false;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        $this->recordIds['localizedHotelId'] = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdThird];
        $this->recordIds['localizedOfferId'] = $newTableIds[self::TABLE_Offer][self::VALUE_OfferIdLast];
        // now enable language synchronization
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Offer]['columns'][self::FIELD_OfferPrice]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        // modify IRRE relation values of localized records (which should be sanitized and filtered)
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => $this->recordIds['localizedContentId'], self::FIELD_ContentHotel => '0'],
                self::TABLE_Hotel => ['uid' => $this->recordIds['localizedHotelId'], self::FIELD_ContentHotel => '0'],
                self::TABLE_Offer => ['uid' => $this->recordIds['localizedOfferId'], self::FIELD_ContentHotel => '0'],
            ]
        );
    }

    public function changeParentContentSorting(): void
    {
        $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, -self::VALUE_ContentIdLast);
    }

    public function moveParentContentToDifferentPage(): void
    {
        $newRecordIds = $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdTarget);
        // In workspaces new records are created and discard drops this one again, live creates no new record
        if (isset($newRecordIds[self::TABLE_Content][self::VALUE_ContentIdLast])) {
            $this->recordIds['newContentId'] = $newRecordIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        }
    }

    public function localizeParentContentAndMoveToDifferentPage(): void
    {
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdTarget);
    }

    public function moveParentContentToDifferentPageTwice(): void
    {
        $newRecordIds = $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdTarget);
        $this->recordIds['newContentId'] = $newRecordIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdWebsite);
    }

    public function moveParentContentToDifferentPageAndChangeSorting(): void
    {
        $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_PageIdTarget);
        $this->actionService->moveRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, -self::VALUE_ContentIdLast);
    }

    /**
     * Page records
     */

    /**
     * Modify a page record
     */
    public function modifyPage(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Page, self::VALUE_PageId, ['title' => 'Testing #1']);
    }

    public function deletePage(): void
    {
        $this->actionService->deleteRecord(self::TABLE_Page, self::VALUE_PageId);
    }

    public function copyPage(): void
    {
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_PageIdTarget);
        $this->recordIds['newPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->recordIds['newContentIdFirst'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
        $this->recordIds['newContentIdLast'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    public function copyPageWithHotelBeforeParentContent(): void
    {
        // Ensure hotels get processed first
        $GLOBALS['TCA'] = array_merge(
            [self::TABLE_Hotel => $GLOBALS['TCA'][self::TABLE_Hotel]],
            $GLOBALS['TCA']
        );
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $newTableIds = $this->actionService->copyRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_PageIdTarget);
        $this->recordIds['newPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->recordIds['newContentIdFirst'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
        $this->recordIds['newContentIdLast'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
    }

    /**
     * IRRE Child Records
     */

    /**
     * Create a parent content and add a hotel and offer
     */
    public function createParentContentWithHotelAndOfferChildren(): void
    {
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid'],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid'],
                self::TABLE_Offer => ['title' => 'Offer #1'],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
    }

    /**
     * New nested children in default language are created along with their new parent in "all languages".
     */
    public function createParentContentInAllLanguagesWithHotelAndOfferChildren(): void
    {
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid', 'sys_language_uid' => -1],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid', 'sys_language_uid' => 0],
                self::TABLE_Offer => ['title' => 'Offer #1', 'sys_language_uid' => 0],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
    }

    /**
     * Parent content with nested children in "all languages" is changed to default
     * language and localized afterward using language synchronization.
     */
    public function changeLanguageOfParentContentAndLocalizeWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['columns'][self::FIELD_ContentHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $GLOBALS['TCA'][self::TABLE_Hotel]['columns'][self::FIELD_HotelOffer]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid', 'sys_language_uid' => -1],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid', 'sys_language_uid' => -1],
                self::TABLE_Offer => ['title' => 'Offer #1', 'sys_language_uid' => -1],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
        $this->actionService->modifyRecord(self::TABLE_Content, $this->recordIds['newContentId'], ['sys_language_uid' => 0]);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
    }

    /**
     * New nested children are submitted before their new parent in "all languages",
     * the hotel in default language and the offer in "all languages".
     */
    public function createParentContentInAllLanguagesWithChildrenSubmittedFirst(): void
    {
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Offer => ['title' => 'Offer #1', 'sys_language_uid' => -1],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__previousUid', 'sys_language_uid' => 0],
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__previousUid', 'sys_language_uid' => -1],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
    }

    public function createAndCopyParentContentWithHotelAndOfferChildren(): void
    {
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid'],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid'],
                self::TABLE_Offer => ['title' => 'Offer #1'],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
        $this->recordIds['newHotelId'] = $newTableIds[self::TABLE_Hotel][0];
        $copiedTableIds = $this->actionService->copyRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_PageId);
        $this->recordIds['copiedContentId'] = $copiedTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
        $this->recordIds['copiedHotelId'] = $copiedTableIds[self::TABLE_Hotel][$this->recordIds['newHotelId']];
    }

    public function createAndCopyParentContentWithTypeSpecificForeignMatchFields(): void
    {
        $GLOBALS['TCA'][self::TABLE_Content]['types']['textpic']['columnsOverrides'][self::FIELD_ContentHotel]['config']['foreign_match_fields']['parentidentifier'] = '1nff.textpic.hotels';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', 'CType' => 'textpic', self::FIELD_ContentHotel => '__nextUid'],
                self::TABLE_Hotel => ['title' => 'Hotel #1'],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
        $this->recordIds['newHotelId'] = $newTableIds[self::TABLE_Hotel][0];
        $copiedTableIds = $this->actionService->copyRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_PageId);
        $this->recordIds['copiedContentId'] = $copiedTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
        $this->recordIds['copiedHotelId'] = $copiedTableIds[self::TABLE_Hotel][$this->recordIds['newHotelId']];
    }

    public function createAndLocalizeParentContentWithHotelAndOfferChildren(): void
    {
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid'],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid'],
                self::TABLE_Offer => ['title' => 'Offer #1'],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
        $this->recordIds['newHotelId'] = $newTableIds[self::TABLE_Hotel][0];
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $localizedTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
    }

    public function createAndLocalizeParentContentWithHotelAndOfferChildrenWithoutSortByConfiguration(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['sortby']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $newTableIds = $this->actionService->createNewRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['header' => 'Testing #1', self::FIELD_ContentHotel => '__nextUid'],
                self::TABLE_Hotel => ['title' => 'Hotel #1', self::FIELD_HotelOffer => '__nextUid'],
                self::TABLE_Offer => ['title' => 'Offer #1'],
            ]
        );
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][0];
        $this->recordIds['newHotelId'] = $newTableIds[self::TABLE_Hotel][0];
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $localizedTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
    }

    public function modifyOnlyHotelChild(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Hotel, 4, ['title' => 'Testing #1']);
    }

    public function modifyParentWithUnchangedChildren(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, [self::FIELD_ContentHotel => '3,4']);
    }

    public function modifyParentAndChangeHotelChildrenSorting(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, [self::FIELD_ContentHotel => '4,3']);
    }

    public function modifyParentWithHotelChild(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdFirst, self::FIELD_ContentHotel => '3,4'],
                self::TABLE_Hotel => ['uid' => 4, 'title' => 'Testing #1'],
            ]
        );
    }

    public function modifyParentAndAddHotelChild(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdLast, self::FIELD_ContentHotel => '5,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #2'],
            ]
        );
    }

    public function modifyParentAndAddHotelChildAtTop(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdLast, self::FIELD_ContentHotel => '__nextUid,5'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #2'],
            ]
        );
    }

    public function modifyParentAndDeleteHotelChild(): void
    {
        $this->actionService->modifyRecord(
            self::TABLE_Content,
            self::VALUE_ContentIdFirst,
            [self::FIELD_ContentHotel => '3'],
            [self::TABLE_Hotel => [4]]
        );
    }

    public function localizePageWithLocalizationExclude(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    public function localizePageAndModifyMonoglotHotelChildWithLocalizationExclude(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2'],
                self::TABLE_Hotel => ['uid' => 2, 'title' => 'Hotel #0 modified'],
            ]
        );
    }

    public function localizePageTwiceWithLocalizationExclude(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageIdFirst'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageIdSecond);
        $this->recordIds['localizedPageIdSecond'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    public function localizePageAndAddHotelChildWithLocalizationExclude(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #007'],
            ]
        );
    }

    public function localizePageWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    public function localizePageAndAddHotelChildWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #007'],
            ]
        );
    }

    public function localizePageAndAddMonoglotHotelChildWithLanguageSynchronization(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #007'],
            ]
        );
    }

    public function localizePageAndModifyMonoglotHotelChildWithLanguageSynchronization(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2'],
                self::TABLE_Hotel => ['uid' => 2, 'title' => 'Hotel #0 modified'],
            ]
        );
    }

    public function localizeAndCopyPageWithLanguageSynchronization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_PageIdTarget);
        $this->recordIds['newPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    public function localizePageWithSynchronizationAndCustomLocalizedHotel(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        // Using "localized page ID" on purpose because BE editing uses a "page" record and data handler
        $this->actionService->modifyRecords(
            $this->recordIds['localizedPageId'],
            [
                self::TABLE_Page => ['uid' => $this->recordIds['localizedPageId'], self::FIELD_PageHotel => '6,__nextUid', 'l10n_state' => [self::FIELD_PageHotel => 'custom']],
                self::TABLE_Hotel => ['uid' => '__NEW', 'sys_language_uid' => self::VALUE_LanguageId, 'title' => 'Hotel in dansk page only'],
            ]
        );
    }

    /**
     * Page 89 is localized into two languages and its hotel is localized into both
     * translations, then a hotel is added to the default language page. The
     * translations do not synchronize the relation and do not receive it.
     */
    public function localizePageTwiceAndAddHotelChild(): void
    {
        $this->localizePageTwice();
        $this->localizePageHotelsInTranslations();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages and its hotel is localized into both
     * translations, then the hotel of the default language page is renamed and
     * hidden. The localized hotels are independent and keep their values.
     */
    public function localizePageTwiceAndModifyHotelChild(): void
    {
        $this->localizePageTwice();
        $this->localizePageHotelsInTranslations();
        $this->modifyHotelChildOfPage();
    }

    /**
     * The hotel table uses hideAtCopy. Page 89 is localized into two languages and
     * its hotel is localized into both translations, which hides the localized
     * hotels. Then a hotel is added to the default language page, which the
     * translations do not receive.
     */
    public function localizePageTwiceAndAddHotelChildWithHideAtCopy(): void
    {
        $this->hideHotelsAtCopy();
        $this->localizePageTwice();
        $this->localizePageHotelsInTranslations();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, then a hotel is added to the
     * default language page. Without synchronization, the translations own no
     * hotels and do not receive it.
     */
    public function localizePageTwiceAndAddMonoglotHotelChild(): void
    {
        $this->makeHotelTableMonoglot();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, then the hotel of the default
     * language page is renamed and hidden. Without synchronization, the
     * translations own no hotels.
     */
    public function localizePageTwiceAndModifyMonoglotHotelChild(): void
    {
        $this->makeHotelTableMonoglot();
        $this->localizePageTwice();
        $this->modifyHotelChildOfPage();
    }

    /**
     * Page 89 is localized into two languages, which localizes its hotel, then a
     * hotel is added to the default language page. Each translation receives one
     * localization of it.
     */
    public function localizePageTwiceAndAddHotelChildWithLanguageSynchronization(): void
    {
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which localizes its hotel, then the
     * hotel of the default language page is renamed and hidden. The localized
     * hotels keep their own title.
     *
     * @todo The localized hotels keep their visibility as well, it should be taken
     * from the default language hotel.
     */
    public function localizePageTwiceAndModifyHotelChildWithLanguageSynchronization(): void
    {
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->modifyHotelChildOfPage();
    }

    /**
     * The hotel table uses hideAtCopy. Page 89 is localized into two languages,
     * which localizes its hotel, then a hotel is added to the default language
     * page. The localizations of the added hotel are visible like the default
     * language hotel.
     *
     * @todo The hotels localized together with the page are hidden by hideAtCopy,
     * their visibility should be taken from the default language hotel.
     */
    public function localizePageTwiceAndAddHotelChildWithLanguageSynchronizationAndHideAtCopy(): void
    {
        $this->synchronizePageHotels();
        $this->hideHotelsAtCopy();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then a
     * hotel is added to the default language page. Each translation receives one
     * copy of it.
     */
    public function localizePageTwiceAndAddMonoglotHotelChildWithLanguageSynchronization(): void
    {
        $this->makeHotelTableMonoglot();
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then the
     * hotel of the default language page is renamed and hidden. The copies in both
     * translations take over the title and the visibility.
     */
    public function localizePageTwiceAndModifyMonoglotHotelChildWithLanguageSynchronization(): void
    {
        $this->makeHotelTableMonoglot();
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->modifyHotelChildOfPage();
    }

    /**
     * The hotel table uses hideAtCopy. Page 89 is localized into two languages,
     * which copies its hotel, then a hotel is added to the default language page.
     * The copies of the added hotel are visible like the default language hotel.
     *
     * @todo The hotels copied together with the page are hidden by hideAtCopy,
     * their visibility should be taken from the default language hotel.
     */
    public function localizePageTwiceAndAddMonoglotHotelChildWithLanguageSynchronizationAndHideAtCopy(): void
    {
        $this->makeHotelTableMonoglot();
        $this->synchronizePageHotels();
        $this->hideHotelsAtCopy();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then a
     * hotel is added to the default language page. Each translation receives one
     * copy of it.
     */
    public function localizePageTwiceAndAddHotelChildWithLocalizationExclude(): void
    {
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then the
     * hotel of the default language page is renamed and hidden. The copies in both
     * translations take over the title and the visibility.
     */
    public function localizePageTwiceAndModifyHotelChildWithLocalizationExclude(): void
    {
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->modifyHotelChildOfPage();
    }

    /**
     * The hotel table uses hideAtCopy. Page 89 is localized into two languages,
     * which copies its hotel, then a hotel is added to the default language page.
     * The copies of the added hotel are visible like the default language hotel.
     *
     * @todo The hotels copied together with the page are hidden by hideAtCopy,
     * their visibility should be taken from the default language hotel.
     */
    public function localizePageTwiceAndAddHotelChildWithLocalizationExcludeAndHideAtCopy(): void
    {
        $this->excludePageHotelsFromLocalization();
        $this->hideHotelsAtCopy();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then a
     * hotel is added to the default language page. Each translation receives one
     * copy of it.
     */
    public function localizePageTwiceAndAddMonoglotHotelChildWithLocalizationExclude(): void
    {
        $this->makeHotelTableMonoglot();
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, which copies its hotel, then the
     * hotel of the default language page is renamed and hidden. The copies in both
     * translations take over the title and the visibility.
     */
    public function localizePageTwiceAndModifyMonoglotHotelChildWithLocalizationExclude(): void
    {
        $this->makeHotelTableMonoglot();
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->modifyHotelChildOfPage();
    }

    /**
     * The hotel table uses hideAtCopy. Page 89 is localized into two languages,
     * which copies its hotel, then a hotel is added to the default language page.
     * The copies of the added hotel are visible like the default language hotel.
     *
     * @todo The hotels copied together with the page are hidden by hideAtCopy,
     * their visibility should be taken from the default language hotel.
     */
    public function localizePageTwiceAndAddMonoglotHotelChildWithLocalizationExcludeAndHideAtCopy(): void
    {
        $this->makeHotelTableMonoglot();
        $this->excludePageHotelsFromLocalization();
        $this->hideHotelsAtCopy();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
    }

    /**
     * Page 89 is localized into two languages, then a hotel is added to the
     * default language page and removed again. The localization of it is removed from
     * both translations.
     */
    public function localizePageTwiceAndRemoveHotelChildWithLanguageSynchronization(): void
    {
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
        $this->removeAddedHotelChildFromPage();
    }

    /**
     * Page 89 is localized into two languages, then a hotel is added to the
     * default language page and removed again. The copy of it is removed from
     * both translations.
     */
    public function localizePageTwiceAndRemoveMonoglotHotelChildWithLanguageSynchronization(): void
    {
        $this->makeHotelTableMonoglot();
        $this->synchronizePageHotels();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
        $this->removeAddedHotelChildFromPage();
    }

    /**
     * Page 89 is localized into two languages, then a hotel is added to the
     * default language page and removed again. The copy of it is removed from
     * both translations.
     */
    public function localizePageTwiceAndRemoveHotelChildWithLocalizationExclude(): void
    {
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
        $this->removeAddedHotelChildFromPage();
    }

    /**
     * Page 89 is localized into two languages, then a hotel is added to the
     * default language page and removed again. The copy of it is removed from
     * both translations.
     */
    public function localizePageTwiceAndRemoveMonoglotHotelChildWithLocalizationExclude(): void
    {
        $this->makeHotelTableMonoglot();
        $this->excludePageHotelsFromLocalization();
        $this->localizePageTwice();
        $this->addHotelChildToPage();
        $this->removeAddedHotelChildFromPage();
    }

    private function hideHotelsAtCopy(): void
    {
        $GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['hideAtCopy'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    private function makeHotelTableMonoglot(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    private function synchronizePageHotels(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['config']['behaviour']['allowLanguageSynchronization'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    private function excludePageHotelsFromLocalization(): void
    {
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
    }

    private function localizePageTwice(): void
    {
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageIdFirst'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageIdSecond);
        $this->recordIds['localizedPageIdSecond'] = $localizedTableIds[self::TABLE_Page][self::VALUE_PageId];
    }

    /**
     * Localizes the hotels of both page translations, like the "Localize all
     * records" button of the inline field does.
     */
    private function localizePageHotelsInTranslations(): void
    {
        foreach ([$this->recordIds['localizedPageIdFirst'] => self::VALUE_LanguageId, $this->recordIds['localizedPageIdSecond'] => self::VALUE_LanguageIdSecond] as $localizedPageId => $languageId) {
            $this->actionService->invoke(
                [],
                [
                    self::TABLE_Page => [
                        $localizedPageId => [
                            'inlineLocalizeSynchronize' => [
                                'field' => self::FIELD_PageHotel,
                                'language' => $languageId,
                                'action' => 'localize',
                            ],
                        ],
                    ],
                ]
            );
        }
    }

    private function addHotelChildToPage(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #007'],
            ]
        );
        $this->recordIds['newHotelId'] = (int)array_values($this->actionService->getDataHandler()->substNEWwithIDs)[0];
    }

    /**
     * Removes the added hotel from its page, like the backend form does.
     */
    private function removeAddedHotelChildFromPage(): void
    {
        $this->actionService->modifyRecord(
            self::TABLE_Page,
            self::VALUE_PageId,
            [self::FIELD_PageHotel => '2'],
            [self::TABLE_Hotel => [$this->recordIds['newHotelId']]]
        );
    }

    /**
     * Submits the hotel together with its page, like the backend form does.
     */
    private function modifyHotelChildOfPage(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2'],
                self::TABLE_Hotel => ['uid' => 2, 'title' => 'Hotel #0 modified', 'hidden' => 1],
            ]
        );
    }

    /**
     * Content element 297 has two children, both are localized. A third child is then created in the
     * default language *between* the two existing ones and synchronized into the translation. The new
     * translated child must end up between the two existing translations, not appended after them.
     */
    public function inlineLocalizeSynchronizeSortsNewChildLikeOriginal(): void
    {
        // Translate page 89 first
        $newTableIds = $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
        // Localize CE 297 which has two hotels, those are localized, too.
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
        // Add a third hotel to the default language CE, sorted between the two existing ones.
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => [
                    'uid' => self::VALUE_ContentIdFirst,
                    self::FIELD_ContentHotel => self::VALUE_HotelIdFirst . ',__nextUid,' . self::VALUE_HotelIdSecond,
                ],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #1.5'],
            ]
        );
        // Now inlineLocalizeSynchronize->synchronize - This is the 'synchronize with original language'
        // button when inline 'appearance' 'showSynchronizationLink' has been enabled.
        $this->actionService->invoke(
            [],
            [
                self::TABLE_Content => [
                    $this->recordIds['localizedContentId'] => [
                        'inlineLocalizeSynchronize' => [
                            'field' => self::FIELD_ContentHotel,
                            'language' => self::VALUE_LanguageId,
                            'action' => 'synchronize',
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Content element 297 has two children, both are localized. A hotel that only exists in the
     * translation is then added as *first* child of the localized content element. Synchronizing
     * must sort the translations like their originals, but keep the translation-only child at the
     * position the editor put it.
     */
    public function inlineLocalizeSynchronizeKeepsTranslationOnlyChildPosition(): void
    {
        // Translate page 89 first
        $newTableIds = $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->recordIds['localizedPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageId];
        // Localize CE 297 which has two hotels, those are localized, too.
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
        $this->recordIds['localizedHotelIdFirst'] = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdFirst];
        $this->recordIds['localizedHotelIdSecond'] = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdSecond];
        // Add a hotel to the localized CE only, sorted before the two translated ones.
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => [
                    'uid' => $this->recordIds['localizedContentId'],
                    self::FIELD_ContentHotel => '__nextUid,' . $this->recordIds['localizedHotelIdFirst'] . ',' . $this->recordIds['localizedHotelIdSecond'],
                ],
                self::TABLE_Hotel => ['uid' => '__NEW', 'sys_language_uid' => self::VALUE_LanguageId, 'title' => 'Hotel in dansk only'],
            ]
        );
        // Now inlineLocalizeSynchronize->synchronize - This is the 'synchronize with original language'
        // button when inline 'appearance' 'showSynchronizationLink' has been enabled.
        $this->actionService->invoke(
            [],
            [
                self::TABLE_Content => [
                    $this->recordIds['localizedContentId'] => [
                        'inlineLocalizeSynchronize' => [
                            'field' => self::FIELD_ContentHotel,
                            'language' => self::VALUE_LanguageId,
                            'action' => 'synchronize',
                        ],
                    ],
                ],
            ]
        );
    }

    public function inlineLocalizeSynchronizeLocalizeMissing(): void
    {
        // Translate page 89 first
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        // Localize CE 297 which has two hotels, those are localized, too.
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds['tt_content'][self::VALUE_ContentIdFirst];
        $this->recordIds['localizedHotelId'] = $newTableIds['tx_testirreforeignfield_hotel'][self::VALUE_HotelIdFirst];
        // Delete one localized hotel (and its children) again.
        // We end up with having one localized hotel child and a missing one, while both exist in default language.
        $this->actionService->deleteRecord('tx_testirreforeignfield_hotel', $this->recordIds['localizedHotelId']);
        // Now inlineLocalizeSynchronize->localize - This is the 'localize all records' button when inline
        // 'appearance' 'showAllLocalizationLink' has been enabled. It should re-localize the missing hotel again.
        $this->actionService->invoke(
            [],
            [
                'tt_content' => [
                    $this->recordIds['localizedContentId'] => [
                        'inlineLocalizeSynchronize' => [
                            'field' => 'tx_testirreforeignfield_hotels',
                            'language' => 1,
                            'action' => 'localize',
                        ],
                    ],
                ],
            ]
        );
    }
}
