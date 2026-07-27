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

namespace TYPO3\CMS\Extensionmanager\Controller;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Template\Enum\ModuleLayout;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Information\Typo3Information;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Pagination\SimplePagination;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Extensionmanager\Domain\ExtensionCatalogueInterface;
use TYPO3\CMS\Extensionmanager\Enum\UnrecognizedExtensionFolderReason;
use TYPO3\CMS\Extensionmanager\Pagination\ExtensionListPaginator;
use TYPO3\CMS\Extensionmanager\Remote\ApiRequestFailedException;
use TYPO3\CMS\Extensionmanager\Remote\UnsupportedVersionConstraintException;
use TYPO3\CMS\Extensionmanager\Service\UnrecognizedExtensionFolderFinder;
use TYPO3\CMS\Extensionmanager\Utility\ListUtility;

/**
 * Controller for extension listings: local extensions, TER, various detail views.
 * indexAction() is the default list overview Main module -> Extensions.
 *
 * @internal This class is a specific controller implementation and is not considered part of the Public TYPO3 API.
 */
class ListController extends AbstractController
{
    public function __construct(
        protected readonly PageRenderer $pageRenderer,
        protected readonly ExtensionCatalogueInterface $extensionCatalogue,
        protected readonly ListUtility $listUtility,
        protected readonly IconFactory $iconFactory,
        protected readonly ExtensionConfiguration $extensionConfiguration,
        protected readonly PackageManager $packageManager,
        protected readonly UnrecognizedExtensionFolderFinder $unrecognizedExtensionFolderFinder,
    ) {}

    /**
     * Add general things needed for all actions.
     */
    protected function initializeAction(): void
    {
        $this->settings['offlineMode'] = (bool)$this->extensionConfiguration->get('extensionmanager', 'offlineMode');
    }

    /**
     * List extensions present in the system.
     */
    protected function indexAction(): ResponseInterface
    {
        $moduleData = $this->request->getAttribute('moduleData');
        if ($this->request->hasArgument('filter')
            && is_string($this->request->getArgument('filter'))
        ) {
            $filter = $this->request->getArgument('filter');
            $moduleData->set('filter', $filter);
            $this->getBackendUserAuthentication()->pushModuleData($moduleData->getModuleIdentifier(), $moduleData->toArray());
        } else {
            $filter = (string)$moduleData->get('filter');
        }
        $this->addComposerModeNotification();
        $isComposerMode = Environment::isComposerMode();
        $availableAndInstalledExtensions = $this->enrichExtensionsWithViewInformation(
            $this->listUtility->getAvailableAndInstalledExtensionsWithAdditionalInformation($filter),
            $isComposerMode
        );
        ksort($availableAndInstalledExtensions);
        $unrecognizedExtensionFolders = array_map(
            static fn(UnrecognizedExtensionFolderReason $reason): string => $reason->getLabelKey(),
            $this->unrecognizedExtensionFolderFinder->find()
        );
        $view = $this->initializeModuleTemplate($this->request);
        $view = $this->registerDocHeaderButtons($view);
        $view->assignMultiple([
            'extensions' => $availableAndInstalledExtensions,
            'isComposerMode' => $isComposerMode,
            'typeFilter' => $filter ?: 'All',
            'unrecognizedExtensionFolders' => $unrecognizedExtensionFolders,
            'unrecognizedExtensionFoldersDocumentationLink' => Typo3Information::getDocsLink('changelog:breaking-108310-1732545123'),
            'extensionsPath' => Environment::getExtensionsPath(),
            // Sort extension by update state. This is only automatically set for non-composer
            // mode and only takes effect if at least one extension can be updated.
            'sortByUpdate' => $this->extensionsWithUpdate($availableAndInstalledExtensions) !== [] && !$isComposerMode,
        ]);
        return $view->renderResponse('List/Index');
    }

    /**
     * Show extensions from TER, either all extensions or depending on a search param.
     */
    protected function terAction(string $search = '', int $currentPage = 1): ResponseInterface
    {
        $this->addComposerModeNotification();
        $search = trim($search);
        $tableId = $search !== '' ? 'terSearchTable' : 'terTable';
        try {
            if ($search !== '') {
                $paginator = new ExtensionListPaginator(
                    fn(int $offset, int $limit): array => $this->extensionCatalogue->findByTitleOrAuthorNameOrExtensionKey($search, $offset, $limit),
                    $this->extensionCatalogue->countByTitleOrAuthorNameOrExtensionKey($search),
                    $currentPage
                );
            } else {
                $paginator = new ExtensionListPaginator(
                    fn(int $offset, int $limit): array => $this->extensionCatalogue->findAll($offset, $limit),
                    $this->extensionCatalogue->countAll(),
                    $currentPage
                );
            }
        } catch (ApiRequestFailedException|UnsupportedVersionConstraintException $e) {
            $this->addRemoteUnavailableMessage($e);
            $paginator = new ExtensionListPaginator(static fn(): array => [], 0);
        }
        $pagination = new SimplePagination($paginator);
        $availableAndInstalledExtensions = $this->listUtility->getAvailableAndInstalledExtensions($this->listUtility->getAvailableExtensions());
        $view = $this->initializeModuleTemplate($this->request);
        $view = $this->registerDocHeaderButtons($view);
        $view->assignMultiple([
            'extensions' => $paginator->getPaginatedItems(),
            'paginator' => $paginator,
            'pagination' => $pagination,
            'search' => $search,
            'availableAndInstalled' => $availableAndInstalledExtensions,
            'actionName' => 'ter',
            'tableId' => $tableId,
        ]);
        return $view->renderResponse('List/Ter');
    }

    /**
     * List available distributions.
     */
    protected function distributionsAction(bool $showUnsuitableDistributions = false): ResponseInterface
    {
        $this->pageRenderer->loadJavaScriptModule('@typo3/extensionmanager/distribution-image.js');
        $this->addComposerModeNotification();
        $importExportInstalled = ExtensionManagementUtility::isLoaded('impexp');
        $view = $this->initializeModuleTemplate($this->request);
        $view->setLayout(ModuleLayout::NORMAL);
        if ($importExportInstalled) {
            try {
                $officialDistributions = $this->extensionCatalogue->findAllOfficialDistributions($showUnsuitableDistributions);
                $communityDistributions = $this->extensionCatalogue->findAllCommunityDistributions($showUnsuitableDistributions);
            } catch (ApiRequestFailedException|UnsupportedVersionConstraintException $e) {
                $this->addRemoteUnavailableMessage($e);
                $officialDistributions = $communityDistributions = [];
            }
            $view->assign('officialDistributions', $officialDistributions);
            $view->assign('communityDistributions', $communityDistributions);
        }
        $view->assign('enableDistributionsView', $importExportInstalled);
        $view->assign('showUnsuitableDistributions', $showUnsuitableDistributions);
        if (!$importExportInstalled) {
            $view->assign('impexpCheckUrl', $this->uriBuilder->reset()->setFormat('json')->uriFor(
                'checkExtensionDependencies',
                ['extensionKey' => 'impexp'],
                'Action'
            ));
            $view->assign('impexpToggleUrl', $this->uriBuilder->reset()->setFormat('json')->uriFor(
                'toggleExtensionInstallationState',
                ['extensionKey' => 'impexp'],
                'Action'
            ));
        }
        return $view->renderResponse('List/Distributions');
    }

    /**
     * Show all versions of a specific extension.
     */
    protected function showAllVersionsAction(string $extensionKey): ResponseInterface
    {
        try {
            $currentVersion = $this->extensionCatalogue->findOneByCurrentVersionByExtensionKey($extensionKey);
            $extensions = $this->extensionCatalogue->findByExtensionKeyOrderedByVersion($extensionKey);
        } catch (ApiRequestFailedException|UnsupportedVersionConstraintException $e) {
            $this->addRemoteUnavailableMessage($e);
            $currentVersion = null;
            $extensions = [];
        }
        $view = $this->initializeModuleTemplate($this->request);
        $view = $this->registerDocHeaderButtons($view);
        $view->assignMultiple([
            'extensionKey' => $extensionKey,
            'currentVersion' => $currentVersion,
            'extensions' => $extensions,
        ]);
        return $view->renderResponse('List/ShowAllVersions');
    }

    /**
     * Registers doc-header icons and drop-down.
     */
    protected function registerDocHeaderButtons(ModuleTemplate $view): ModuleTemplate
    {
        if (Environment::isComposerMode() || ($this->settings['offlineMode'] ?? false)) {
            return $view;
        }
        if ($this->actionMethodName === 'showAllVersionsAction') {
            $action = $this->request->hasArgument('returnTo') ? $this->request->getArgument('returnTo') : 'ter';
            $uri = $this->uriBuilder->reset()->uriFor(in_array($action, ['index', 'ter'], true) ? $action : 'ter', [], 'List');
            $title = $this->translate('extConfTemplate.backToList');
            $icon = $this->iconFactory->getIcon('actions-view-go-back', IconSize::SMALL);
            $classes = '';
        } else {
            $uri = $this->uriBuilder->reset()->uriFor('form', [], 'UploadExtensionFile');
            $title = $this->translate('extensionList.uploadExtension');
            $icon = $this->iconFactory->getIcon('actions-edit-upload', IconSize::SMALL);
            $classes = 't3js-upload';
        }
        $button = $this->componentFactory->createLinkButton()
            ->setHref($uri)
            ->setTitle($title)
            ->setShowLabelText(true)
            ->setClasses($classes)
            ->setIcon($icon);
        $view->addButtonToButtonBar($button);
        return $view;
    }

    protected function addRemoteUnavailableMessage(ApiRequestFailedException|UnsupportedVersionConstraintException $exception): void
    {
        $this->addFlashMessage(
            $exception->getMessage(),
            $this->translate('extensionList.remoteUnavailable.title'),
            ContextualFeedbackSeverity::ERROR
        );
    }

    /**
     * Add an information about composer mode.
     */
    protected function addComposerModeNotification(): void
    {
        if (Environment::isComposerMode()) {
            $this->addFlashMessage(
                LocalizationUtility::translate(
                    'composerStrictMode.message',
                    'extensionmanager'
                ) ?? '',
                LocalizationUtility::translate(
                    'composerMode.title',
                    'extensionmanager'
                ) ?? '',
                ContextualFeedbackSeverity::INFO
            );
        }
    }

    protected function enrichExtensionsWithViewInformation(array $availableAndInstalledExtensions, bool $isComposerMode): array
    {
        $isOfflineMode = (bool)($this->settings['offlineMode'] ?? false);
        foreach ($availableAndInstalledExtensions as &$extension) {
            $extension['updateIsBlocked'] = $isComposerMode || $isOfflineMode || ($extension['excludeFromUpdates'] ?? false);
            $extension['sortUpdate'] = 2;
            if ($extension['updateAvailable'] ?? false) {
                $extension['sortUpdate'] = (int)$extension['updateIsBlocked'];
            }
            if (!$isComposerMode && !$this->packageManager->getPackage($extension['key'])->isProtected()) {
                $extension['checkUrl'] = $this->uriBuilder->reset()->setFormat('json')->uriFor(
                    'checkExtensionDependencies',
                    ['extensionKey' => $extension['key']],
                    'Action'
                );
                $extension['toggleUrl'] = $this->uriBuilder->reset()->setFormat('json')->uriFor(
                    'toggleExtensionInstallationState',
                    ['extensionKey' => $extension['key']],
                    'Action'
                );
                $extension['toggleLabel'] = $this->translate(
                    'extensionList.' . (($extension['installed'] ?? false) ? 'deactivate' : 'activate')
                );
            }
        }
        return $availableAndInstalledExtensions;
    }

    protected function extensionsWithUpdate(array $availableAndInstalledExtensions): array
    {
        return array_filter($availableAndInstalledExtensions, static function ($extension) {
            return $extension['updateAvailable'] ?? false;
        });
    }

    protected function getBackendUserAuthentication(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
