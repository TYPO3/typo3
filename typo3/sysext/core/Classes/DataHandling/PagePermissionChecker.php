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

namespace TYPO3\CMS\Core\DataHandling;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Exception\InvalidPageRecordException;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\VirtualRecord;

/**
 * Checks the permissions of a backend user for a record of a table in the context
 * of a page, as DataHandler does before writing: web mount, the permission bits of
 * the page and its "editlock".
 *
 * @internal Implements a DataHandler detail. Should only be used by the TYPO3 Core.
 */
final readonly class PagePermissionChecker
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * When $page is VirtualRecord::RootPage, the page permission bits are not checked.
     * Access is granted if the table ignores the root level restriction instead.
     *
     * @param string $table Table name of the record on the particular page to be checked
     * @param int $perms Permission restrictions to observe. An integer bitmask of Permission constants
     * @param array|VirtualRecord $page Full page record
     * @param bool $useDeleteClause Use the delete clause to check if the page is deleted
     */
    public function hasPageContextPermission(
        string $table,
        int $perms,
        array|VirtualRecord $page,
        BackendUserAuthentication $backendUser,
        bool $useDeleteClause = true
    ): bool {
        if (!$this->tcaSchemaFactory->has($table)) {
            return false;
        }
        if (!$perms) {
            throw new \RuntimeException('Invalid $perms bitset: "' . $perms . '"', 1270853920);
        }
        if ($backendUser->isAdmin()) {
            return true;
        }
        if ($page === VirtualRecord::RootPage) {
            $tableSchema = $this->tcaSchemaFactory->get($table);
            return $tableSchema->getCapability(TcaSchemaCapability::RestrictionRootLevel)->shallIgnoreRootLevelRestriction();
        }
        $pagesSchema = $this->tcaSchemaFactory->get('pages');
        try {
            if (!$pagesSchema->hasCapability(TcaSchemaCapability::IgnoreWebMountRestriction) && !$backendUser->isInWebMount($page, '', $useDeleteClause)) {
                return false;
            }
        } catch (InvalidPageRecordException) {
            return false;
        }
        $beUserUid = $backendUser->getUserId();
        if (!$beUserUid) {
            return false;
        }
        $permission = new Permission($perms);

        $editLockFieldName = null;
        $editLockCheck = false;
        if ($pagesSchema->hasCapability(TcaSchemaCapability::EditLock)) {
            $editLockFieldName = $pagesSchema->getCapability(TcaSchemaCapability::EditLock)->getFieldName();
            if ($permission->editPagePermissionIsGranted() || $permission->deletePagePermissionIsGranted() || $permission->editContentPermissionIsGranted()) {
                $editLockCheck = true;
            }
        }
        $groupUids = $backendUser->userGroupsUID;
        // A PHP implementation of BackendUserAuthentication->getPagePermsClause() plus the "editlock" check.
        return (!$editLockCheck || (int)($page[$editLockFieldName] ?? 0) === 0)
            && (
                ((int)($page['perms_everybody'] ?? 0) & $perms) === $perms
                || ((int)($page['perms_userid'] ?? 0) === $beUserUid && ((int)($page['perms_user'] ?? 0) & $perms) === $perms)
                || ($groupUids !== [] && in_array((int)($page['perms_groupid'] ?? 0), $groupUids, true) && ((int)($page['perms_group'] ?? 0) & $perms) === $perms)
            );
    }
}
