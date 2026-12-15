<?php

return [
    'ctrl' => [
        'title' => 'tx_uuid_optional',
        'label' => 'title',
        'security' => [
            'ignorePageTypeRestriction' => true,
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'title,unique_identifier',
        ],
    ],
    'columns' => [
        'unique_identifier' => [
            'label' => 'unique_identifier',
            'config' => [
                'type' => 'uuid',
                'required' => false,
            ],
        ],
        'title' => [
            'label' => 'core.form.palettes:header',
            'config' => [
                'type' => 'input',
            ],
        ],
    ],
];
