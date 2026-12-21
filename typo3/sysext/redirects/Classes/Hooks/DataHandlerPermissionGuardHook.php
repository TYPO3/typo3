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

namespace TYPO3\CMS\Redirects\Hooks;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\SysLog\Action\Database as SystemLogDatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Redirects\Security\RedirectPermissionGuard;

/**
 * @internal This class is a specific TYPO3 hook implementation and is not part of the Public TYPO3 API.
 */
#[Autoconfigure(public: true)]
final readonly class DataHandlerPermissionGuardHook
{
    public function __construct(
        private RedirectPermissionGuard $redirectPermissionGuard,
    ) {}

    /**
     * @param array<string, mixed>|null $incomingFieldArray
     * @param-out array<string, mixed>|null $incomingFieldArray
     */
    public function processDatamap_preProcessFieldArray(
        ?array &$incomingFieldArray,
        string $table,
        string|int $id,
        DataHandler $dataHandler,
    ): void {
        if ($table !== 'sys_redirect') {
            return;
        }

        $redirect = $incomingFieldArray ?? [];

        // Partial updates (e.g. toggling "disabled" from the list view) only carry the
        // changed fields. Fall back to the persisted values so the permission check is
        // performed against the record's actual source host and target.
        if (MathUtility::canBeInterpretedAsInteger($id)
            && (!isset($redirect['source_host']) || !isset($redirect['target']))
        ) {
            $existingRecord = BackendUtility::getRecord('sys_redirect', (int)$id, 'source_host,target') ?? [];
            $redirect += $existingRecord;
        }

        if (!$this->redirectPermissionGuard->isAllowedRedirect($redirect)) {
            // Reset incoming field array to avoid further processing in DataHandler
            // in case the given source host is not allowed for the current user
            $incomingFieldArray = null;

            if (MathUtility::canBeInterpretedAsInteger($id)) {
                // Record update
                $dataHandler->log(
                    'sys_redirect',
                    (int)$id,
                    SystemLogDatabaseAction::UPDATE,
                    null,
                    SystemLogErrorClassification::USER_ERROR,
                    'Attempt to modify sys_redirect record "%d" is disallowed',
                    null,
                    [$id],
                );
            } else {
                // New record
                $dataHandler->log(
                    'sys_redirect',
                    0,
                    SystemLogDatabaseAction::INSERT,
                    null,
                    SystemLogErrorClassification::USER_ERROR,
                    'Attempt to create a new sys_redirect record is disallowed',
                );
            }
        }
    }

    /**
     * Enforce the same per-site redirect permission boundary on command operations
     * (delete, undelete, copy, move, localize, ...) as processDatamap_preProcessFieldArray
     * does on create/update. Without this, a user with generic sys_redirect table
     * modify rights could mutate redirects of sites they are not allowed to manage,
     * because sys_redirect ignores web mount and root level restrictions.
     */
    public function processCmdmap(
        string $command,
        string $table,
        string|int $id,
        mixed $value,
        bool &$commandIsProcessed,
        DataHandler $dataHandler,
    ): void {
        if ($commandIsProcessed
            || $table !== 'sys_redirect'
            || !MathUtility::canBeInterpretedAsInteger($id)
        ) {
            return;
        }

        // Fetch including deleted records, so undelete is guarded as well.
        $record = BackendUtility::getRecord('sys_redirect', (int)$id, '*', '', false);
        if ($record === null || $this->redirectPermissionGuard->isAllowedRedirect($record)) {
            return;
        }

        // Mark the command as processed, so DataHandler skips the actual operation.
        $commandIsProcessed = true;
        $dataHandler->log(
            'sys_redirect',
            (int)$id,
            match ($command) {
                'delete' => SystemLogDatabaseAction::DELETE,
                'copy', 'undelete' => SystemLogDatabaseAction::INSERT,
                'move' => SystemLogDatabaseAction::MOVE,
                'localize' => SystemLogDatabaseAction::LOCALIZE,
                default => SystemLogDatabaseAction::UPDATE,
            },
            null,
            SystemLogErrorClassification::USER_ERROR,
            'Attempt to run command "%s" on sys_redirect record "%d" is disallowed',
            null,
            [$command, (int)$id],
        );
    }
}
