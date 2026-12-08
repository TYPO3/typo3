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

namespace TYPO3\CMS\Redirects\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\History\RecordHistory;
use TYPO3\CMS\Backend\History\RecordHistoryRollback;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;
use TYPO3\CMS\Core\DataHandling\Model\CorrelationId;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Redirects\Service\SlugService;
use TYPO3\CMS\Redirects\Service\TemporaryPermissionMutationService;

/**
 * @internal
 */
#[AsController]
readonly class RecordHistoryRollbackController
{
    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private RecordHistoryRollback $recordHistoryRollback,
        private TemporaryPermissionMutationService $temporaryPermissionMutationService
    ) {}

    public function revertCorrelation(ServerRequestInterface $request): ResponseInterface
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($this->getBackendUser());
        $revertedCorrelationTypes = [];
        $correlationIds = $request->getParsedBody()['correlation_ids'] ?? [];
        /** @var CorrelationId[] $correlationIds */
        $correlationIds = array_map(
            static function (string $correlationId) {
                return CorrelationId::fromString($correlationId);
            },
            $correlationIds
        );
        foreach ($correlationIds as $correlationId) {
            $type = $correlationId->getAspects()[1] ?? null;
            if ($type !== null) {
                $revertedCorrelationTypes[] = $type;
            }
            $this->rollBackCorrelation($correlationId);
        }
        $result = [
            'status' => 'error',
            'title' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:redirects_error_title'),
            'message' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:redirects_error_message'),
        ];
        if (in_array('redirect', $revertedCorrelationTypes, true)) {
            $result = [
                'status' => 'ok',
                'title' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:revert_redirects_success_title'),
                'message' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:revert_redirects_success_message'),
            ];
            if (in_array('slug', $revertedCorrelationTypes, true)) {
                $result = [
                    'status' => 'ok',
                    'title' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:revert_update_success_title'),
                    'message' => $languageService->sL('LLL:EXT:redirects/Resources/Private/Language/locallang_slug_service.xlf:revert_update_success_message'),
                ];
            }
        }
        return new JsonResponse($result);
    }

    protected function rollBackCorrelation(CorrelationId $correlationId): void
    {
        $currentUserId = $this->getBackendUser()->getUserId();
        $historyEntries = GeneralUtility::makeInstance(RecordHistory::class)->findEventsForCorrelation((string)$correlationId);

        // Verify the correlation belongs to the current user before allowing rollback.
        // All entries sharing a correlation_id are written by the same user, so checking
        // any one entry is sufficient; we use the first (most recent) for the guard.
        $firstEntry = reset($historyEntries);
        if ($firstEntry === false || (int)$firstEntry['userid'] !== $currentUserId) {
            return;
        }

        $isRedirectCreation = $correlationId->getAspects() === [SlugService::CORRELATION_ID_IDENTIFIER, 'redirect'];
        foreach ($historyEntries as $recordHistoryEntry) {
            if ($isRedirectCreation
                && $recordHistoryEntry['tablename'] === 'sys_redirect'
                && (int)$recordHistoryEntry['actiontype'] === RecordHistoryStore::ACTION_ADD
                && (int)$recordHistoryEntry['userid'] === $currentUserId
            ) {
                // Automatically created redirects are stored on the site root page, which the user
                // may neither see nor edit, so they are deleted the way they were created.
                $this->recordHistoryRollback->performRollback(
                    'ALL',
                    ['insertsDeletes' => ['sys_redirect:' . (int)$recordHistoryEntry['recuid'] => 1]],
                    $this->temporaryPermissionMutationService->createRedirectPersistenceUser()
                );
                continue;
            }
            $element = $recordHistoryEntry['tablename'] . ':' . $recordHistoryEntry['recuid'];
            $tempRecordHistory = GeneralUtility::makeInstance(RecordHistory::class, $element);
            $tempRecordHistory->setLastHistoryEntryNumber((int)$recordHistoryEntry['uid']);
            $this->recordHistoryRollback->performRollback('ALL', $tempRecordHistory->getDiff($tempRecordHistory->getChangeLog()));
        }
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
