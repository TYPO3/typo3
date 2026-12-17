<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

$configuration = 'overwritten';
$package = null;

return [
    'css' => [
        'module' => JavaScriptModuleInstruction::create('@test/css', 'css')->invoke(),
        'extensions' => ['css'],
    ],
];
