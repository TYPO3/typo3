<?php

use TYPO3\CMS\Reports\Controller\StatusReportController;

return [
    'reports_status_provider' => [
        'path' => '/reports/status/provider',
        'methods' => ['GET'],
        'target' => StatusReportController::class . '::providerAction',
        'inheritAccessFromModule' => 'system_reports_status',
    ],
];
