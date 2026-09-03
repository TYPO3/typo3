<?php

declare(strict_types=1);

use TYPO3Tests\TestFluidPageRendering\BackendLayout\AliasingDataProvider;

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['BackendLayoutDataProvider']['testalias'] = AliasingDataProvider::class;
