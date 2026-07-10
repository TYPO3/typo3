<?php

$overrides = [
    'palettes' => [
        'typo3tests_contentelementb_palette' => [
            'showitem' => 'typo3tests_contentelementb_select_single,typo3tests_contentelementb_select_one_to_one,typo3tests_contentelementb_select_checkbox,typo3tests_contentelementb_select_single_box,typo3tests_contentelementb_select_multiple,typo3tests_contentelementb_select_foreign,typo3tests_contentelementb_select_foreign_native,typo3tests_contentelementb_select_foreign_multiple',
        ],
    ],
    'columns' => [
        'typo3tests_contentelementb_collection' => [
            'config' => [
                'type' => 'inline',
                'foreign_table' => 'typo3tests_contentelementb_collection',
                'foreign_field' => 'foreign_table_parent_uid',
            ],
            'exclude' => true,
            'label' => 'collection',
        ],
        'typo3tests_contentelementb_collection_recursive' => [
            'config' => [
                'type' => 'inline',
                'foreign_table' => 'typo3tests_contentelementb_collection_recursive',
                'foreign_field' => 'foreign_table_parent_uid',
            ],
            'exclude' => true,
            'label' => 'collection_recursive',
        ],
        'typo3tests_contentelementb_categories_mm' => [
            'config' => [
                'type' => 'category',
            ],
            'exclude' => true,
            'label' => 'categories_mm',
        ],
        'typo3tests_contentelementb_categories_11' => [
            'config' => [
                'type' => 'category',
                'relationship' => 'oneToOne',
            ],
            'exclude' => true,
            'label' => 'categories_11',
        ],
        'typo3tests_contentelementb_categories_1m' => [
            'config' => [
                'type' => 'category',
                'relationship' => 'oneToMany',
            ],
            'exclude' => true,
            'label' => 'categories_1m',
        ],
        'typo3tests_contentelementb_pages_relation' => [
            'config' => [
                'type' => 'group',
                'allowed' => 'pages',
            ],
            'exclude' => true,
            'label' => 'pages_relation',
        ],
        'typo3tests_contentelementb_pages_relations' => [
            'config' => [
                'type' => 'group',
                'allowed' => 'pages',
            ],
            'exclude' => true,
            'label' => 'pages_relations',
        ],
        'typo3tests_contentelementb_circular_relation' => [
            'config' => [
                'type' => 'group',
                'allowed' => 'tt_content',
            ],
            'exclude' => true,
            'label' => 'circular_relation',
        ],
        'typo3tests_contentelementb_record_relation_recursive' => [
            'config' => [
                'type' => 'group',
                'allowed' => 'test_record',
            ],
            'exclude' => true,
            'label' => 'record_relation_recursive',
        ],
        'typo3tests_contentelementb_pages_content_relation' => [
            'config' => [
                'type' => 'group',
                'allowed' => 'pages,tt_content',
            ],
            'exclude' => true,
            'label' => 'pages_content_relation',
        ],
        'typo3tests_contentelementb_pages_mm' => [
            'config' => [
                'type' => 'group',
                'MM' => 'block_pages_mm',
                'allowed' => 'pages',
            ],
            'exclude' => true,
            'label' => 'pages_mm',
        ],
        'typo3tests_contentelementb_folder' => [
            'config' => [
                'type' => 'folder',
                'relationship' => 'manyToOne',
            ],
            'exclude' => true,
            'label' => 'folder',
        ],
        'typo3tests_contentelementb_folder_recursive' => [
            'config' => [
                'type' => 'folder',
            ],
            'exclude' => true,
            'label' => 'folder_recursive',
        ],
        'typo3tests_contentelementb_select_checkbox' => [
            'config' => [
                'type' => 'select',
            ],
            'exclude' => true,
            'label' => 'select_checkbox',
        ],
        'typo3tests_contentelementb_select_single_box' => [
            'config' => [
                'type' => 'select',
            ],
            'exclude' => true,
            'label' => 'select_single_box',
        ],
        'typo3tests_contentelementb_select_single' => [
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
            ],
            'exclude' => true,
            'label' => 'select_single',
        ],
        'typo3tests_contentelementb_select_one_to_one' => [
            'config' => [
                'type' => 'select',
                'relationship' => 'oneToOne',
                'foreign_table' => 'test_record',
            ],
            'exclude' => true,
            'label' => 'select_one_to_one',
        ],
        'typo3tests_contentelementb_select_multiple' => [
            'config' => [
                'type' => 'select',
            ],
            'exclude' => true,
            'label' => 'select_multiple',
        ],
        'typo3tests_contentelementb_select_foreign' => [
            'config' => [
                'type' => 'select',
                'foreign_table' => 'test_record',
            ],
            'exclude' => true,
        ],
        'typo3tests_contentelementb_select_foreign_native' => [
            'config' => [
                'type' => 'select',
                'foreign_table' => 'test_record',
            ],
            'exclude' => true,
            'label' => 'select_foreign_native',
        ],
        'typo3tests_contentelementb_select_foreign_multiple' => [
            'config' => [
                'type' => 'select',
                'foreign_table' => 'test_record',
            ],
            'exclude' => true,
            'label' => 'select_foreign_multiple',
        ],
        'typo3tests_contentelementb_flexfield' => [
            'config' => [
                'type' => 'flex',
                'ds' => '<T3FlexForms>
    <sheets type="array">
        <sDEF type="array">
            <ROOT type="array">
                <type>array</type>
                <el type="array">
                    <field index="header" type="array">
                        <label>header</label>
                        <config>
                            <type>input</type>
                        </config>
                    </field>
                    <field index="textarea" type="array">
                        <label>textarea</label>
                        <config>
                            <type>text</type>
                        </config>
                    </field>
                    <field index="settings.mysettings" type="array">
                        <title>section_1</title>
                        <type>array</type>
                        <section>1</section>
                        <el type="array">
                            <field index="container_1" type="array">
                                <type>array</type>
                                <title>container_1</title>
                                <el type="array">
                                    <field index="input_1" type="array">
                                        <label>input_1 description</label>
                                        <config type="array">
                                            <type>input</type>
                                        </config>
                                    </field>
                                    <field index="link_1" type="array">
                                        <label>link_1 description</label>
                                        <config type="array">
                                            <type>link</type>
                                        </config>
                                    </field>
                                </el>
                            </field>
                            <field index="container_2" type="array">
                                <type>array</type>
                                <title>container_2</title>
                                <el type="array">
                                    <field index="text_1" type="array">
                                        <label>text_1 description</label>
                                        <config type="array">
                                            <type>text</type>
                                            <default>foo</default>
                                        </config>
                                    </field>
                                </el>
                            </field>
                        </el>
                    </field>
                </el>
            </ROOT>
        </sDEF>
        <sheet2 type="array">
            <ROOT type="array">
                <type>array</type>
                <el>
                    <field index="header" type="array">
                        <label>header</label>
                        <config>
                            <type>input</type>
                        </config>
                    </field>
                    <field index="link" type="array">
                        <label>header</label>
                        <config type="array">
                            <type>link</type>
                        </config>
                    </field>
                    <field index="number" type="array">
                        <label>number</label>
                        <config type="array">
                            <type>number</type>
                        </config>
                    </field>
                    <field index="datetime" type="array">
                        <label>datetime</label>
                        <config type="array">
                            <type>datetime</type>
                        </config>
                    </field>
                    <field index="some.number" type="array">
                        <label>number</label>
                        <config type="array">
                            <type>number</type>
                        </config>
                    </field>
                    <field index="some.link" type="array">
                        <label>link 2</label>
                        <config type="array">
                            <type>link</type>
                        </config>
                    </field>
                    <field index="my_settings" type="array">
                        <title>section_2</title>
                        <type>array</type>
                        <section>1</section>
                        <el type="array">
                            <field index="container_1" type="array">
                                <type>array</type>
                                <title>container_1</title>
                                <el type="array">
                                    <field index="input_2" type="array">
                                        <label>input_2 description</label>
                                        <config type="array">
                                            <type>input</type>
                                        </config>
                                    </field>
                                </el>
                            </field>
                            <field index="container_2" type="array">
                                <type>array</type>
                                <title>container_2</title>
                                <el type="array">
                                    <field index="text_2" type="array">
                                        <label>text_2 description</label>
                                        <config type="array">
                                            <type>text</type>
                                            <default>bar</default>
                                        </config>
                                    </field>
                                </el>
                            </field>
                        </el>
                    </field>
                </el>
            </ROOT>
        </sheet2>
    </sheets>
</T3FlexForms>',
                'default' => '<T3DataStructure>
  <ROOT>
    <type>array</type>
    <el>
      <xmlTitle>
        <label>The Title:</label>
        <config>
            <type>input</type>
            <size>48</size>
        </config>
      </xmlTitle>
    </el>
  </ROOT>
</T3DataStructure>',
            ],
            'exclude' => true,
            'label' => 'flexfield',
        ],
        'typo3tests_contentelementb_flexfield_ds' => [
            'config' => [
                'type' => 'flex',
                'ds' => '
<T3FlexForms>
    <sheets type="array">
        <sDEF type="array">
            <ROOT type="array">
                <type>array</type>
                <el type="array">
                    <field index="header" type="array">
                        <label>header</label>
                        <config>
                            <type>input</type>
                        </config>
                    </field>
                    <field index="textarea" type="array">
                        <label>textarea</label>
                        <config>
                            <type>text</type>
                        </config>
                    </field>
                </el>
            </ROOT>
        </sDEF>
        <sheet2 type="array">
            <ROOT type="array">
                <type>array</type>
                <el>
                    <field index="link" type="array">
                        <label>header</label>
                        <config type="array">
                            <type>link</type>
                        </config>
                    </field>
                    <field index="number" type="array">
                        <label>number</label>
                        <config type="array">
                            <type>number</type>
                        </config>
                    </field>
                    <field index="datetime" type="array">
                        <label>datetime</label>
                        <config type="array">
                            <type>datetime</type>
                        </config>
                    </field>
                    <field index="some.number" type="array">
                        <label>number</label>
                        <config type="array">
                            <type>number</type>
                        </config>
                    </field>
                    <field index="some.further.link" type="array">
                        <label>link 2</label>
                        <config type="array">
                            <type>link</type>
                        </config>
                    </field>
                </el>
            </ROOT>
        </sheet2>
    </sheets>
</T3FlexForms>',
            ],
            'exclude' => true,
            'label' => 'flexfield',
        ],
        'typo3tests_contentelementb_json' => [
            'config' => [
                'type' => 'json',
            ],
            'exclude' => true,
            'label' => 'json',
        ],
        'typo3tests_contentelementb_link' => [
            'config' => [
                'type' => 'link',
            ],
            'exclude' => true,
            'label' => 'link',
        ],
        'typo3tests_contentelementb_link_nullable' => [
            'config' => [
                'type' => 'link',
                'nullable' => true,
            ],
            'exclude' => true,
            'label' => 'link',
        ],
        'typo3tests_contentelementb_country' => [
            'config' => [
                'type' => 'country',
            ],
            'exclude' => true,
            'label' => 'country',
        ],
        'typo3tests_contentelementb_country_nullable' => [
            'config' => [
                'type' => 'country',
                'nullable' => true,
            ],
            'exclude' => true,
            'label' => 'country',
        ],
        'typo3tests_contentelementb_coordinate' => [
            'config' => [
                'type' => 'coordinate',
            ],
            'exclude' => true,
            'label' => 'coordinate',
        ],
        'typo3tests_contentelementb_coordinate_nullable' => [
            'config' => [
                'type' => 'coordinate',
            ],
            'exclude' => true,
            'label' => 'coordinate nullable',
        ],
        'typo3tests_contentelementb_datetime' => [
            'config' => [
                'type' => 'datetime',
            ],
            'exclude' => true,
            'label' => 'datetime',
        ],
        'typo3tests_contentelementb_datetime_nullable' => [
            'config' => [
                'type' => 'datetime',
                'nullable' => true,
            ],
            'exclude' => true,
            'label' => 'datetime nullable',
        ],
        'typo3tests_contentelementb_number' => [
            'config' => [
                'type' => 'number',
            ],
            'exclude' => true,
            'label' => 'number',
        ],
        'typo3tests_contentelementb_number_decimal' => [
            'config' => [
                'type' => 'number',
                'scale' => 2,
            ],
            'exclude' => true,
            'label' => 'number decimal',
        ],
        'typo3tests_contentelementb_number_decimal_nullable' => [
            'config' => [
                'type' => 'number',
                'scale' => 2,
                'nullable' => true,
            ],
            'exclude' => true,
            'label' => 'number decimal nullable',
        ],
    ],
    'types' => [
        'typo3tests_contentelementb' => [
            'showitem' => '--div--;core.form.tabs:general,--palette--;;general,image,media,assets,typo3tests_contentelementb_collection,typo3tests_contentelementb_collection_recursive,typo3tests_contentelementb_categories_mm,typo3tests_contentelementb_categories_11,typo3tests_contentelementb_categories_1m,typo3tests_contentelementb_pages_relation,typo3tests_contentelementb_circular_relation,typo3tests_contentelementb_record_relation_recursive,typo3tests_contentelementb_pages_content_relation,typo3tests_contentelementb_pages_relations,typo3tests_contentelementb_pages_mm,typo3tests_contentelementb_folder,typo3tests_contentelementb_folder_recursive,--palette--;;typo3tests_contentelementb_palette,typo3tests_contentelementb_flexfield,typo3tests_contentelementb_flexfield_ds,typo3tests_contentelementb_flexfield_sheets,typo3tests_contentelementb_json,typo3tests_contentelementb_link,typo3tests_contentelementb_link_nullable,typo3tests_contentelementb_country,typo3tests_contentelementb_country_nullable,typo3tests_contentelementb_coordinate,typo3tests_contentelementb_coordinate_nullable,typo3tests_contentelementb_datetime,typo3tests_contentelementb_datetime_nullable,typo3tests_contentelementb_number,typo3tests_contentelementb_number_decimal,typo3tests_contentelementb_number_decimal_nullable,--div--;core.form.tabs:language,--palette--;;language,--div--;core.form.tabs:access,--palette--;;hidden,--palette--;;access,--div--;core.form.tabs:notes,rowDescription',
            'columnsOverrides' => [
                'image' => [
                    'config' => [
                        'relationship' => 'manyToOne',
                    ],
                ],
                'typo3tests_contentelementb_collection' => [
                    'label' => 'collection',
                    'config' => [
                        'appearance' => [
                            'useSortable' => true,
                        ],
                    ],
                ],
                'typo3tests_contentelementb_collection_recursive' => [
                    'label' => 'collection_recursive',
                    'config' => [
                        'appearance' => [
                            'useSortable' => true,
                        ],
                    ],
                ],
                'typo3tests_contentelementb_categories_mm' => [
                    'label' => 'categories_mm',
                    'config' => [],
                ],
                'typo3tests_contentelementb_categories_11' => [
                    'label' => 'categories_11',
                    'config' => [],
                ],
                'typo3tests_contentelementb_categories_1m' => [
                    'label' => 'categories_1m',
                    'config' => [],
                ],
                'typo3tests_contentelementb_pages_relation' => [
                    'label' => 'pages_relation',
                    'config' => [
                        'relationship' => 'manyToOne',
                    ],
                ],
                'typo3tests_contentelementb_pages_relations' => [
                    'label' => 'pages_relations',
                    'config' => [],
                ],
                'typo3tests_contentelementb_circular_relation' => [
                    'label' => 'circular_relation',
                    'config' => [],
                ],
                'typo3tests_contentelementb_record_relation_recursive' => [
                    'label' => 'record_relation_recursive',
                    'config' => [],
                ],
                'typo3tests_contentelementb_pages_content_relation' => [
                    'label' => 'pages_content_relation',
                    'config' => [],
                ],
                'typo3tests_contentelementb_pages_mm' => [
                    'label' => 'pages_mm',
                    'config' => [],
                ],
                'typo3tests_contentelementb_folder' => [
                    'label' => 'folder',
                    'config' => [],
                ],
                'typo3tests_contentelementb_folder_recursive' => [
                    'label' => 'folder_recursive',
                    'config' => [],
                ],
                'typo3tests_contentelementb_select_single' => [
                    'config' => [
                        'items' => [
                            [
                                'label' => 'Foo 1',
                                'value' => '1',
                            ],
                            [
                                'label' => 'Foo 2',
                                'value' => '2',
                            ],
                            [
                                'label' => 'Foo 3',
                                'value' => '3',
                            ],
                        ],
                    ],
                ],
                'typo3tests_contentelementb_select_checkbox' => [
                    'label' => 'select_checkbox',
                    'config' => [
                        'renderType' => 'selectCheckBox',
                        'items' => [
                            [
                                'label' => 'Foo 1',
                                'value' => '1',
                            ],
                            [
                                'label' => 'Foo 2',
                                'value' => '2',
                            ],
                            [
                                'label' => 'Foo 3',
                                'value' => '3',
                            ],
                        ],
                    ],
                ],
                'typo3tests_contentelementb_select_single_box' => [
                    'label' => 'select_single_box',
                    'config' => [
                        'renderType' => 'selectSingleBox',
                        'items' => [
                            [
                                'label' => 'Foo 1',
                                'value' => '1',
                            ],
                            [
                                'label' => 'Foo 2',
                                'value' => '2',
                            ],
                            [
                                'label' => 'Foo 3',
                                'value' => '3',
                            ],
                        ],
                    ],
                ],
                'typo3tests_contentelementb_select_multiple' => [
                    'label' => 'select_multiple',
                    'config' => [
                        'renderType' => 'selectMultipleSideBySide',
                        'items' => [
                            [
                                'label' => 'Foo 1',
                                'value' => '1',
                            ],
                            [
                                'label' => 'Foo 2',
                                'value' => '2',
                            ],
                            [
                                'label' => 'Foo 3',
                                'value' => '3',
                            ],
                        ],
                    ],
                ],
                'typo3tests_contentelementb_select_foreign' => [
                    'label' => 'select_foreign',
                    'config' => [
                        'items' => [],
                    ],
                ],
                'typo3tests_contentelementb_select_foreign_multiple' => [
                    'label' => 'select_foreign_multiple',
                    'config' => [
                        'renderType' => 'selectMultipleSideBySide',
                        'items' => [],
                    ],
                ],
                'typo3tests_contentelementb_select_foreign_native' => [
                    'label' => 'select_foreign_native',
                    'config' => [
                        'relationship' => 'manyToOne',
                        'items' => [],
                    ],
                ],
                'typo3tests_contentelementb_flexfield' => [
                    'label' => 'flexfield',
                    'config' => [],
                ],
                'typo3tests_contentelementb_flexfield_ds' => [
                    'label' => 'flexfield',
                    'config' => [],
                ],
                'typo3tests_contentelementb_json' => [
                    'label' => 'json',
                    'config' => [],
                ],
                'typo3tests_contentelementb_datetime' => [
                    'label' => 'datetime',
                    'config' => [],
                ],
                'typo3tests_contentelementb_datetime_nullable' => [
                    'label' => 'dateime nullable',
                    'config' => [],
                ],
            ],
        ],
    ],
    'ctrl' => [
        'typeicon_classes' => [
            'typo3tests_contentelementb' => 'tt_content-typo3tests_contentelementb-175ef6f',
        ],
    ],
];

$GLOBALS['TCA']['tt_content'] = array_replace_recursive($GLOBALS['TCA']['tt_content'], $overrides);
