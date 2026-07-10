<?php

defined('TYPO3') or die();

call_user_func(function () {
    // Add a field to pages table to identify styleguide demo pages.
    // Field is handled by DataHandler and is not needed to be shown in BE, so it is of type "passthrough"
    $additionalColumns = [
        'tx_styleguide_containsdemo' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ];
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('tt_content', $additionalColumns);

    // Demo plugins of TCA type "coordinate", reading the places from a FlexForm ...
    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
        'Styleguide',
        'CoordinateDistanceFlexForm',
        'styleguide.coordinate_distance:plugin.flexForm.title',
        'actions-map',
        'plugins',
        'styleguide.coordinate_distance:plugin.flexForm.description',
        'FILE:EXT:styleguide/Configuration/FlexForms/CoordinateDistance.xml',
    );

    // ... and from type=coordinate columns of tt_content
    $coordinateDistanceTcaPlugin = \TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
        'Styleguide',
        'CoordinateDistanceTca',
        'styleguide.coordinate_distance:plugin.tca.title',
        'actions-map',
        'plugins',
        'styleguide.coordinate_distance:plugin.tca.description',
    );
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('tt_content', [
        'tx_styleguide_living_place' => [
            'label' => 'styleguide.coordinate_distance:livingPlace',
            'description' => 'styleguide.coordinate_distance:livingPlace.description',
            'config' => [
                'type' => 'coordinate',
                'default' => '{"lat":55.6761,"lng":12.5683}',
            ],
        ],
        'tx_styleguide_work_place' => [
            'label' => 'styleguide.coordinate_distance:workPlace',
            'description' => 'styleguide.coordinate_distance:workPlace.description',
            'config' => [
                'type' => 'coordinate',
                'default' => '{"lat":51.2277,"lng":6.7735}',
            ],
        ],
    ]);
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes(
        'tt_content',
        '--div--;styleguide.coordinate_distance:sheet.places, tx_styleguide_living_place, tx_styleguide_work_place',
        $coordinateDistanceTcaPlugin,
        'after:palette:headers'
    );
});
