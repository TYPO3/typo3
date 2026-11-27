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

use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

abstract class AbstractActionWorkspacesTestCase extends AbstractActionTestCase
{
    protected const VALUE_WorkspaceId = 1;

    protected const SCENARIO_DataSet = __DIR__ . '/DataSet/ImportDefaultWorkspaces.csv';

    protected const VALUE_PageIdWithNestedHotel = 92;

    protected array $coreExtensionsToLoad = ['workspaces'];

    public function copyPageWithNestedChildrenAndWorkspaceVersionOfTargetPage(): void
    {
        // Page 51 is a workspace version of the target page and has the uid the copied hotel gets.
        // The copied offer below that hotel must end up on the copied page, not on the target page.
        $this->importCSVDataSet(__DIR__ . '/DataSet/ImportPageWithNestedHotelAndTargetPageVersion.csv');
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Page, self::VALUE_PageIdWithNestedHotel, self::VALUE_PageIdTarget);
        $this->recordIds['newPageId'] = $newTableIds[self::TABLE_Page][self::VALUE_PageIdWithNestedHotel];
    }

    /**
     * Translates content element 297 with its hotels in live, modifies the first hotel and its
     * translation in the workspace, which creates workspace versions of both, and copies the
     * content element in the workspace. The copied translation must point to the copied hotel
     * and never to the uid of a workspace version.
     *
     * See DataSet/copyLocalizedParentContentWithModifiedHotels.csv
     */
    public function copyLocalizedParentContentWithModifiedHotels(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_LanguageId);
        $localizedHotelId = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdFirst];
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $this->actionService->modifyRecord(self::TABLE_Hotel, self::VALUE_HotelIdFirst, ['title' => 'Testing #1']);
        $this->actionService->modifyRecord(self::TABLE_Hotel, $localizedHotelId, ['title' => 'Testing #2']);
        $newTableIds = $this->actionService->copyRecord(self::TABLE_Content, self::VALUE_ContentIdFirst, self::VALUE_PageId);
        $this->recordIds['newContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdFirst];
    }

    public function createAndLocalizeParentContentWithHotelAndOfferChildrenAndDiscardLocalizedParent(): void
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
        $localizedTableIds = $this->actionService->localizeRecord(self::TABLE_Content, $this->recordIds['newContentId'], self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $localizedTableIds[self::TABLE_Content][$this->recordIds['newContentId']];
        $versionedLocalizedContentId = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Content, $this->recordIds['localizedContentId']);
        $this->actionService->clearWorkspaceRecord(self::TABLE_Content, $versionedLocalizedContentId);
    }

    /**
     * FormEngine names an inline child by the uid of its workspace version,
     * so removing a modified child sends the delete command for that uid.
     */
    public function modifyHotelChildThenModifyParentAndDeleteHotelChildByVersionId(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Hotel, self::VALUE_HotelIdSecond, ['title' => 'Testing #1']);
        $this->recordIds['versionedHotelId'] = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Hotel, self::VALUE_HotelIdSecond);
        $this->actionService->modifyRecord(
            self::TABLE_Content,
            self::VALUE_ContentIdFirst,
            [self::FIELD_ContentHotel => '3'],
            [self::TABLE_Hotel => [$this->recordIds['versionedHotelId']]]
        );
    }

    /**
     * Page 89 is localized into two languages in live, and a hotel is added to
     * it, which copies both hotels into each translation. In the workspace, the
     * Danish copy of "Hotel #0" is moved behind the Danish copy of "Hotel #007",
     * and a third hotel is added to the default language page. Each translation
     * receives exactly one copy of it and keeps its existing copies, although
     * the moved copy has a second row with the same origin.
     */
    public function localizePageTwiceAndAddMonoglotHotelChildInLiveThenMoveCopyAndAddHotelChildWithLocalizationExclude(): void
    {
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['languageField']);
        unset($GLOBALS['TCA'][self::TABLE_Hotel]['ctrl']['transOrigPointerField']);
        $GLOBALS['TCA'][self::TABLE_Page]['columns'][self::FIELD_PageHotel]['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->setWorkspaceId(0);
        $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        $this->actionService->localizeRecord(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageIdSecond);
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #007'],
            ]
        );
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        // Hotel 6 is the Danish copy of "Hotel #0", hotel 9 the Danish copy of "Hotel #007"
        $this->actionService->moveRecord(self::TABLE_Hotel, 6, -9);
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Page => ['uid' => self::VALUE_PageId, self::FIELD_PageHotel => '2,8,__nextUid'],
                self::TABLE_Hotel => ['uid' => '__NEW', 'title' => 'Hotel #008'],
            ]
        );
    }

    public function localizeParentContentInLiveThenModifyAndDeleteLocalizedHotelChildByVersionId(): void
    {
        $this->setWorkspaceId(0);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Content, self::VALUE_ContentIdLast, self::VALUE_LanguageId);
        $this->recordIds['localizedContentId'] = $newTableIds[self::TABLE_Content][self::VALUE_ContentIdLast];
        $this->recordIds['localizedHotelId'] = $newTableIds[self::TABLE_Hotel][self::VALUE_HotelIdThird];
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $this->actionService->modifyRecord(self::TABLE_Hotel, $this->recordIds['localizedHotelId'], ['title' => 'Testing #1']);
        $this->recordIds['versionedLocalizedHotelId'] = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Hotel, $this->recordIds['localizedHotelId']);
        $this->actionService->modifyRecord(
            self::TABLE_Content,
            $this->recordIds['localizedContentId'],
            [self::FIELD_ContentHotel => ''],
            [self::TABLE_Hotel => [$this->recordIds['versionedLocalizedHotelId']]]
        );
    }

    public function modifyAndDiscardAndModifyParentWithHotelChild(): void
    {
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdFirst, 'header' => 'Testing #1', self::FIELD_ContentHotel => '3,4'],
                self::TABLE_Hotel => ['uid' => 4, 'title' => 'Testing #1'],
            ]
        );
        $this->recordIds['versionedContentId'] = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Content, self::VALUE_ContentIdFirst);
        $this->recordIds['versionedHotelIdFirst'] = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Hotel, 3);
        $this->recordIds['versionedHotelIdSecond'] = $this->actionService->getDataHandler()->getAutoVersionId(self::TABLE_Hotel, 4);
        $this->actionService->clearWorkspaceRecords(
            [
                self::TABLE_Content => [$this->recordIds['versionedContentId']],
            ]
        );
        $this->actionService->modifyRecords(
            self::VALUE_PageId,
            [
                self::TABLE_Content => ['uid' => self::VALUE_ContentIdFirst, 'header' => 'Testing #2', self::FIELD_ContentHotel => '3,4'],
                self::TABLE_Hotel => ['uid' => 4, 'title' => 'Testing #2'],
            ]
        );
    }
}
