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

namespace TYPO3\CMS\Backend\Controller\ContentElement;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\History\RecordHistory;
use TYPO3\CMS\Backend\History\RecordHistoryRollback;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\LanguageSelectorBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\ValueFormatter\FlexFormValueFormatter;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Domain\DateTimeFactory;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\DiffGranularity;
use TYPO3\CMS\Core\Utility\DiffUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Service\StagesService;

/**
 * Controller for showing the history module of TYPO3s backend.
 *
 * @internal This class is a specific Backend controller implementation and is not considered part of the Public TYPO3 API.
 */
#[AsController]
class ElementHistoryController
{
    protected RecordHistory $historyObject;

    /**
     * Display inline differences or not
     */
    protected bool $showDiff = true;

    /**
     * Show entries of one operation as a group instead of a flat list
     */
    protected bool $groupByOperation = false;
    protected array $recordCache = [];

    protected ModuleTemplate $view;

    protected string $returnUrl = '';

    public function __construct(
        protected readonly IconFactory $iconFactory,
        protected readonly UriBuilder $uriBuilder,
        protected readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly DiffUtility $diffUtility,
        private readonly FlexFormValueFormatter $flexFormValueFormatter,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly ComponentFactory $componentFactory,
        private readonly SiteFinder $siteFinder,
        private readonly LanguageSelectorBuilder $languageSelectorBuilder,
        private readonly PageAncestryResolver $pageAncestryResolver,
    ) {}

    /**
     * Injects the request object for the current request or sub request
     * As this controller goes only through the main() method, it is rather simple for now
     */
    public function mainAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->view = $this->moduleTemplateFactory->create($request);
        $backendUser = $this->getBackendUser();
        $this->view->getDocHeaderComponent()->setPageBreadcrumb([]);

        $parsedBody = $request->getParsedBody();
        $queryParams = $request->getQueryParams();

        $this->returnUrl = GeneralUtility::sanitizeLocalUrl($parsedBody['returnUrl'] ?? $queryParams['returnUrl'] ?? '', $request);

        $lastHistoryEntry = (int)($parsedBody['historyEntry'] ?? $queryParams['historyEntry'] ?? 0);
        // A rollback changes records, so it is only accepted as POST
        $rollbackFields = $parsedBody['rollbackFields'] ?? null;
        $rollbackScope = $parsedBody['rollbackScope'] ?? null;
        $element = $parsedBody['element'] ?? $queryParams['element'] ?? null;
        $moduleSettings = $this->processSettings($request);
        $this->view->assign('isUserInWorkspace', $backendUser->workspace > 0);

        $this->showDiff = (bool)$moduleSettings['showDiff'];
        $this->groupByOperation = (bool)($moduleSettings['groupByOperation'] ?? false);

        // Start history object
        $this->historyObject = GeneralUtility::makeInstance(RecordHistory::class, $element);
        $this->historyObject->setShowSubElements((bool)$moduleSettings['showSubElements']);
        $this->historyObject->setLastHistoryEntryNumber($lastHistoryEntry);
        if ($moduleSettings['maxSteps']) {
            $this->historyObject->setMaxSteps((int)$moduleSettings['maxSteps']);
        }

        // Do the actual logic now (rollback, show a diff for certain changes,
        // or show the full history of a page or a specific record)
        if ($rollbackScope !== null) {
            $this->rollbackOperation((string)$rollbackScope);
        }
        $changeLog = $this->historyObject->getChangeLog();
        if (!empty($changeLog)) {
            if ($rollbackFields !== null) {
                $diff = $this->historyObject->getDiff($changeLog);
                GeneralUtility::makeInstance(RecordHistoryRollback::class)->performRollback($rollbackFields, $diff);
            } elseif ($lastHistoryEntry) {
                $completeDiff = $this->historyObject->getDiff($changeLog);
                $this->displayMultipleDiff($completeDiff);
                $button = $this->componentFactory->createLinkButton()
                    ->setHref($this->buildUrl(['historyEntry' => '']))
                    ->setIcon($this->iconFactory->getIcon('actions-view-go-back', IconSize::SMALL))
                    ->setTitle($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_show_rechis.xlf:fullView'))
                    ->setShowLabelText(true);
                $this->view->addButtonToButtonBar($button);
            }
            if ($this->historyObject->getElementString() !== '') {
                $this->displayHistory($changeLog);
            }
        }

        $elementData = $this->historyObject->getElementInformation();
        $editLock = false;
        if (!empty($elementData)) {
            [$elementTable, $elementUid] = $elementData;
            $elementUid = (int)$elementUid;
            $this->setPagePath($elementTable, $elementUid);
            $editLock = $this->getEditLockFromElement($elementTable, $elementUid);
            // Get link to page history if the element history is shown
            if ($elementTable !== 'pages') {
                $parentPage = BackendUtility::getRecord($elementTable, $elementUid, '*', '', false);
                if ($parentPage['pid'] > 0 && BackendUtility::readPageAccess($parentPage['pid'], $backendUser->getPagePermsClause(Permission::PAGE_SHOW))) {
                    $button = $this->componentFactory->createLinkButton()
                        ->setHref($this->buildUrl([
                            'element' => 'pages:' . $parentPage['pid'],
                            'historyEntry' => '',
                        ]))
                        ->setIcon($this->iconFactory->getIcon('apps-pagetree-page-default', IconSize::SMALL))
                        ->setTitle($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_show_rechis.xlf:elementHistory_link'))
                        ->setShowLabelText(true);
                    $this->view->addButtonToButtonBar($button, ButtonBar::BUTTON_POSITION_LEFT, 2);
                }
            }
        }

        if ($element !== null) {
            $this->addLanguageSwitcher($request, $backendUser, $element);
        }

        $this->view->assign('editLock', $editLock);
        $this->view->assign('moduleSettings', $moduleSettings);
        $this->view->assign('settingsFormUrl', $this->buildUrl());
        $this->view->assign('rollbackFormUrl', $this->buildUrl());

        // Setting up the buttons and markers for docheader
        $this->getButtons();

        return $this->view->renderResponse('RecordHistory/Main');
    }

    /**
     * Creates the correct path to the current record
     */
    protected function setPagePath(string $table, int $uid): void
    {
        $record = BackendUtility::getRecord($table, $uid, '*', '', false);
        if ($table === 'pages') {
            $pageId = $uid;
        } else {
            $pageId = $record['pid'];
        }

        $pageAccess = BackendUtility::readPageAccess($pageId, $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW));
        if (is_array($pageAccess)) {
            $this->view->getDocHeaderComponent()->setPageBreadcrumb($pageAccess);
        }

        $schema = $this->tcaSchemaFactory->get($table);
        $this->view->assignMultiple([
            'recordTable' => $table,
            'recordTableReadable' => $schema->getTitle($this->getLanguageService()->sL(...)),
            'recordUid' => $uid,
            'recordTitle' => $this->generateTitle($table, (string)$uid),
        ]);
    }

    protected function getButtons(): void
    {
        if ($this->returnUrl) {
            $backButton = $this->componentFactory->createLinkButton()
                ->setHref($this->returnUrl)
                ->setTitle($this->getLanguageService()->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:rm.closeDoc'))
                ->setShowLabelText(true)
                ->setIcon($this->iconFactory->getIcon('actions-close', IconSize::SMALL));
            $this->view->addButtonToButtonBar($backButton);
        }
    }

    protected function processSettings(ServerRequestInterface $request): array
    {
        // Get current selection from UC, merge data, write it back to UC
        $currentSelection = $this->getBackendUser()->getModuleData('history');
        if (!is_array($currentSelection)) {
            $currentSelection = ['maxSteps' => '', 'showDiff' => 1, 'showSubElements' => 1, 'groupByOperation' => 0];
        }
        $currentSelectionOverride = $request->getParsedBody()['settings'] ?? null;
        if (is_array($currentSelectionOverride) && !empty($currentSelectionOverride)) {
            $currentSelection = array_merge($currentSelection, $currentSelectionOverride);
            $this->getBackendUser()->pushModuleData('history', $currentSelection);
        }
        return $currentSelection;
    }

    /**
     * Add a translation selection dropdown if the record is language aware.
     */
    protected function addLanguageSwitcher(
        ServerRequestInterface $request,
        BackendUserAuthentication $backendUser,
        string $element,
    ): void {
        $translations = $this->historyObject->getTranslations($element);
        if ($translations === null) {
            return;
        }

        // The ancestry includes deleted pages, so a deleted page or a record on it resolves to its site
        $rootLine = $this->pageAncestryResolver
            ->resolve($translations['page'], (int)$backendUser->workspace, true)
            ->toLegacyRootLine();
        try {
            $site = $this->siteFinder->getSiteByPageId($translations['page'], $rootLine);
        } catch (SiteNotFoundException) {
            $site = $request->getAttribute('site');
        }

        $availableLanguages = $site->getAvailableLanguages($backendUser, false, $translations['page']);

        $translatedLanguages = [];
        $translatedElements = [];
        $deletedLanguageIds = [];
        $selectedLanguageId = null;
        foreach ($translations['elements'] as $translation) {
            $siteLanguage = $availableLanguages[$translation['language']] ?? null;
            if (!$siteLanguage instanceof SiteLanguage) {
                continue;
            }
            $translatedLanguages[] = $siteLanguage;
            $translatedElements[$siteLanguage->getLanguageId()] = $translation['element'];
            if ($translation['deleted']) {
                $deletedLanguageIds[$siteLanguage->getLanguageId()] = true;
            }
            if ($translation['element'] === $element) {
                $selectedLanguageId = $siteLanguage->getLanguageId();
            }
        }

        $deletedLabel = $this->getLanguageService()->sL('backend.show_rechis:languageSelector.deletedTranslation');
        $this->view->getDocHeaderComponent()->setLanguageSelector(
            $this->languageSelectorBuilder->buildForSiteLanguages(
                $translatedLanguages,
                $selectedLanguageId,
                fn(?int $languageId): string => (string)$this->uriBuilder->buildUriFromRoute('record_history', [
                    'element' => $translatedElements[$languageId],
                    'returnUrl' => $this->returnUrl,
                ]),
                false,
                static fn(SiteLanguage $siteLanguage): string => isset($deletedLanguageIds[$siteLanguage->getLanguageId()])
                    ? sprintf($deletedLabel, $siteLanguage->getTitle())
                    : $siteLanguage->getTitle(),
            )
        );
    }

    /**
     * Displays a diff over multiple fields including rollback links
     *
     * @param array $diff Difference array
     */
    protected function displayMultipleDiff(array $diff): void
    {
        $languageService = $this->getLanguageService();

        // Get all array keys needed
        /** @var string[] $arrayKeys */
        $arrayKeys = array_merge(
            array_keys($diff['newData']),
            array_keys($diff['insertsDeletes']),
            array_keys($diff['oldData']),
            array_keys($diff['moves'] ?? [])
        );
        $arrayKeys = array_unique($arrayKeys);
        if (!empty($arrayKeys)) {
            $lines = [];
            foreach ($arrayKeys as $key) {
                $singleLine = [];
                $elParts = explode(':', $key);
                // Turn around diff because it should be a "rollback preview"
                if ((int)($diff['insertsDeletes'][$key] ?? 0) === 1) {
                    // insert
                    $singleLine['insertDelete'] = 'delete';
                } elseif ((int)($diff['insertsDeletes'][$key] ?? 0) === -1) {
                    $singleLine['insertDelete'] = 'insert';
                }
                // Build up temporary diff array
                // turn around diff because it should be a "rollback preview"
                if ($diff['newData'][$key] ?? false) {
                    $tmpArr = [
                        'newRecord' => $diff['oldData'][$key],
                        'oldRecord' => $diff['newData'][$key],
                    ];

                    // show changes
                    if (!$this->showDiff) {
                        // Display field names instead of full diff
                        // Re-write field names with labels
                        /** @var string[] $tmpFieldList */
                        $tmpFieldList = array_keys($tmpArr['newRecord']);
                        foreach ($tmpFieldList as $fieldKey => $value) {
                            $itemLabel = '';
                            if ($this->tcaSchemaFactory->has($elParts[0]) && ($schema = $this->tcaSchemaFactory->get($elParts[0]))->hasField($value)) {
                                $itemLabel = $schema->getField($value)->getLabel();
                            }
                            $tmp = str_replace(':', '', $languageService->sL($itemLabel));
                            if ($tmp) {
                                $tmpFieldList[$fieldKey] = $tmp;
                            } else {
                                // remove fields if no label available
                                unset($tmpFieldList[$fieldKey]);
                            }
                        }
                        $singleLine['fieldNames'] = implode(',', $tmpFieldList);
                    } else {
                        // Display diff
                        $singleLine['differences'] = $this->renderDiff($tmpArr, $elParts[0], (int)$elParts[1], true);
                    }
                }
                if (isset($diff['moves'][$key])) {
                    // A move is undone as a whole, there is no field to show a difference for
                    $previousPageId = (int)($diff['moves'][$key]['pid'] ?? 0);
                    $currentRecord = BackendUtility::getRecord($elParts[0], $elParts[1], 'pid', '', false);
                    if ($currentRecord !== null && (int)$currentRecord['pid'] === $previousPageId) {
                        $singleLine['movedBackWithinPage'] = true;
                    } else {
                        $singleLine['movedBackToPage'] = $this->generatePageTitle($previousPageId);
                    }
                }
                $singleLine['rollbackFields'] = $key;
                $singleLine['title'] = $this->generateTitle($elParts[0], $elParts[1]);
                $singleLine['recordTable'] = $elParts[0];
                $singleLine['recordUid'] = $elParts[1];
                $lines[] = $singleLine;
            }
            $this->view->assign('multipleDiff', $lines);
        }
        $this->view->assign('showDifferences', true);
    }

    /**
     * Shows the full change log
     */
    protected function displayHistory(array $historyEntries): void
    {
        if ($historyEntries === []) {
            return;
        }
        $languageService = $this->getLanguageService();
        $lines = [];
        $beUserArray = BackendUtility::getUserNames('username,realName,usergroup,uid');

        // Traverse changeLog array:
        foreach ($historyEntries as $entry) {
            // Build up single line
            $singleLine = [];

            // Get user names. Only backend users can be resolved from be_users, a frontend user
            // must not be attributed to the backend user that happens to have the same uid.
            $userType = (string)($entry['usertype'] ?? '');
            if ($userType === RecordHistoryStore::USER_BACKEND) {
                $singleLine['backendUserUid'] = $entry['userid'];
                $singleLine['backendUserName'] = $beUserArray[$entry['userid']]['username'] ?? '';
                $singleLine['backendUserRealName'] = $beUserArray[$entry['userid']]['realName'] ?? '';
                // Executed by switch user
                if (!empty($entry['originaluserid'])) {
                    $singleLine['originalBackendUserUid'] = $entry['originaluserid'];
                    $singleLine['originalBackendUserName'] = $beUserArray[$entry['originaluserid']]['username'] ?? '';
                    $singleLine['originalBackendRealName'] = $beUserArray[$entry['originaluserid']]['realName'] ?? '';
                }
            } elseif ($userType === RecordHistoryStore::USER_FRONTEND) {
                $singleLine['frontendUserUid'] = (int)$entry['userid'];
            }

            // Is a change in a workspace?
            $singleLine['isChangedInWorkspace'] = (int)$entry['workspace'] > 0;

            // Diff link
            $singleLine['diffUrl'] = $this->buildUrl(['historyEntry' => $entry['uid']]);
            // Add time
            $singleLine['day'] = BackendUtility::date($entry['tstamp']);
            $singleLine['timestamp'] = DateTimeFactory::createFromTimestamp($entry['tstamp']);

            $singleLine['title'] = $this->generateTitle($entry['tablename'], (string)$entry['recuid']);
            $singleLine['recordTable'] = $entry['tablename'];
            $singleLine['recordUid'] = $entry['recuid'];

            $singleLine['elementUrl'] = $this->buildUrl(['element' => $entry['tablename'] . ':' . $entry['recuid']]);
            if ($this->groupByOperation) {
                $singleLine['operationScope'] = $this->historyObject->getScopeOfEvent($entry);
            }
            $singleLine['actiontype'] = $entry['actiontype'];
            $actionType = (int)$entry['actiontype'];
            if ($actionType === RecordHistoryStore::ACTION_MOVE) {
                // A move stores its payload under different keys than a modification and holds
                // fields that are not part of TCA, so it cannot go through renderDiff()
                $oldPageId = (int)($entry['history_data']['oldData']['pid'] ?? 0);
                $newPageId = (int)($entry['history_data']['newData']['pid'] ?? 0);
                if ($oldPageId !== $newPageId) {
                    $singleLine['movedFromPage'] = $this->generatePageTitle($oldPageId);
                    $singleLine['movedToPage'] = $this->generatePageTitle($newPageId);
                } else {
                    $singleLine['movedWithinPage'] = true;
                }
            }
            if ($actionType === RecordHistoryStore::ACTION_STAGECHANGE) {
                $singleLine['stageComment'] = trim((string)($entry['history_data']['comment'] ?? ''));
                $singleLine['previousStage'] = $this->getStageTitle((int)($entry['history_data']['current'] ?? 0));
                $singleLine['nextStage'] = $this->getStageTitle((int)($entry['history_data']['next'] ?? 0));
            }
            if ($actionType === RecordHistoryStore::ACTION_MODIFY || $actionType === RecordHistoryStore::ACTION_PUBLISH) {
                // show changes
                if (!$this->showDiff) {
                    // Display field names instead of full diff
                    // Re-write field names with labels
                    /** @var string[] $tmpFieldList */
                    $tmpFieldList = array_keys($entry['newRecord']);
                    foreach ($tmpFieldList as $key => $value) {
                        $itemLabel = '';
                        if ($this->tcaSchemaFactory->has($entry['tablename']) && ($schema = $this->tcaSchemaFactory->get($entry['tablename']))->hasField($value)) {
                            $itemLabel = $schema->getField($value)->getLabel();
                        }
                        $tmp = str_replace(':', '', $languageService->sL($itemLabel));
                        if ($tmp) {
                            $tmpFieldList[$key] = $tmp;
                        } else {
                            // remove fields if no label available
                            unset($tmpFieldList[$key]);
                        }
                    }
                    $singleLine['fieldNames'] = implode(',', $tmpFieldList);
                } else {
                    // Display diff
                    $singleLine['differences'] = $this->renderDiff($entry, $entry['tablename'], (int)$entry['recuid']);
                }
            }
            // put line together
            $lines[] = $singleLine;
        }
        if ($this->groupByOperation) {
            $lines = $this->groupLinesByOperation($lines);
        }
        $this->view->assign('history', $lines);
    }

    /**
     * Rolls back every change of one operation at once. The entries of an operation share the
     * scope of their correlation id, and they already carry everything a rollback needs, so the
     * regular rollback runs over the whole set instead of a single record.
     */
    protected function rollbackOperation(string $scope): void
    {
        $events = $this->historyObject->findEventsForScope($scope);
        if ($events === []) {
            return;
        }
        GeneralUtility::makeInstance(RecordHistoryRollback::class)->performRollback(
            'ALL',
            $this->historyObject->getDiff($events)
        );
    }

    /**
     * Puts the entries of one operation next to each other and marks the first of them, so the
     * view can introduce the group with a header. Entries written during the same DataHandler
     * run share the scope of their correlation id, but they are spread over the changelog
     * because it is sorted by time, and one operation writes all its entries in the same second.
     *
     * Entries without a scope cannot be attributed to an operation and stay on their own.
     */
    protected function groupLinesByOperation(array $lines): array
    {
        $groups = [];
        $ungrouped = 0;
        foreach ($lines as $line) {
            $scope = $line['operationScope'] ?? null;
            $groups[$scope !== null ? 'scope:' . $scope : 'single:' . $ungrouped++][] = $line;
        }

        $recordCounts = [];
        $result = [];
        foreach ($groups as $key => $group) {
            if (str_starts_with($key, 'scope:')) {
                $scope = substr($key, 6);
                $recordCounts[$scope] ??= $this->countRecordsInOperation($scope);
                $group[0]['operationStart'] = true;
                $group[0]['operationRecordCount'] = $recordCounts[$scope];
            }
            array_push($result, ...$group);
        }
        return $result;
    }

    /**
     * How many records the whole operation touched, which is more than the changelog of a single
     * record shows. Only records the user may see are counted.
     */
    protected function countRecordsInOperation(string $scope): int
    {
        $records = [];
        foreach ($this->historyObject->findEventsForScope($scope) as $event) {
            $records[$event['tablename'] . ':' . $event['recuid']] = true;
        }
        return count($records);
    }

    /**
     * Renders HTML table-rows with the comparison information of a sys_history entry record
     *
     * @param array $entry sys_history entry record.
     * @param string $table The table name
     * @param int $rollbackUid The UID of the record
     * @param bool $showRollbackLink Whether a rollback link should be shown for each changed field
     * @return array array of records
     */
    protected function renderDiff(array $entry, string $table, int $rollbackUid, bool $showRollbackLink = false): array
    {
        if (!$this->tcaSchemaFactory->has($table)) {
            return [];
        }
        $lines = [];
        if (is_array($entry['newRecord'] ?? null)) {
            $fieldsToDisplay = array_keys($entry['newRecord']);
            $languageService = $this->getLanguageService();
            $schema = $this->tcaSchemaFactory->get($table);
            foreach ($fieldsToDisplay as $fN) {
                if (!$schema->hasField($fN)) {
                    continue;
                }
                $fieldInformation = $schema->getField($fN);
                if (!$fieldInformation->isType(TableColumnType::PASSTHROUGH)) {
                    if ($fieldInformation->isType(TableColumnType::FLEX)) {
                        $colConfig = $fieldInformation->getConfiguration();
                        $old = $this->flexFormValueFormatter->format($table, $fN, ($entry['oldRecord'][$fN] ?? ''), $rollbackUid, $colConfig);
                        $new = $this->flexFormValueFormatter->format($table, $fN, ($entry['newRecord'][$fN] ?? ''), $rollbackUid, $colConfig);
                        $diffResult = $this->diffUtility->diff(strip_tags($old), strip_tags($new), DiffGranularity::CHARACTER);
                    } elseif (!empty($fieldInformation->getConfiguration()['MM'])) {
                        $old = $this->resolveRelationTitles($table, $fieldInformation, (string)($entry['oldRecord'][$fN] ?? ''));
                        $new = $this->resolveRelationTitles($table, $fieldInformation, (string)($entry['newRecord'][$fN] ?? ''));
                        $diffResult = $this->diffUtility->diff($old, $new);
                    } else {
                        $old = (string)BackendUtility::getProcessedValue($table, $fN, ($entry['oldRecord'][$fN] ?? ''), 0, true, false, $rollbackUid);
                        $new = (string)BackendUtility::getProcessedValue($table, $fN, ($entry['newRecord'][$fN] ?? ''), 0, true, false, $rollbackUid);
                        $diffResult = $this->diffUtility->diff(strip_tags($old), strip_tags($new));
                    }
                    $rollbackFields = '';
                    if ($rollbackUid && $showRollbackLink) {
                        $rollbackFields = $table . ':' . $rollbackUid . ':' . $fN;
                    }
                    $lines[] = [
                        'title' => $languageService->sL($fieldInformation->getLabel()),
                        'rollbackFields' => $rollbackFields,
                        'result' => str_replace('\n', PHP_EOL, str_replace('\r\n', '\n', $diffResult)),
                    ];
                }
            }
        }
        return $lines;
    }

    /**
     * The history stores MM relations as a uid list, so the titles must be resolved from that
     * list and not from the MM table, which only knows the current relations.
     */
    private function resolveRelationTitles(string $table, FieldTypeInterface $field, string $uidList): string
    {
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);
        $relationHandler->initializeForField($table, $field, 0, $uidList);
        $relationHandler->getFromDB();
        $titles = [];
        foreach ($relationHandler->getResolvedItemArray() as $item) {
            $titles[] = BackendUtility::getRecordTitle($item['table'], $item['record']);
        }
        return implode(', ', $titles);
    }

    /**
     * Generates the URL for a link to the current page
     */
    protected function buildUrl(array $overrideParameters = []): string
    {
        $params = [];

        // Setting default values based on GET parameters:
        $elementString = $this->historyObject->getElementString();
        if ($elementString !== '') {
            $params['element'] = $elementString;
        }
        $params['historyEntry'] = $this->historyObject->getLastHistoryEntryNumber();

        if (!empty($this->returnUrl)) {
            $params['returnUrl'] = $this->returnUrl;
        }

        // Merging overriding values:
        $params = array_merge($params, $overrideParameters);

        // Make the link:
        return (string)$this->uriBuilder->buildUriFromRoute('record_history', $params);
    }

    /**
     * Generates the title and puts the record title behind
     */
    protected function generateTitle(string $table, string $uid): string
    {
        if ($this->tcaSchemaFactory->get($table)->hasCapability(TcaSchemaCapability::Label)) {
            $record = $this->getRecord($table, (int)$uid) ?? [];
            return BackendUtility::getRecordTitle($table, $record);
        }
        return '';
    }

    /**
     * Renders a page reference of a move as title plus uid, so a page that has been deleted
     * in the meantime is still identifiable.
     */
    protected function generatePageTitle(int $pageId): string
    {
        $title = $pageId > 0 ? $this->generateTitle('pages', (string)$pageId) : '';
        return $title !== '' ? $title . ' [' . $pageId . ']' : '[' . $pageId . ']';
    }

    /**
     * Gets a database record (cached).
     */
    protected function getRecord(string $table, int $uid): ?array
    {
        if (!isset($this->recordCache[$table][$uid])) {
            $this->recordCache[$table][$uid] = BackendUtility::getRecord($table, $uid, '*', '', false);
        }
        return $this->recordCache[$table][$uid];
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    protected function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    /**
     * Get the editlock value from page of a history element
     */
    protected function getEditLockFromElement(string $tableName, int $elementUid): bool
    {
        // If the user is admin, then he may always edit the page.
        if ($this->getBackendUser()->isAdmin()) {
            return false;
        }

        $schema = $this->tcaSchemaFactory->get($tableName);

        // Early return if $elementUid is zero
        if ($elementUid === 0) {
            return !$schema->getCapability(TcaSchemaCapability::RestrictionRootLevel)->shallIgnoreRootLevelRestriction();
        }

        $record = BackendUtility::getRecord($tableName, $elementUid, '*', '', false);
        // we need the parent page record for the editlock info if element isn't a page
        if ($tableName !== 'pages') {
            $pageId = $record['pid'];
            $record = BackendUtility::getRecord('pages', $pageId, '*', '', false);
        }

        return $schema->hasCapability(TcaSchemaCapability::EditLock)
            && ($record[$schema->getCapability(TcaSchemaCapability::EditLock)->getFieldName()] ?? false);
    }

    private function getStageTitle(int $stageId): string
    {
        $label = match ($stageId) {
            StagesService::STAGE_EDIT_ID => 'workspaces.mod:stage_editing',
            StagesService::STAGE_PUBLISH_ID => 'workspaces.mod:stage_ready_to_publish',
            StagesService::STAGE_PUBLISH_EXECUTE_ID => 'workspaces.mod:stage_publish',
            default => '',
        };
        if ($label !== '') {
            return $this->getLanguageService()->sL($label);
        }
        return (string)(BackendUtility::getRecord('sys_workspace_stage', $stageId, 'title')['title'] ?? '#' . $stageId);
    }
}
