<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3Tests\BlogExample\Domain\Model\Administrator;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('fe_users', [
    'tx_extbase_type' => [
        'exclude' => true,
        'label' => 'LLL:EXT:blog_example/Resources/Private/Language/locallang_db.xlf:fe_users.tx_extbase_type',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'LLL:EXT:blog_example/Resources/Private/Language/locallang_db.xlf:fe_users.tx_extbase_type.0', 'value' => '0'],
                ['label' => 'LLL:EXT:blog_example/Resources/Private/Language/locallang_db.xlf:fe_users.tx_extbase_type.TYPO3Tests\BlogExample\Domain\Model\Administrator', 'value' => Administrator::class],
            ],
            'default' => '0',
        ],
    ],
]);
$GLOBALS['TCA']['fe_users']['ctrl']['type'] = 'tx_extbase_type';
$GLOBALS['TCA']['fe_users']['types'][Administrator::class] = $GLOBALS['TCA']['fe_users']['types']['0'];
ExtensionManagementUtility::addToAllTCAtypes('fe_users', 'tx_extbase_type');
