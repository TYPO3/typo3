<?php

return [
    // Change in argument value.
    // 'argumentMatches' is an array with the array keys:
    // - 'argumentIndex' being the zero-based position of the argument (0 is the first argument)
    // - 'argumentValue' containing the scalar value that is to be matched
    // Multiple entries in 'argumentMatches' are AND-combined and all need to match to be reported.
    // IMPORTANT: Only fixed string values are matched, static analysis cannot resolve run-time dynamic argument values
    // Static methods must be declared with "::", otherwise static calls are not matched.
    // Calls using "->" are matched by method name only (weak), no matter if declared with "->" or "::".
    'TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addPlugin' => [
        'argumentMatches' => [
            [
                'argumentIndex' => 1,
                'argumentValue' => 'list_type',
            ],
        ],
        'restFiles' => [
            'Deprecation-105076-PluginContentElementAndPluginSubTypes.rst',
            'Breaking-105377-DeprecatedFunctionalityRemoved.rst',
        ],
    ],
    'TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin' => [
        'argumentMatches' => [
            [
                'argumentIndex' => 4,
                'argumentValue' => 'list_type',
            ],
        ],
        'restFiles' => [
            'Deprecation-105076-PluginContentElementAndPluginSubTypes.rst',
            'Breaking-105377-DeprecatedFunctionalityRemoved.rst',
        ],
    ],
    /** Note (leave this at the bottom):
     *  The FQCN object definitions here are not actually checked for
     *  calls using "->", only the method name itself. That means, never list generic method names
     *  in this scanner definition.
     */
];
