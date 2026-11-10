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

namespace TYPO3\CMS\Reports\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\Enum\ModuleLayout;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Service\StatusService;

/**
 * @internal This class is a specific Backend controller implementation and is not considered part of the Public TYPO3 API.
 */
#[AsController]
final readonly class StatusReportController
{
    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private StatusService $statusService,
        private BackendViewFactory $backendViewFactory,
        private PageRenderer $pageRenderer,
    ) {}

    /**
     * Main action - displays the system status report
     */
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        // One asynchronous request per group label, keeping providers sharing a label merged and sorted together
        $groups = $this->statusService->getStatusProviderGroups();
        $statusCollection = $this->statusService->sortStatusProviders(array_combine($groups, $groups));

        $this->pageRenderer->loadJavaScriptModule('@typo3/reports/status-report.js');

        $languageService = $this->getLanguageService();
        $view = $this->moduleTemplateFactory->create($request);
        $view->setLayout(ModuleLayout::NORMAL);
        $view->setTitle(
            $languageService->translate('title', 'reports.modules.overview'),
            $languageService->translate('title', 'reports.modules.status')
        );
        $view->makeDocHeaderModuleMenu();
        $view->getDocHeaderComponent()->setShortcutContext(
            'system_reports_status',
            $languageService->translate('title', 'reports.modules.status')
        );

        return $view->assignMultiple([
            'statusCollection' => $statusCollection,
            // Forwarded to the provider requests, e.g. "remove_ENABLE_INSTALL_TOOL" of the install tool security status
            'adminCmd' => (string)($request->getQueryParams()['adminCmd'] ?? ''),
        ])->renderResponse('StatusReport');
    }

    /**
     * Ajax: runs all status providers of one group label and returns the rendered statuses
     * together with the JavaScript items the providers registered.
     */
    public function providerAction(ServerRequestInterface $request): ResponseInterface
    {
        $group = (string)($request->getQueryParams()['group'] ?? '');
        $statusCollection = $group === '' ? [] : $this->statusService->getSystemStatus($request, $group);
        if ($statusCollection === []) {
            return new Response()->withStatus(404);
        }
        $this->statusService->storeHighestSeverities($statusCollection);

        $view = $this->backendViewFactory->create($request, ['typo3/cms-reports']);
        $view->assignMultiple([
            'statuses' => $this->statusService->sortStatuses($statusCollection[$group]),
            'severityIconMapping' => [
                ContextualFeedbackSeverity::NOTICE->value => 'actions-info',
                ContextualFeedbackSeverity::INFO->value => 'actions-info',
                ContextualFeedbackSeverity::OK->value => 'actions-check',
                ContextualFeedbackSeverity::WARNING->value => 'actions-exclamation',
                ContextualFeedbackSeverity::ERROR->value => 'actions-exclamation',
            ],
        ]);
        return new JsonResponse([
            'html' => $view->render('StatusReportProvider'),
            // JavaScript modules and global assignments registered by the providers, the PageRenderer of
            // this AJAX request is never rendered
            'javaScriptItems' => $this->pageRenderer->getJavaScriptRenderer()->toArray(),
        ]);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
