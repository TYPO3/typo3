<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

return [
    'html' => [
        'module' => JavaScriptModuleInstruction::create('@test/html', 'html')->invoke(),
        'extensions' => ['html'],
        'default' => true,
    ],
];
