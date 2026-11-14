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

namespace TYPO3\CMS\Backend\LinkHandler;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Resolves the target of a record link ("t3://record?identifier=...&uid=...")
 * to the record a backend user may see, for the link preview of the RTE and
 * the explanation of fields of type "link".
 *
 * @internal
 */
final readonly class LinkedRecordResolver
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * The table of an identifier is configured in TCEMAIN.linkHandler of the page TSconfig,
     * so the page the link is edited on decides which table an identifier refers to.
     *
     * @param array $linkDetails Result of LinkService::resolve() for a record link
     * @param array $pageTsConfig Page TSconfig of the page the link is edited on
     * @return array{table: string, record: array, pageUid: int}|null The workspace overlaid
     *         record and the page it is shown on, or null if it does not exist or is not
     *         accessible for the backend user
     */
    public function resolve(array $linkDetails, array $pageTsConfig, BackendUserAuthentication $backendUser): ?array
    {
        $identifier = $linkDetails['identifier'] ?? null;
        $uid = $linkDetails['uid'] ?? null;
        if (!is_string($identifier) || !MathUtility::canBeInterpretedAsInteger($uid)) {
            return null;
        }
        $table = $pageTsConfig['TCEMAIN.']['linkHandler.'][$identifier . '.']['configuration.']['table'] ?? null;
        if (!is_string($table) || !$this->tcaSchemaFactory->has($table) || !$backendUser->check('tables_select', $table)) {
            return null;
        }
        $record = BackendUtility::getRecordWSOL($table, (int)$uid);
        if ($record === null || !$this->isInCurrentWorkspace($record, $backendUser)) {
            return null;
        }
        // A linked page is checked itself, any other record by the page it is stored on
        $pageUid = $table === 'pages' ? (int)$record['uid'] : (int)$record['pid'];
        if ($pageUid === 0) {
            $rootLevelCapability = $this->tcaSchemaFactory->get($table)->getCapability(TcaSchemaCapability::RestrictionRootLevel);
            if (!$backendUser->isAdmin() && !$rootLevelCapability->shallIgnoreRootLevelRestriction()) {
                return null;
            }
        } elseif (BackendUtility::readPageAccess($pageUid, $backendUser->getPagePermsClause(Permission::PAGE_SHOW)) === false) {
            return null;
        }
        return ['table' => $table, 'record' => $record, 'pageUid' => $pageUid];
    }

    /**
     * Records of a workspace can be addressed by their own uid, so a version of another
     * workspace and a record deleted in the current workspace are not resolved.
     */
    public function isInCurrentWorkspace(array $record, BackendUserAuthentication $backendUser): bool
    {
        $workspaceId = (int)($record['t3ver_wsid'] ?? 0);
        return ($workspaceId === 0 || $workspaceId === $backendUser->workspace)
            && VersionState::tryFrom((int)($record['t3ver_state'] ?? 0)) !== VersionState::DELETE_PLACEHOLDER;
    }
}
