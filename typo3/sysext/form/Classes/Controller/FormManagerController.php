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

namespace TYPO3\CMS\Form\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Charset\CharsetConverter;
use TYPO3\CMS\Core\Http\AllowedMethodsTrait;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Pagination\ArrayPaginator;
use TYPO3\CMS\Core\Pagination\SimplePagination;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Mvc\View\JsonView;
use TYPO3\CMS\Form\Domain\DTO\FormConfiguration\FormManagerConfiguration;
use TYPO3\CMS\Form\Domain\DTO\FormMetadata;
use TYPO3\CMS\Form\Domain\DTO\SearchCriteria;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Event\BeforeFormIsCreatedEvent;
use TYPO3\CMS\Form\Event\BeforeFormIsDeletedEvent;
use TYPO3\CMS\Form\Event\BeforeFormIsDuplicatedEvent;
use TYPO3\CMS\Form\Exception as FormException;
use TYPO3\CMS\Form\Mvc\Configuration\ConfigurationManagerInterface as ExtFormConfigurationManagerInterface;
use TYPO3\CMS\Form\Mvc\Configuration\YamlSource;
use TYPO3\CMS\Form\Mvc\Persistence\Exception\PersistenceManagerException;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManagerInterface;
use TYPO3\CMS\Form\Service\DatabaseService;
use TYPO3\CMS\Form\Service\TranslationService;

/**
 * The form manager controller
 *
 * Scope: backend
 * @internal
 */
class FormManagerController extends ActionController
{
    use AllowedMethodsTrait;

    protected const JS_MODULE_NAMES = ['app', 'viewModel'];
    protected const PAGINATION_MAX = 20;

    public function __construct(
        protected readonly ModuleTemplateFactory $moduleTemplateFactory,
        protected readonly PageRenderer $pageRenderer,
        protected readonly IconFactory $iconFactory,
        protected readonly DatabaseService $databaseService,
        protected readonly FormPersistenceManagerInterface $formPersistenceManager,
        protected readonly ExtFormConfigurationManagerInterface $extFormConfigurationManager,
        protected readonly TranslationService $translationService,
        protected readonly CharsetConverter $charsetConverter,
        protected readonly UriBuilder $coreUriBuilder,
        protected readonly YamlSource $yamlSource,
        protected readonly ComponentFactory $componentFactory,
    ) {}

    /**
     * Display the Form Manager. The main showing available forms.
     */
    protected function indexAction(int $page = 1, string $searchTerm = '', string $orderField = '', ?string $orderDirection = null, string $storageFilter = ''): ResponseInterface
    {
        if ($this->request->getMethod() === 'POST') {
            return $this->redirect('index', null, null, array_filter([
                'searchTerm' => trim($searchTerm),
                'storageFilter' => $storageFilter,
                'orderField' => $orderField,
                'orderDirection' => (string)$orderDirection,
            ], static fn(string $value): bool => $value !== ''));
        }
        $formSettings = $this->getFormSettings();
        $formManagerConfiguration = FormManagerConfiguration::fromArray($formSettings['formManager']);
        $hasForms = $this->formPersistenceManager->hasForms([]);
        $searchCriteria = new SearchCriteria(searchTerm: trim($searchTerm), orderField: $orderField, orderDirection: $orderDirection);
        $returnUrl = $this->request->getAttribute('normalizedParams')->getRequestUri();
        $forms = $hasForms ? $this->getAvailableFormDefinitions($formSettings, $searchCriteria, $returnUrl) : [];
        $storageFilterOptions = [];
        if ($hasForms) {
            $storageFilterOptions = $this->getStorageFilterOptions(
                $searchCriteria->searchTerm === '' ? $forms : $this->formPersistenceManager->listForms($formSettings, new SearchCriteria())
            );
        }
        if (count($storageFilterOptions) < 2 || !isset($storageFilterOptions[$storageFilter])) {
            $storageFilter = '';
        }
        $forms = $this->filterFormsByStorage($forms, $storageFilter);
        $arrayPaginator = new ArrayPaginator($forms, $page, self::PAGINATION_MAX);
        $pagination = new SimplePagination($arrayPaginator);
        $moduleTemplate = $this->initializeModuleTemplate($this->request, $page, $searchTerm, $storageFilter);
        $formManagerAppInitialData = $this->getFormManagerAppInitialData($formManagerConfiguration);
        $moduleTemplate->assignMultiple([
            'paginator' => $arrayPaginator,
            'pagination' => $pagination,
            'searchTerm' => $searchTerm,
            'storageFilter' => $storageFilter,
            'storageFilterOptions' => count($storageFilterOptions) > 1 ? $storageFilterOptions : [],
            'orderField' => $searchCriteria->orderField,
            'orderDirection' => $searchCriteria->orderDirection,
            'hasForms' => $hasForms,
            'stylesheets' => $formManagerConfiguration->stylesheets,
            'formManagerAppInitialData' => json_encode($formManagerAppInitialData),
        ]);
        $javaScriptModules = array_map(
            static fn(string $name) => JavaScriptModuleInstruction::create($name),
            array_filter(
                $formManagerConfiguration->dynamicJavaScriptModules,
                fn(string $name) => in_array($name, self::JS_MODULE_NAMES, true),
                ARRAY_FILTER_USE_KEY
            )
        );
        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(
            JavaScriptModuleInstruction::create('@typo3/form/backend/helper.js', 'Helper')
                ->invoke('dispatchFormManager', $javaScriptModules, $formManagerAppInitialData)
        );
        array_map($this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(...), $javaScriptModules);
        $moduleTemplate->setModuleClass($this->request->getPluginName() . '_' . $this->request->getControllerName());
        $moduleTemplate->setFlashMessageQueue($this->getFlashMessageQueue());
        $moduleTemplate->setTitle(
            $this->getLanguageService()->translate('title', 'form.module')
        );
        return $moduleTemplate->renderResponse('Backend/FormManager/Index');
    }

    /**
     * Initialize the "create" action.
     * This action uses the Fluid JsonView::class as view.
     */
    protected function initializeCreateAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
        $this->defaultViewObjectName = JsonView::class;
    }

    /**
     * Creates a new Form and redirects to the Form Editor
     *
     * @throws FormException
     * @throws PersistenceManagerException
     */
    protected function createAction(string $formName, string $templatePath, string $prototypeName, string $storage, string $storageLocation): ResponseInterface
    {
        $formSettings = $this->getFormSettings();
        if (!$this->formPersistenceManager->isAllowedStorageLocation($storageLocation)) {
            throw new PersistenceManagerException(sprintf('Save to storage location "%s" is not allowed', $storageLocation), 1614500657);
        }
        if ($templatePath === '') {
            // The "create new form" wizard sends no start template when the editor
            // asked for a blank form. This path is the core's own rather than client
            // input, so it stands whether or not it is listed in newFormTemplates.
            $templatePath = 'EXT:form/Resources/Private/Backend/Templates/FormEditor/Yaml/NewForms/BlankForm.yaml';
        } elseif (!$this->isValidTemplatePath($formSettings, $prototypeName, $templatePath)) {
            throw new FormException(sprintf('The template path "%s" is not allowed', $templatePath), 1329233410);
        }
        if (empty($formName)) {
            throw new FormException('No form name', 1472312204);
        }
        $templatePath = GeneralUtility::getFileAbsFileName($templatePath);
        $form = $this->yamlSource->load([$templatePath]);
        $form['label'] = $formName;
        $form['identifier'] = $this->formPersistenceManager->getUniqueIdentifier($this->convertFormNameToIdentifier($formName));
        $form['prototypeName'] = $prototypeName;
        $formPersistenceIdentifier = $this->formPersistenceManager->getUniquePersistenceIdentifier($storage, $form['identifier'], $storageLocation);
        $event = $this->eventDispatcher->dispatch(
            new BeforeFormIsCreatedEvent($formPersistenceIdentifier, $form, $this->request)
        );
        $formPersistenceIdentifier = $event->formPersistenceIdentifier;
        $form = $event->form;
        $form = ArrayUtility::stripTagsFromValuesRecursive($form);
        try {
            $formIdentifier = $this->formPersistenceManager->save($formPersistenceIdentifier, $form, [], $storageLocation);
            $response = [
                'status' => 'success',
                'url' => (string)$this->coreUriBuilder->buildUriFromRoute('form_editor', ['formPersistenceIdentifier' => $formIdentifier->identifier]),
            ];
        } catch (PersistenceManagerException $e) {
            $response = [
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ];
        }
        // createAction uses the Extbase JsonView::class.
        // That's why we have to set the view variables in this way.
        /** @var JsonView $view */
        $view = $this->view;
        $view->assign('response', $response);
        $view->setVariablesToRender([
            'response',
        ]);
        return $this->jsonResponse();
    }

    /**
     * Initialize the duplicate action.
     * This action uses the Fluid JsonView::class as view.
     */
    protected function initializeDuplicateAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
        $this->defaultViewObjectName = JsonView::class;
    }

    /**
     * Duplicates a given formDefinition and redirects to the Form Editor
     *
     * @throws PersistenceManagerException
     */
    protected function duplicateAction(string $formName, string $formPersistenceIdentifier, string $storage, string $storageLocation): ResponseInterface
    {
        if (!$this->formPersistenceManager->isAllowedStorageLocation($storageLocation)) {
            throw new PersistenceManagerException(sprintf('Save to storage location "%s" is not allowed', $storageLocation), 1614500658);
        }
        if (!$this->formPersistenceManager->isAllowedPersistenceIdentifier($formPersistenceIdentifier)) {
            throw new PersistenceManagerException(sprintf('Read of "%s" is not allowed', $formPersistenceIdentifier), 1614500659);
        }
        $formToDuplicate = $this->formPersistenceManager->load($formPersistenceIdentifier);
        $formToDuplicate['label'] = $formName;
        $formToDuplicate['identifier'] = $this->formPersistenceManager->getUniqueIdentifier($this->convertFormNameToIdentifier($formName));
        $formPersistenceIdentifier = $this->formPersistenceManager->getUniquePersistenceIdentifier($storage, $formToDuplicate['identifier'], $storageLocation);
        $event = $this->eventDispatcher->dispatch(
            new BeforeFormIsDuplicatedEvent($formPersistenceIdentifier, $formToDuplicate, $this->request)
        );
        $formPersistenceIdentifier = $event->formPersistenceIdentifier;
        $formToDuplicate = $event->form;
        $formToDuplicate = ArrayUtility::stripTagsFromValuesRecursive($formToDuplicate);
        try {
            $formIdentifier = $this->formPersistenceManager->save($formPersistenceIdentifier, $formToDuplicate, [], $storageLocation);
            $response = [
                'status' => 'success',
                'url' => (string)$this->coreUriBuilder->buildUriFromRoute('form_editor', ['formPersistenceIdentifier' => $formIdentifier->identifier]),
            ];
        } catch (PersistenceManagerException $e) {
            $response = [
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ];
        }
        // createAction uses the Extbase JsonView::class.
        // That's why we have to set the view variables in this way.
        /** @var JsonView $view */
        $view = $this->view;
        $view->assign('response', $response);
        $view->setVariablesToRender([
            'response',
        ]);
        return $this->jsonResponse();
    }

    /**
     * Initialize the references action.
     * This action uses the Fluid JsonView::class as view.
     */
    protected function initializeReferencesAction(): void
    {
        $this->defaultViewObjectName = JsonView::class;
    }

    /**
     * Show references to this persistence identifier
     *
     * @throws PersistenceManagerException
     */
    protected function referencesAction(string $formPersistenceIdentifier): ResponseInterface
    {
        if (!$this->formPersistenceManager->isAllowedPersistenceIdentifier($formPersistenceIdentifier)) {
            throw new PersistenceManagerException(sprintf('Access to "%s" is not allowed', $formPersistenceIdentifier), 1614500661);
        }
        // referencesAction uses the extbase JsonView::class.
        // That's why we have to set the view variables in this way.
        /** @var JsonView $view */
        $view = $this->view;
        $view->assign('references', $this->getProcessedReferencesRows($formPersistenceIdentifier));
        $view->assign('formPersistenceIdentifier', $formPersistenceIdentifier);
        $view->setVariablesToRender([
            'references',
            'formPersistenceIdentifier',
        ]);
        return $this->jsonResponse();
    }

    protected function initializeDeleteAction(): void
    {
        $this->assertAllowedHttpMethod($this->request, 'POST');
        $this->defaultViewObjectName = JsonView::class;
    }

    /**
     * Delete a formDefinition identified by the $formPersistenceIdentifier.
     *
     * @throws PersistenceManagerException
     */
    protected function deleteAction(string $formPersistenceIdentifier): ResponseInterface
    {
        $formSettings = $this->getFormSettings();
        if (!$this->formPersistenceManager->isAllowedPersistenceIdentifier($formPersistenceIdentifier)) {
            throw new PersistenceManagerException(sprintf('Delete "%s" is not allowed', $formPersistenceIdentifier), 1768562524);
        }

        $hasReferences = !empty($this->databaseService->getReferencesByPersistenceIdentifier($formPersistenceIdentifier));

        if ($hasReferences) {
            $response = $this->getErrorResponseForDeleteAction($formSettings, $formPersistenceIdentifier);
        } else {
            $event = $this->eventDispatcher->dispatch(
                new BeforeFormIsDeletedEvent($formPersistenceIdentifier, $this->request)
            );
            if ($event->preventDeletion) {
                $response = $this->getErrorResponseForDeleteAction($formSettings, $formPersistenceIdentifier);
            } else {
                $this->formPersistenceManager->delete($formPersistenceIdentifier, []);
                $response = [
                    'status' => 'success',
                    'url' => $this->uriBuilder->uriFor('index', [], 'FormManager'),
                ];
            }
        }

        // deleteAction uses the extbase JsonView::class.
        // That's why we have to set the view variables in this way.
        /** @var JsonView $view */
        $view = $this->view;
        $view->assign('response', $response);
        $view->setVariablesToRender([
            'response',
        ]);
        return $this->jsonResponse();
    }

    protected function getErrorResponseForDeleteAction(array $formSettings, string $formPersistenceIdentifier): array
    {
        $formManagerConfiguration = FormManagerConfiguration::fromArray($formSettings['formManager']);
        $controllerConfiguration = $this->translationService->translateValuesRecursive(
            [
                'deleteAction' => [
                    'errorTitle' => $formManagerConfiguration->deleteActionErrorTitle,
                    'errorMessage' => $formManagerConfiguration->deleteActionErrorMessage,
                ],
            ],
            $formManagerConfiguration->translationFiles
        );
        return [
            'status' => 'error',
            'title' => $controllerConfiguration['deleteAction']['errorTitle'],
            'message' => sprintf($controllerConfiguration['deleteAction']['errorMessage'], $formPersistenceIdentifier),
        ];
    }

    protected function getFormSettings(): array
    {
        $typoScriptSettings = $this->configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_SETTINGS, 'form');
        $formSettings = $this->extFormConfigurationManager->getYamlConfiguration($typoScriptSettings, false);
        if (!isset($formSettings['formManager'])) {
            // Config sub array formManager is crucial and should always exist. If it does
            // not, this indicates an issue in config loading logic. Except in this case.
            throw new \LogicException('Configuration could not be loaded', 1723717461);
        }
        return $formSettings;
    }

    /**
     * Returns the json encoded data which is used by the form editor
     * JavaScript app.
     */
    protected function getFormManagerAppInitialData(FormManagerConfiguration $formManagerConfiguration): array
    {
        $formManagerAppInitialData = [
            'selectablePrototypesConfiguration' => $formManagerConfiguration->getSelectablePrototypesConfigurationAsArray(),
            'endpoints' => [
                'create' => $this->uriBuilder->uriFor('create'),
                'duplicate' => $this->uriBuilder->uriFor('duplicate'),
                'delete' => $this->uriBuilder->uriFor('delete'),
                'references' => $this->uriBuilder->uriFor('references'),
            ],
            'accessibleStorageAdapters' => $this->formPersistenceManager->getAccessibleStorageAdapters(),
        ];
        $formManagerAppInitialData = ArrayUtility::reIndexNumericArrayKeysRecursive($formManagerAppInitialData);
        return $this->translationService->translateValuesRecursive(
            $formManagerAppInitialData,
            $formManagerConfiguration->translationFiles
        );
    }

    /**
     * List all formDefinitions which can be loaded through form persistence
     * manager. Enrich this data by a reference counter.
     */
    protected function getAvailableFormDefinitions(array $formSettings, SearchCriteria $searchCriteria, string $returnUrl = ''): array
    {
        $availableFormDefinitions = [];

        foreach ($this->formPersistenceManager->listForms($formSettings, $searchCriteria) as $formMetadata) {

            if ($formMetadata->persistenceIdentifier && !$formMetadata->invalid && !$formMetadata->readOnly) {
                $editUrl = (string)$this->coreUriBuilder->buildUriFromRoute(
                    'form_editor',
                    array_filter([
                        'formPersistenceIdentifier' => $formMetadata->persistenceIdentifier,
                        'returnUrl' => $returnUrl,
                    ])
                );
                $formMetadata = $formMetadata->withEditUrl($editUrl);
            }

            $actions = $this->getRecordActions($formMetadata->persistenceIdentifier);
            $formMetadata = $formMetadata->withActions($actions);

            if ($searchCriteria->searchTerm === ''
                || $this->valueContainsSearchTerm($formMetadata->name, $searchCriteria->searchTerm)
                || ($formMetadata->persistenceIdentifier && $this->valueContainsSearchTerm($formMetadata->persistenceIdentifier, $searchCriteria->searchTerm))
            ) {
                $availableFormDefinitions[] = $formMetadata;
            }
        }

        return $availableFormDefinitions;
    }

    protected function valueContainsSearchTerm(string $value, string $searchTerm): bool
    {
        return str_contains(strtolower($value), strtolower($searchTerm));
    }

    /**
     * Returns the storage locations the given forms are stored in,
     * as filter value => label, sorted by label.
     *
     * @param FormMetadata[] $forms
     * @return array<string, string>
     */
    protected function getStorageFilterOptions(array $forms): array
    {
        $options = [];
        foreach ($forms as $formMetadata) {
            if ($formMetadata->storageLocation !== null) {
                $options[$formMetadata->storageLocation->identifier] = $formMetadata->storageLocation->label;
            }
        }
        uasort($options, strnatcasecmp(...));
        return $options;
    }

    /**
     * @param FormMetadata[] $forms
     * @return FormMetadata[]
     */
    protected function filterFormsByStorage(array $forms, string $storageFilter): array
    {
        if ($storageFilter === '') {
            return $forms;
        }
        return array_values(array_filter(
            $forms,
            static fn(FormMetadata $formMetadata): bool => $formMetadata->storageLocation?->identifier === $storageFilter
        ));
    }

    /**
     * Returns an array with information about the references for a
     * formDefinition identified by $persistenceIdentifier.
     */
    protected function getProcessedReferencesRows(string $persistenceIdentifier): array
    {
        if (empty($persistenceIdentifier)) {
            throw new \InvalidArgumentException('$persistenceIdentifier must not be empty.', 1477071939);
        }
        $references = [];
        $referenceRows = $this->databaseService->getReferencesByPersistenceIdentifier($persistenceIdentifier);
        foreach ($referenceRows as $referenceRow) {
            $record = $this->getRecord($referenceRow['tablename'], $referenceRow['recuid']);
            if (!$record) {
                continue;
            }
            $pageRecord = $this->getRecord('pages', $record['pid']);
            $urlParameters = [
                'edit' => [
                    $referenceRow['tablename'] => [
                        $referenceRow['recuid'] => 'edit',
                    ],
                ],
                'module' => 'web_FormFormbuilder',
                'returnUrl' => $this->getModuleUrl('web_FormFormbuilder'),
            ];
            $references[] = [
                'recordPageTitle' => is_array($pageRecord) ? BackendUtility::getRecordTitle('pages', $pageRecord) : '',
                'recordTitle' => BackendUtility::getRecordTitle($referenceRow['tablename'], $record),
                'recordIcon' => $this->iconFactory->getIconForRecord($referenceRow['tablename'], $record, IconSize::SMALL)->render(),
                'recordUid' => $referenceRow['recuid'],
                'recordEditUrl' => $this->getModuleUrl('record_edit', $urlParameters),
            ];
        }
        return $references;
    }

    /**
     * Check if a given $templatePath for a given $prototypeName is valid
     * and accessible.
     *
     * Valid template paths has to be configured within
     * formManager.selectablePrototypesConfiguration.[('identifier':  $prototypeName)].newFormTemplates.[('templatePath': $templatePath)]
     */
    protected function isValidTemplatePath(array $formSettings, string $prototypeName, string $templatePath): bool
    {
        $formManagerConfiguration = FormManagerConfiguration::fromArray($formSettings['formManager']);
        $isValid = $formManagerConfiguration->hasTemplatePath($prototypeName, $templatePath);
        $absoluteTemplatePath = GeneralUtility::getFileAbsFileName($templatePath);
        if (!is_file($absoluteTemplatePath)) {
            $isValid = false;
        }
        return $isValid;
    }

    /**
     * Returns the record actions
     *
     * @return array
     * @throws RouteNotFoundException
     */
    protected function getRecordActions(string $persistenceIdentifier): array
    {
        if (!MathUtility::canBeInterpretedAsInteger($persistenceIdentifier)) {
            return [];
        }

        $actions = [];

        // History button
        $urlParameters = [
            'element' => FormDefinitionRepository::TABLE_NAME . ':' . $persistenceIdentifier,
            'returnUrl' => $this->request->getAttribute('normalizedParams')->getRequestUri(),
        ];
        $actions['recordHistoryUrl'] = (string)$this->coreUriBuilder->buildUriFromRoute('record_history', $urlParameters);

        return $actions;
    }

    /**
     * Init ModuleTemplate and register document header buttons
     */
    protected function initializeModuleTemplate(ServerRequestInterface $request, int $page, string $searchTerm, string $storageFilter = ''): ModuleTemplate
    {
        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        // Create new
        $addFormButton = $this->componentFactory->createGenericButton()
            ->setTag('button')
            ->setAttributes(['type' => 'button', 'data-identifier' => 'newForm'])
            ->setLabel($this->getLanguageService()->sL('LLL:EXT:form/Resources/Private/Language/Database.xlf:formManager.create_new_form'))
            ->setShowLabelText(true)
            ->setIcon($this->iconFactory->getIcon('actions-plus', IconSize::SMALL));
        $moduleTemplate->addButtonToButtonBar($addFormButton);
        // Shortcut
        $arguments = [];
        if ($searchTerm) {
            $arguments['tx_form_web_formformbuilder']['searchTerm'] = $searchTerm;
            $arguments['tx_form_web_formformbuilder']['controller'] = 'FormManager';
        }
        if ($storageFilter !== '') {
            $arguments['tx_form_web_formformbuilder']['storageFilter'] = $storageFilter;
            $arguments['tx_form_web_formformbuilder']['controller'] = 'FormManager';
        }
        if ($page > 1) {
            $arguments['tx_form_web_formformbuilder']['page'] = $page;
            $arguments['tx_form_web_formformbuilder']['controller'] = 'FormManager';
        }
        $moduleTemplate->getDocHeaderComponent()->setShortcutContext(
            'web_FormFormbuilder',
            $this->getLanguageService()->sL('LLL:EXT:form/Resources/Private/Language/Database.xlf:module.shortcut_name'),
            $arguments
        );
        return $moduleTemplate;
    }

    /**
     * Returns a form identifier which is the lower cased form name.
     */
    protected function convertFormNameToIdentifier(string $formName): string
    {
        $formName = \Normalizer::normalize($formName) ?: $formName;
        $formIdentifier = $this->charsetConverter->utf8_char_mapping($formName);
        $formIdentifier = (string)preg_replace('/[^a-zA-Z0-9-_]/', '', $formIdentifier);
        return lcfirst($formIdentifier);
    }

    /**
     * Wrapper used for unit testing.
     */
    protected function getRecord(string $table, int $uid): ?array
    {
        return BackendUtility::getRecord($table, $uid);
    }

    /**
     * Wrapper used for unit testing.
     */
    protected function getModuleUrl(string $moduleName, array $urlParameters = []): string
    {
        return (string)$this->coreUriBuilder->buildUriFromRoute($moduleName, $urlParameters);
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
