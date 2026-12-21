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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\FormDataProvider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use TYPO3\CMS\Backend\Form\FormDataGroup\FlexFormSegment;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRowDefaultValues;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaFiles;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaFlexProcess;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaInline;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaInlineConfiguration;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaRadioItems;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaSelectItems;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TcaFlexProcessTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private BackendUserAuthentication&Stub $backendUserStub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backendUserStub = self::createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $this->backendUserStub;
        $GLOBALS['BE_USER']->groupData['non_exclude_fields'] = '';

        // Some tests call FormDataCompiler for sub elements. Those tests have functional test characteristics.
        // This is ok for the time being, but these settings takes care only parts of the compiler are called
        // to have fewer dependencies.
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [];
    }

    #[Test]
    public function addDataThrowsExceptionWithMissingDataStructureIdentifier(): void
    {
        $input = [
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'databaseRow' => [],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds' => [],
                        ],
                    ],
                ],
            ],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1480765571);
        new TcaFlexProcess()->addData($input);
    }

    #[Test]
    public function addDataRemovesSheetIfDisabledByPageTsConfig(): void
    {
        $input = [
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'databaseRow' => [
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'aSheet' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'aSheet.' => [
                                    'disabled' => 1,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataSetsSheetTitleFromPageTsConfig(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'aSheet' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'aSheet.' => [
                                    'sheetTitle' => 'aTitle',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'aSheet' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                            ],
                        ],
                        'sheetTitle' => 'aTitle',
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataSetsSheetDescriptionFromPageTsConfig(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'aSheet' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'aSheet.' => [
                                    'sheetDescription' => 'aDescription',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'aSheet' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                            ],
                        ],
                        'sheetDescription' => 'aDescription',
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataSetsSheetShortDescriptionFromPageTsConfig(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'aSheet' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'aSheet.' => [
                                    'sheetDescription' => 'sheetShortDescr',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'aSheet' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                            ],
                        ],
                        'sheetDescription' => 'sheetShortDescr',
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataSetsSheetShortDescriptionForSingleSheetFromPageTsConfig(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'sDEF.' => [
                                    'sheetDescription' => 'sheetShortDescr',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                            ],
                        ],
                        'sheetDescription' => 'sheetShortDescr',
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataRemovesExcludeFieldFromDataStructure(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'exclude' => '1',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->expects($this->atLeastOnce())->method('isAdmin')->willReturn(false);
        $GLOBALS['BE_USER']->groupData['non_exclude_fields'] = '';

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [],
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataKeepsExcludeFieldInDataStructureWithUserAccess(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'exclude' => '1',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->expects($this->atLeastOnce())->method('isAdmin')->willReturn(false);
        $GLOBALS['BE_USER']->groupData['non_exclude_fields'] = 'aTable:aField;aFlex;sDEF;aFlexField';

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                                'exclude' => '1',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataKeepsExcludeFieldInDataStructureForAdminUser(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'exclude' => '1',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->expects($this->atLeastOnce())->method('isAdmin')->willReturn(true);
        $GLOBALS['BE_USER']->groupData['non_exclude_fields'] = '';

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'input',
                                ],
                                'exclude' => '1',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataRemovesPageTsDisabledFieldFromDataStructure(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'selectTreeCompileItems' => false,
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'sDEF.' => [
                                    'aFlexField.' => [
                                        'disabled' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [],
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataHandlesPageTsConfigSettingsOfSingleFlexField(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'selectTreeCompileItems' => false,
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'group',
                                                        'allowed' => 'pages',
                                                        'size' => 3,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'sDEF.' => [
                                    'aFlexField.' => [
                                        'config.' => [
                                            'size' => 5,
                                        ],
                                        'altLabels.' => [
                                            '0' => 'labelOverride',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            TcaRadioItems::class => [],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->expects($this->atLeastOnce())->method('isAdmin')->willReturn(true);
        $backendUserMock->method('checkLanguageAccess')->willReturn(true);

        $expected = $input;
        $expected['processedTca']['columns']['aField']['config']['ds'] = [
            'sheets' => [
                'sDEF' => [
                    'ROOT' => [
                        'type' => 'array',
                        'el' => [
                            'aFlexField' => [
                                'label' => 'aFlexFieldLabel',
                                'config' => [
                                    'type' => 'group',
                                    'allowed' => 'pages',
                                    'size' => 5,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataSetsDefaultValueFromFlexTcaForField(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                        'default' => 'defaultValue',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            DatabaseRowDefaultValues::class => [],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->expects($this->atLeastOnce())->method('isAdmin')->willReturn(true);
        $backendUserMock->method('checkLanguageAccess')->willReturn(true);

        $expected = $input;
        $expected['databaseRow']['aField']['data']['sDEF']['lDEF']['aFlexField']['vDEF'] = 'defaultValue';

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    public static function addDataSetsDefaultValueFromTcaDefaultsDataProvider(): \Generator
    {
        $pageTsDefaults = ['aTable.' => ['aField.' => ['aFlex.' => ['sDEF.' => ['aFlexField' => 'pageTsValue', 'settings.dotted' => 'dottedValue']]]]];
        $userTsDefaults = ['aTable.' => ['aField.' => ['aFlex.' => ['sDEF.' => ['aFlexField' => 'userTsValue']]]]];
        yield 'page TSconfig on new record' => [
            'new', $pageTsDefaults, [], ['aFlexField' => 'pageTsValue', 'settings.dotted' => 'dottedValue', 'notConfigured' => 'dsDefault'],
        ];
        yield 'user TSconfig on new record' => [
            'new', [], $userTsDefaults, ['aFlexField' => 'userTsValue', 'settings.dotted' => 'dsDefault', 'notConfigured' => 'dsDefault'],
        ];
        yield 'page TSconfig overrides user TSconfig' => [
            'new', $pageTsDefaults, $userTsDefaults, ['aFlexField' => 'pageTsValue', 'settings.dotted' => 'dottedValue', 'notConfigured' => 'dsDefault'],
        ];
        yield 'not applied to existing record' => [
            'edit', $pageTsDefaults, $userTsDefaults, ['aFlexField' => 'dsDefault', 'settings.dotted' => 'dsDefault', 'notConfigured' => 'dsDefault'],
        ];
        yield 'other data structure is not affected' => [
            'new', ['aTable.' => ['aField.' => ['otherFlex.' => ['sDEF.' => ['aFlexField' => 'pageTsValue']]]]], [], ['aFlexField' => 'dsDefault', 'settings.dotted' => 'dsDefault', 'notConfigured' => 'dsDefault'],
        ];
    }

    #[DataProvider('addDataSetsDefaultValueFromTcaDefaultsDataProvider')]
    #[Test]
    public function addDataSetsDefaultValueFromTcaDefaults(string $command, array $pageTsDefaults, array $userTsDefaults, array $expectedValues): void
    {
        $fieldDefinition = [
            'label' => 'aFlexFieldLabel',
            'config' => [
                'type' => 'input',
                'default' => 'dsDefault',
            ],
        ];
        $input = [
            'request' => new ServerRequest(),
            'command' => $command,
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => $fieldDefinition,
                                                'settings.dotted' => $fieldDefinition,
                                                'notConfigured' => $fieldDefinition,
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => $pageTsDefaults === [] ? [] : ['TCAdefaults.' => $pageTsDefaults],
            'userTsConfig' => $userTsDefaults === [] ? [] : ['TCAdefaults.' => $userTsDefaults],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            DatabaseRowDefaultValues::class => [],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserStub = self::createStub(BackendUserAuthentication::class);
        $backendUserStub->method('isAdmin')->willReturn(true);
        $backendUserStub->method('checkLanguageAccess')->willReturn(true);

        $result = new TcaFlexProcess()->addData($input);

        $values = array_map(
            static fn(array $value): mixed => $value['vDEF'] ?? null,
            $result['databaseRow']['aField']['data']['sDEF']['lDEF']
        );
        self::assertSame($expectedValues, $values);
        self::assertSame(
            'dsDefault',
            $result['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el']['aFlexField']['config']['default']
        );
    }

    public static function addDataHandsParentLanguageToInlineAndFileFieldsDataProvider(): \Generator
    {
        yield 'fields without value' => [[]];
        yield 'fields with value' => [['sDEF' => ['lDEF' => ['anInlineField' => ['vDEF' => ''], 'aFileField' => ['vDEF' => '']]]]];
    }

    #[DataProvider('addDataHandsParentLanguageToInlineAndFileFieldsDataProvider')]
    #[Test]
    public function addDataHandsParentLanguageToInlineAndFileFields(array $flexData): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'sys_language_uid' => [2],
                'aField' => [
                    'data' => $flexData,
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'ctrl' => [
                    'languageField' => 'sys_language_uid',
                    'transOrigPointerField' => 'l10n_parent',
                ],
                'columns' => [
                    'sys_language_uid' => ['config' => ['type' => 'language']],
                    'l10n_parent' => ['config' => ['type' => 'select', 'renderType' => 'selectSingle', 'items' => []]],
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'anInlineField' => [
                                                    'label' => 'anInlineFieldLabel',
                                                    'config' => [
                                                        'type' => 'inline',
                                                        'foreign_table' => 'aChildTable',
                                                    ],
                                                ],
                                                'aFileField' => [
                                                    'label' => 'aFileFieldLabel',
                                                    'config' => [
                                                        'type' => 'file',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $childTca = [
            'ctrl' => [
                'languageField' => 'sys_language_uid',
                'transOrigPointerField' => 'l10n_parent',
            ],
            'columns' => [
                'sys_language_uid' => ['config' => ['type' => 'language']],
                'l10n_parent' => ['config' => ['type' => 'select', 'renderType' => 'selectSingle', 'items' => []]],
            ],
        ];
        $input['fullTca'] = $GLOBALS['TCA'] + ['aTable' => $input['processedTca'], 'aChildTable' => $childTca];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            DatabaseRowDefaultValues::class => [],
            TcaInlineConfiguration::class => ['depends' => [DatabaseRowDefaultValues::class]],
            TcaFiles::class => ['depends' => [DatabaseRowDefaultValues::class]],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);

        $GLOBALS['BE_USER'] = $this->backendUserStub = $backendUserStub = self::createStub(BackendUserAuthentication::class);
        $backendUserStub->method('isAdmin')->willReturn(true);
        $backendUserStub->method('checkLanguageAccess')->willReturn(true);
        $backendUserStub->method('check')->willReturn(true);

        $result = new TcaFlexProcess()->addData($input);

        $sheetFields = $result['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el'];
        self::assertSame(2, $sheetFields['anInlineField']['config']['inline']['parentSysLanguageUid'] ?? null);
        self::assertSame(2, $sheetFields['aFileField']['config']['inline']['parentSysLanguageUid'] ?? null);
        self::assertArrayNotHasKey('sys_language_uid', $result['databaseRow']['aField']['data']['sDEF']['lDEF'] ?? []);
    }

    #[Test]
    public function addDataSetsValuesAndStructureForSectionContainerElements(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'selectTreeCompileItems' => false,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [
                        'sDEF' => [
                            'lDEF' => [
                                'section_1' => [
                                    'el' => [
                                        '1' => [
                                            'container_1' => [
                                                // It should set the default value for aFlexField here
                                                'el' => [
                                                ],
                                            ],
                                        ],
                                        '2' => [
                                            'container_1' => [
                                                'el' => [
                                                    'aFlexField' => [
                                                        // It should keep this value
                                                        'vDEF' => 'dbValue',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'meta' => [],
                ],
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'section_1' => [
                                                    'section' => '1',
                                                    'type' => 'array',
                                                    'el' => [
                                                        'container_1' => [
                                                            'type' => 'array',
                                                            'el' => [
                                                                'aFlexField' => [
                                                                    'label' => 'aFlexFieldLabel',
                                                                    'config' => [
                                                                        'type' => 'input',
                                                                        'default' => 'defaultValue',
                                                                    ],
                                                                ],
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            DatabaseRowDefaultValues::class => [],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);

        $this->backendUserStub->method('isAdmin')->willReturn(true);
        $this->backendUserStub->method('checkLanguageAccess')->willReturn(true);

        $expected = $input;

        // A default value for existing container field aFlexField should have been set
        $expected['databaseRow']['aField']['data']['sDEF']['lDEF']['section_1']['el']['1']['container_1']['el']['aFlexField']['vDEF'] = 'defaultValue';

        // Data structure of given containers is copied over to "children" referencing the existing container name
        $expected['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el']['section_1']['children']['1']
            =  $expected['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el']['section_1']['el']['container_1'];
        $expected['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el']['section_1']['children']['2']
            =  $expected['processedTca']['columns']['aField']['config']['ds']['sheets']['sDEF']['ROOT']['el']['section_1']['el']['container_1'];

        self::assertEquals($expected, new TcaFlexProcess()->addData($input));
    }

    #[Test]
    public function addDataCallsFlexFormSegmentGroupForFieldAndAddsFlexParentDatabaseRow(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'selectTreeCompileItems' => false,
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $dummyGroup = $this->createMock(FlexFormSegment::class);
        GeneralUtility::addInstance(FlexFormSegment::class, $dummyGroup);

        // Check array given to flex group contains databaseRow as flexParentDatabaseRow and check compile is called
        $dummyGroup->expects($this->atLeastOnce())->method('compile')->with(self::callback(static function ($result) use ($input) {
            return $result['flexParentDatabaseRow'] === $input['databaseRow'];
        }))->willReturnArgument(0);

        new TcaFlexProcess()->addData($input);
    }

    #[Test]
    public function addDataCallsFlexFormSegmentGroupForDummyContainerAndAddsFlexParentDatabaseRow(): void
    {
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'selectTreeCompileItems' => false,
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'aFlexField' => [
                                                    'label' => 'aFlexFieldLabel',
                                                    'config' => [
                                                        'type' => 'input',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input = $this->addTcaSchemata($input);

        $dummyGroupExisting = $this->createMock(FlexFormSegment::class);
        GeneralUtility::addInstance(FlexFormSegment::class, $dummyGroupExisting);
        // Check array given to flex group contains databaseRow as flexParentDatabaseRow and check compile is called
        $dummyGroupExisting->expects($this->atLeastOnce())->method('compile')->with(self::callback(static function ($result) use ($input) {
            return $result['flexParentDatabaseRow'] === $input['databaseRow'];
        }))->willReturnArgument(0);

        new TcaFlexProcess()->addData($input);
    }

    public static function addDataProvidesProcessedValueOfSiblingFieldToItemsProcFuncDataProvider(): \Generator
    {
        yield 'sibling field stored, field itself not yet stored' => [
            ['board' => ['vDEF' => 'b1']],
        ];
        yield 'sibling field and field itself stored' => [
            ['board' => ['vDEF' => 'b1'], 'list' => ['vDEF' => '']],
        ];
    }

    #[DataProvider('addDataProvidesProcessedValueOfSiblingFieldToItemsProcFuncDataProvider')]
    #[Test]
    public function addDataProvidesProcessedValueOfSiblingFieldToItemsProcFunc(array $storedValues): void
    {
        $siblingValue = null;
        $input = [
            'request' => new ServerRequest(),
            'tableName' => 'aTable',
            'selectTreeCompileItems' => false,
            'effectivePid' => 0,
            'databaseRow' => [
                'uid' => 5,
                'aField' => [
                    'data' => [
                        'sDEF' => [
                            'lDEF' => $storedValues,
                        ],
                    ],
                ],
                'pointerField' => 'aFlex',
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'ds_pointerField' => 'pointerField',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"aFlex"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => [
                                                'board' => [
                                                    'label' => 'board',
                                                    'config' => [
                                                        'type' => 'select',
                                                        'renderType' => 'selectSingle',
                                                        'items' => [
                                                            ['label' => 'Board 1', 'value' => 'b1'],
                                                        ],
                                                    ],
                                                ],
                                                'list' => [
                                                    'label' => 'list',
                                                    'config' => [
                                                        'type' => 'select',
                                                        'renderType' => 'selectSingle',
                                                        'items' => [
                                                            ['label' => '', 'value' => ''],
                                                        ],
                                                        'itemsProcFunc' => static function (array $parameters) use (&$siblingValue): void {
                                                            $siblingValue = $parameters['row']['board'] ?? null;
                                                        },
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'aTable.' => [
                        'aField.' => [
                            'aFlex.' => [
                                'sDEF.' => [
                                    'list.' => [
                                        'itemsProcFunc.' => [
                                            'avoidPageTsConfigLookup' => '1',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $input = $this->addTcaSchemata($input);

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            TcaSelectItems::class => [],
        ];

        $languageService = self::createStub(LanguageService::class);
        $GLOBALS['LANG'] = $languageService;
        $languageService->method('sL')->willReturnArgument(0);
        $this->backendUserStub->method('isAdmin')->willReturn(true);

        new TcaFlexProcess()->addData($input);

        self::assertSame(['b1'], $siblingValue);
    }

    public static function addDataAllowsFlexFieldNamedPidDataProvider(): \Generator
    {
        yield 'empty value' => [''];
        yield 'group value' => ['pages_5'];
    }

    #[Test]
    #[DataProvider('addDataAllowsFlexFieldNamedPidDataProvider')]
    public function addDataAllowsFlexFieldNamedPid(string $value): void
    {
        $input = [
            'request' => new ServerRequest(),
            'selectTreeCompileItems' => false,
            'tableName' => 'aTable',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'pid' => 1,
                'aField' => [
                    'data' => ['sDEF' => ['lDEF' => ['pid' => ['vDEF' => $value]]]],
                ],
            ],
            'processedTca' => [
                'columns' => [
                    'aField' => [
                        'config' => [
                            'type' => 'flex',
                            'dataStructureIdentifier' => '{"type":"tca","tableName":"aTable","fieldName":"aField","dataStructureKey":"default"}',
                            'ds' => [
                                'sheets' => [
                                    'sDEF' => [
                                        'ROOT' => [
                                            'type' => 'array',
                                            'el' => ['pid' => ['label' => 'pid', 'config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 1]]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [],
        ];
        $input['fullTca'] = ['aTable' => $input['processedTca'], 'pages' => ['ctrl' => [], 'columns' => []]];
        $input = $this->addTcaSchemata($input);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['flexFormSegment'] = [
            TcaInline::class => [],
        ];
        $this->backendUserStub->method('isAdmin')->willReturn(true);

        $result = new TcaFlexProcess()->addData($input);

        self::assertSame($value, $result['databaseRow']['aField']['data']['sDEF']['lDEF']['pid']['vDEF']);
    }

    private function addTcaSchemata(array $result): array
    {
        $tca = $result['fullTca'] ?? $GLOBALS['TCA'];
        if (!isset($tca[$result['tableName']]) && isset($result['processedTca'])) {
            $tca[$result['tableName']] = $result['processedTca'];
        }
        if (!isset($result['fullTca'])) {
            $result['fullTca'] = $tca;
        }
        if (isset($result['tcaSchemata'])) {
            return $result;
        }
        $result['tcaSchemata'] = $this->get(TcaSchemaBuilder::class)->buildFromStructure($tca);
        return $result;
    }
}
