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

namespace TYPO3\CMS\Core\DataHandling\Localization;

use TYPO3\CMS\Core\Authentication\AccessCheckResult;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\PageDoktypeRegistry;
use TYPO3\CMS\Core\DataHandling\PagePermissionChecker;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Schema\Capability\RootLevelCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Decides whether a backend user may localize a record stored on a page.
 * DataHandler applies it before localizing a record, and the backend uses
 * it to only offer localizations which DataHandler accepts.
 *
 * Pages are not covered, as their localization requires other permissions,
 * records of table "pages" are therefore never considered localizable.
 *
 * The record, given as array or RecordInterface, must contain all fields of
 * the table which are checked by "authMode", e.g. "CType", as authMode is
 * only evaluated for fields present in the record.
 *
 * @internal not part of TYPO3 Core API
 */
final readonly class LocalizationAccessChecker
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private PageDoktypeRegistry $pageDoktypeRegistry,
        private PagePermissionChecker $pagePermissionChecker,
    ) {}

    /**
     * Full check for the backend, including the table modify access of the user, read-only tables
     * and whether records of the table can be created in the current workspace.
     *
     * @param array $pageRecord The full live record of the page the record is stored on, without workspace overlay, empty for records on the root level
     */
    public function isRecordLocalizable(
        string $table,
        array|RecordInterface $record,
        int $targetLanguageId,
        int $pageId,
        array $pageRecord,
        BackendUserAuthentication $backendUser,
    ): bool {
        return $backendUser->check('tables_modify', $table)
            && $this->tcaSchemaFactory->has($table)
            && !$this->tcaSchemaFactory->get($table)->hasCapability(TcaSchemaCapability::AccessReadOnly)
            && $backendUser->workspaceCanCreateNewRecord($table)
            && $this->checkLocalizationAccess($table, $record, $targetLanguageId, $pageId, $pageRecord, $backendUser)->isAllowed;
    }

    /**
     * Checks everything except the table modify access, which DataHandler evaluates on its own,
     * as it may be extended by hooks, and except read-only tables and the workspace restrictions
     * of the table, which DataHandler evaluates when writing the localized record.
     *
     * @param array $pageRecord The full live record of the page the record is stored on, without workspace overlay, empty for records on the root level
     * @param int $requiredPagePermission Permission the user needs on the page, Permission::PAGE_EDIT for file references of page properties
     */
    public function checkLocalizationAccess(
        string $table,
        array|RecordInterface $record,
        int $targetLanguageId,
        int $pageId,
        array $pageRecord,
        BackendUserAuthentication $backendUser,
        int $requiredPagePermission = Permission::CONTENT_EDIT,
    ): AccessCheckResult {
        if ($table === 'pages') {
            return new AccessCheckResult(false, 'Localization of pages is not covered by this check');
        }
        if (!$this->tcaSchemaFactory->has($table)) {
            return new AccessCheckResult(false, 'Table "' . $table . '" is not defined');
        }
        $schema = $this->tcaSchemaFactory->get($table);
        if (!$schema->isLanguageAware()) {
            return new AccessCheckResult(false, 'Table "' . $table . '" is not language aware');
        }
        /** @var RootLevelCapability $rootLevelCapability */
        $rootLevelCapability = $schema->getCapability(TcaSchemaCapability::RestrictionRootLevel);
        if ($pageId === 0) {
            if (!$rootLevelCapability->canExistOnRootLevel()
                || (!$backendUser->isAdmin() && !$rootLevelCapability->shallIgnoreRootLevelRestriction())
            ) {
                return new AccessCheckResult(false, 'Table "' . $table . '" is not allowed on the root level');
            }
        } else {
            if ($pageRecord === [] || !$this->pagePermissionChecker->hasPageContextPermission($table, $requiredPagePermission, $pageRecord, $backendUser)) {
                return new AccessCheckResult(false, 'Missing permission to edit content on page ' . $pageId);
            }
            if (!$rootLevelCapability->canExistOnPages()
                || !$this->pageDoktypeRegistry->isRecordTypeAllowedForDoktype($table, (int)($pageRecord['doktype'] ?? 0))
            ) {
                return new AccessCheckResult(false, 'Table "' . $table . '" is not allowed on page ' . $pageId);
            }
        }
        // The translation is checked as a new record in the target language, so "editlock" of the
        // record in the source language does not prevent its localization.
        $localizedRecord = $record instanceof RecordInterface ? $record->getRawRecord()?->toArray() : $record;
        if ($localizedRecord === null) {
            return new AccessCheckResult(false, 'Record of table "' . $table . '" has no raw record to check');
        }
        $localizedRecord[$schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName()] = $targetLanguageId;
        return $backendUser->checkRecordEditAccess($table, $localizedRecord, true);
    }
}
