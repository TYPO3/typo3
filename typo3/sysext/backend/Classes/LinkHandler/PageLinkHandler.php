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

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Controller\AbstractLinkBrowserController;
use TYPO3\CMS\Backend\LinkHandler\Event\ModifyLinkableRecordsOfPageEvent;
use TYPO3\CMS\Backend\Tree\View\LinkParameterProviderInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\DataHandling\PageDoktypeRegistry;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Link to a page record.
 *
 * Records of link handlers configured with "displayIn = page", for example content elements,
 * are listed below the selected page and can be linked from this tab as well.
 *
 * @internal This class is a specific LinkHandler implementation and is not part of the TYPO3's Core API.
 */
#[Autoconfigure(public: true, shared: false)]
class PageLinkHandler extends AbstractLinkHandler implements LinkHandlerInterface, LinkParameterProviderInterface
{
    /**
     * @var int
     */
    protected $expandPage = 0;

    /**
     * Parts of the current link
     *
     * @var array
     */
    protected $linkParts = [];

    protected string $identifier = '';

    /**
     * The linked record, if the current link is handled by a link handler displayed in this tab
     *
     * @var array{identifier: string, table: string, uid: int, pid: int, handler: LinkHandlerInterface}|null
     */
    protected ?array $linkedRecord = null;

    public function __construct(
        protected readonly PageDoktypeRegistry $pageDoktypeRegistry,
        protected readonly TcaSchemaFactory $tcaSchemaFactory,
        protected readonly ConnectionPool $connectionPool,
        protected readonly EventDispatcherInterface $eventDispatcher,
        protected readonly LinkService $linkService,
    ) {
        parent::__construct();
    }

    public function initialize(AbstractLinkBrowserController $linkBrowser, $identifier, array $configuration)
    {
        parent::initialize($linkBrowser, $identifier, $configuration);
        $this->identifier = (string)$identifier;
    }

    /**
     * Checks if this is the handler for the given link
     *
     * The handler may store this information locally for later usage.
     *
     * @param array $linkParts Link parts as returned from TypoLinkCodecService
     *
     * @return bool
     */
    public function canHandleLink(array $linkParts)
    {
        if (empty($linkParts['url'] ?? '')) {
            return false;
        }
        if (isset($linkParts['url']['identifier'])) {
            return $this->canHandleRecordLink($linkParts);
        }
        $data = $linkParts['url'];
        // Resolve "current" to the actual page ID from the link browser context
        if (($data['pageuid'] ?? '') === 'current') {
            $currentPageId = (int)($this->linkBrowser->getParameters()['pid'] ?? 0);
            if ($currentPageId > 0) {
                $linkParts['url']['pageuid'] = $currentPageId;
                $data = $linkParts['url'];
            }
        }
        // Check if the page still exists
        if ((int)($data['pageuid'] ?? 0) > 0) {
            $pageRow = BackendUtility::getRecordWSOL('pages', $data['pageuid']);
            if (!$pageRow) {
                return false;
            }
        } else {
            return false;
        }

        $this->linkParts = $linkParts;
        return true;
    }

    /**
     * Links of a link handler displayed in this tab are edited here: the page of the
     * linked record is expanded and the record is selected.
     */
    protected function canHandleRecordLink(array $linkParts): bool
    {
        $identifier = (string)$linkParts['url']['identifier'];
        $linkHandler = $this->linkBrowser->getLinkHandlersDisplayedIn($this->identifier)[$identifier] ?? null;
        $table = (string)($linkHandler['configuration']['table'] ?? '');
        if ($linkHandler === null || $table === '' || !$linkHandler['handlerInstance']->canHandleLink($linkParts)) {
            return false;
        }
        $uid = (int)($linkParts['url']['uid'] ?? 0);
        $record = BackendUtility::getRecordWSOL($table, $uid, 'uid,pid');
        $this->linkedRecord = [
            'identifier' => $identifier,
            'table' => $table,
            'uid' => $uid,
            'pid' => (int)($record['pid'] ?? 0),
            'handler' => $linkHandler['handlerInstance'],
        ];
        $this->linkParts = $linkParts;
        return true;
    }

    /**
     * Format the current link for HTML output
     *
     * @return string
     */
    public function formatCurrentUrl()
    {
        if ($this->linkedRecord !== null) {
            return $this->linkedRecord['handler']->formatCurrentUrl();
        }
        $lang = $this->getLanguageService();

        $id = (int)$this->linkParts['url']['pageuid'];

        $idInfo = 'ID: ' . $id . (!empty($this->linkParts['url']['fragment']) ? ', #' . $this->linkParts['url']['fragment'] : '');

        $permsClause = $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW);
        $pageRecord = BackendUtility::readPageAccess($id, $permsClause);
        if ($pageRecord === false) {
            return $lang->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:page') . ' ' . $idInfo;
        }

        $pageTitle = $pageRecord['title'] ?? '';
        return $lang->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:page')
            . ($pageTitle ? ' \'' . BackendUtility::cropToTitleLength($pageTitle) . '\'' : '')
            . ' (' . $idInfo . ')';
    }

    /**
     * Render the link handler
     */
    public function render(ServerRequestInterface $request): string
    {
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/page-link-handler.js');
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/tree/page-browser.js');
        $this->getBackendUser()->initializeWebmountsForElementBrowser();

        $this->expandPage = isset($request->getQueryParams()['expandPage']) ? (int)$request->getQueryParams()['expandPage'] : 0;

        $this->view->assign('initialNavigationWidth', $this->getBackendUser()->uc['selector']['navigation']['width'] ?? 250);
        $this->view->assign('treeActions', ['link']);
        $this->assignExpandedPage($this->expandPage, $request);
        return $this->view->render('LinkBrowser/Page');
    }

    /**
     * Adds the expanded page to the view, so it can be linked.
     */
    protected function assignExpandedPage(int $pageId, ServerRequestInterface $request): void
    {
        // Editing a link with a fragment expands the linked page, so its anchor is shown in context
        if (!$pageId && isset($this->linkParts['url']['fragment'])) {
            $pageId = (int)($this->linkParts['url']['pageuid'] ?? 0);
        }
        // Editing a link to a record displayed in this tab expands the page of the record
        if (!$pageId && $this->linkedRecord !== null) {
            $pageId = $this->linkedRecord['pid'];
        }
        $this->view->assign('expandedPage', $pageId ?: $this->linkParts['url']['pageuid'] ?? 0);
        if (!$pageId || !$this->getBackendUser()->isInWebMount($pageId)) {
            return;
        }
        $activePageRecord = BackendUtility::getRecordWSOL('pages', $pageId);
        if (!is_array($activePageRecord)) {
            return;
        }
        $this->view->assign('expandActivePage', true);
        $this->view->assign('activePage', $activePageRecord);
        $this->view->assign('activePageTitle', BackendUtility::getRecordTitle('pages', $activePageRecord, true));
        $this->view->assign('activePageIcon', $this->iconFactory->getIconForRecord('pages', $activePageRecord, IconSize::SMALL)->render());
        if ($this->isPageLinkable($activePageRecord)) {
            $this->view->assign('activePageLink', $this->linkService->asString(['type' => LinkService::TYPE_PAGE, 'pageuid' => $pageId]));
        }
        $this->view->assign('linkableRecords', $this->getLinkableRecords($activePageRecord, $request));
    }

    /**
     * Lists the records of the given page for every link handler displayed in this tab.
     *
     * @return list<array{label: string, groups: list<array{label: string, items: list<array<string, mixed>>}>}>
     */
    protected function getLinkableRecords(array $pageRecord, ServerRequestInterface $request): array
    {
        $backendUser = $this->getBackendUser();
        $linkableRecords = [];
        foreach ($this->linkBrowser->getLinkHandlersDisplayedIn($this->identifier) as $identifier => $linkHandler) {
            $table = (string)($linkHandler['configuration']['table'] ?? '');
            if ($table === '' || !$this->tcaSchemaFactory->has($table) || !$backendUser->check('tables_select', $table)) {
                continue;
            }
            $event = $this->eventDispatcher->dispatch(new ModifyLinkableRecordsOfPageEvent(
                $identifier,
                $table,
                $pageRecord,
                [['label' => '', 'records' => $this->getRecordsOfPage($table, $pageRecord)]],
                $request,
            ));
            $groups = [];
            foreach ($event->getGroups() as $group) {
                $items = [];
                foreach ($group['records'] as $record) {
                    $items[] = $this->buildLinkableRecordItem($identifier, $table, $record);
                }
                if ($items !== []) {
                    $groups[] = ['label' => (string)($group['label'] ?? ''), 'items' => $items];
                }
            }
            if ($groups !== []) {
                $linkableRecords[] = ['label' => $linkHandler['label'], 'groups' => $groups];
            }
        }
        return $linkableRecords;
    }

    /**
     * Fetches the records of the table stored on the page, in the language of the page and
     * for all languages, overlaid with the current workspace and sorted as configured in TCA.
     *
     * @return list<array<string, mixed>>
     */
    protected function getRecordsOfPage(string $table, array $pageRecord): array
    {
        $schema = $this->tcaSchemaFactory->get($table);
        $workspaceId = $this->getBackendUser()->workspace;
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($workspaceId));
        $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter((int)$pageRecord['uid'], Connection::PARAM_INT)));
        if ($schema->isLanguageAware()) {
            $languageField = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                $languageField,
                $queryBuilder->createNamedParameter([(int)($pageRecord['sys_language_uid'] ?? 0), LanguageMarker::ALL_LANGUAGES], Connection::PARAM_INT_ARRAY)
            ));
        }
        if ($schema->hasCapability(TcaSchemaCapability::SortByField)) {
            $queryBuilder->orderBy($schema->getCapability(TcaSchemaCapability::SortByField)->getFieldName());
        } elseif ($schema->hasCapability(TcaSchemaCapability::DefaultSorting)) {
            foreach (QueryHelper::parseOrderBy((string)$schema->getCapability(TcaSchemaCapability::DefaultSorting)->getValue()) as [$fieldName, $order]) {
                $queryBuilder->addOrderBy($fieldName, $order);
            }
        }
        $records = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $record) {
            BackendUtility::workspaceOL($table, $record, $workspaceId, true);
            if (is_array($record)) {
                $records[] = $record;
            }
        }
        return $records;
    }

    protected function buildLinkableRecordItem(string $identifier, string $table, array $record): array
    {
        // Always link the live version of the record
        $uid = (int)(($record['t3ver_oid'] ?? 0) ?: $record['uid']);
        return [
            'uid' => $uid,
            'url' => $this->linkService->asString(['type' => LinkService::TYPE_RECORD, 'identifier' => $identifier, 'uid' => $uid]),
            'isSelected' => $this->linkedRecord !== null
                && $this->linkedRecord['identifier'] === $identifier
                && $this->linkedRecord['uid'] === $uid,
            'icon' => $this->iconFactory->getIconForRecord($table, $record, IconSize::SMALL)->render(),
            'title' => BackendUtility::getRecordTitle($table, $record, true),
        ];
    }

    /**
     * @return string[] Array of body-tag attributes
     */
    public function getBodyTagAttributes()
    {
        if ($this->linkedRecord !== null) {
            // The link handler of the record knows its link best, e.g. including a fragment
            $currentLink = $this->linkedRecord['handler']->getBodyTagAttributes()['data-linkbrowser-current-link'] ?? null;
            return $currentLink === null ? [] : ['data-linkbrowser-current-link' => $currentLink];
        }
        if (count($this->linkParts) === 0 || empty($this->linkParts['url']['pageuid'])) {
            return [];
        }
        return [
            'data-linkbrowser-current-link' => $this->linkService->asString([
                'type' => LinkService::TYPE_PAGE,
                'pageuid' => (int)$this->linkParts['url']['pageuid'],
                'fragment' => $this->linkParts['url']['fragment'] ?? '',
            ]),
        ];
    }

    /**
     * @param array $values Array of values to include into the parameters or which might influence the parameters
     * @return array Array of parameters which have to be added to URLs
     */
    public function getUrlParameters(array $values): array
    {
        $parameters = [
            'expandPage' => isset($values['pid']) ? (int)$values['pid'] : $this->expandPage,
        ];
        return array_merge($this->linkBrowser->getUrlParameters($values), $parameters);
    }

    /**
     * @param string[] $fieldDefinitions Array of link attribute field definitions
     * @return string[]
     */
    public function modifyLinkAttributes(array $fieldDefinitions)
    {
        $configuration = $this->linkBrowser->getConfiguration();
        // Depending on where the configuration is set it can be 'pageIdSelector' (CKEditor yaml) or 'pageIdSelector.' (TSconfig)
        if (!empty($configuration['pageIdSelector']['enabled']) || !empty($configuration['pageIdSelector.']['enabled'])) {
            $this->linkAttributes[] = 'pageIdSelector';
            $fieldDefinitions['pageIdSelector'] = '
				<form><div class="row mt-3">
					<label class="col-3 col-form-label">
						' . htmlspecialchars($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:page_id')) . '
						</label>
					<div class="col-2">
						<input type="number" size="6" name="luid" id="luid" class="form-control" />
					</div>
					<div class="col-7">
						<input class="btn btn-default t3js-pageLink" type="submit" value="' . htmlspecialchars($this->getLanguageService()->sL('LLL:EXT:backend/Resources/Private/Language/locallang_browse_links.xlf:setLink')) . '" />
					</div>
				</div></form>';
        }
        return $fieldDefinitions;
    }

    protected function isPageLinkable(array $page): bool
    {
        return $this->pageDoktypeRegistry->isPageViewable(
            (int)$page['doktype'],
            (int)$page['uid']
        );
    }
}
