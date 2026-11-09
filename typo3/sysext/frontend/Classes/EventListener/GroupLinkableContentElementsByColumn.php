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

namespace TYPO3\CMS\Frontend\EventListener;

use TYPO3\CMS\Backend\LinkHandler\Event\ModifyLinkableRecordsOfPageEvent;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Groups the content elements listed in the page tab of the link browser by the
 * columns of the backend layout of the page, like the Layout module does. Content
 * elements of columns the backend layout does not define, for example children
 * of container elements, are listed last as "Other columns".
 *
 * @internal
 */
final readonly class GroupLinkableContentElementsByColumn
{
    #[AsEventListener]
    public function __invoke(ModifyLinkableRecordsOfPageEvent $event): void
    {
        if ($event->table !== 'tt_content') {
            return;
        }
        // Instantiated on demand: the event is dispatched by EXT:backend only, which EXT:frontend does not require
        $columns = GeneralUtility::makeInstance(BackendLayoutView::class)
            ->getBackendLayoutForPage((int)$event->page['uid'])
            ->getUsedColumns();
        $recordsByColumn = array_fill_keys(array_keys($columns), []);
        $recordsOfOtherColumns = [];
        foreach ($event->getGroups() as $group) {
            foreach ($group['records'] as $record) {
                $colPos = (int)($record['colPos'] ?? 0);
                if (array_key_exists($colPos, $recordsByColumn)) {
                    $recordsByColumn[$colPos][] = $record;
                } else {
                    $recordsOfOtherColumns[] = $record;
                }
            }
        }
        $languageService = $this->getLanguageService();
        $groups = [];
        foreach ($recordsByColumn as $colPos => $records) {
            if ($records !== []) {
                $groups[] = ['label' => $languageService->sL((string)$columns[$colPos]), 'records' => $records];
            }
        }
        if ($recordsOfOtherColumns !== []) {
            $groups[] = ['label' => $languageService->sL('backend.layout:otherColumns'), 'records' => $recordsOfOtherColumns];
        }
        $event->setGroups($groups);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
