<?php

use TYPO3\CMS\Backend\Tests\Functional\ElementBrowser\Fixtures\RecordsFilter;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => 'Filtered shortcut',
    'value' => 'test_filtered_shortcut',
]);

$GLOBALS['TCA']['tt_content']['types']['test_filtered_shortcut'] = [
    'showitem' => 'CType,header,records',
    'columnsOverrides' => [
        'records' => [
            'config' => [
                'filter' => [
                    [
                        'userFunc' => RecordsFilter::class . '->filter',
                        'parameters' => [
                            'excludedHeader' => 'EN: Content Element #2',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
