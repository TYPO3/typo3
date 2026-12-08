..  include:: /Includes.rst.txt

..  _feature-107638-1796744890:

================================================================
Feature: #107638 - Configure the element browser of group fields
================================================================

See :issue:`107638`

Description
===========

The option :php:`[appearance][elementBrowserType]` of TCA type
:php:`group` is evaluated again. It defines the identifier of the
element browser, which is opened by the "Browse for records" button of
the field. Any element browser registered via
:php-short:`\TYPO3\CMS\Backend\ElementBrowser\ElementBrowserInterface`
can be used.

The option was removed by a TCA migration with the introduction of
TCA type :php:`file` (see :ref:`breaking-98479-1664622195`), so custom
element browsers could no longer be used for :php:`group` fields.

The option also applies to an :php:`inline` field, which uses the
:php:`group` field as :php:`foreign_selector`: its
"Create new relation" button opens the configured element browser as
well. The option can be set per parent field via
:php:`overrideChildTca`:

..  code-block:: php

    'related_documents' => [
        'label' => 'Related documents',
        'config' => [
            'type' => 'inline',
            'foreign_table' => 'tx_myext_document_mm',
            'foreign_field' => 'uid_foreign',
            'foreign_selector' => 'uid_local',
            'overrideChildTca' => [
                'columns' => [
                    'uid_local' => [
                        'config' => [
                            'appearance' => [
                                'elementBrowserType' => 'my_document_browser',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],

If the option is not set, the file browser is opened for a field
only allowing :sql:`sys_file` records, and the database browser
otherwise. Child records of a TCA type :php:`file` field always use
the file browser.

The option :php:`[appearance][elementBrowserAllowed]` is still removed
by the TCA migration.

Impact
======

Integrators can open any registered element browser from a
:php:`group` field and from the record selector of an :php:`inline`
field. The record selector of an :php:`inline` field only allowing
:sql:`sys_file` records opens the file browser instead of the database
browser.

..  index:: Backend, TCA, ext:backend
