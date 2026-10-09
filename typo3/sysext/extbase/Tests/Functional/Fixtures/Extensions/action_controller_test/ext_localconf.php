<?php

declare(strict_types=1);

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;
use TYPO3Tests\ActionControllerTest\Controller\CacheClearingController;

defined('TYPO3') or die();

ExtensionUtility::configurePlugin(
    'ActionControllerTest',
    'Cached',
    [CacheClearingController::class => ['show']],
);
ExtensionUtility::configurePlugin(
    'ActionControllerTest',
    'Uncached',
    [CacheClearingController::class => ['show']],
    [CacheClearingController::class => ['show']],
);
