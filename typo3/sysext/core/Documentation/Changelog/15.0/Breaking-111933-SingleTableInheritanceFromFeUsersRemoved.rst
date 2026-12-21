.. include:: /Includes.rst.txt

.. _breaking-111933-1797854400:

==================================================================
Breaking: #111933 - Single Table Inheritance from fe_users removed
==================================================================

See :issue:`111933`

Description
===========

Extbase supports "Single Table Inheritance": several domain models share one
database table, and the value of a type field decides which model a record
belongs to.

Extbase shipped such a type field for frontend users, although the matching
model :php:`\TYPO3\CMS\Extbase\Domain\Model\FrontendUser` was removed in
TYPO3 v12. The same field for frontend user groups was removed in TYPO3 v13,
see :ref:`breaking-102924-1706178654`.

The following has been removed:

*   The database field :sql:`fe_users.tx_extbase_type` and its TCA definition
*   The TCA setting :php:`$GLOBALS['TCA']['fe_users']['ctrl']['type']`, which
    pointed to this field
*   The record type :php:`Tx_Extbase_Domain_Model_FrontendUser` of
    :sql:`fe_users`
*   The language file
    :file:`EXT:extbase/Resources/Private/Language/locallang_db.xlf`

Single Table Inheritance itself is still available in Extbase for any table
that has a type field, including :sql:`fe_users`.


Impact
======

The table :sql:`fe_users` has no record types by default anymore.

If an Extbase model is mapped to :sql:`fe_users` with a :php:`recordType` and
no type field is configured in TCA, Extbase ignores the :php:`recordType`
without an error. Repositories of this model then return **all** frontend users
instead of only those of the configured type, and new records are stored
without a type.

Custom code or TCA that uses :sql:`fe_users.tx_extbase_type` may cause SQL
errors or PHP warnings.

The database analyzer suggests removing the database field if no extension
defines it.


Affected installations
======================

TYPO3 installations with extensions that use the field
:sql:`fe_users.tx_extbase_type`, usually by adding an item to the field in
:file:`Configuration/TCA/Overrides/fe_users.php` and by setting
:php:`recordType` for a model in
:file:`Configuration/Extbase/Persistence/Classes.php`.


Migration
=========

Extensions that need record types for frontend users have to define the type
field themselves. The order of the steps matters:

#.  Re-add the TCA definition in your own extension first, as shown below. Keep
    the field name, so that existing records keep their type.
#.  Update TYPO3 and flush the caches.
#.  Check in the database analyzer that :sql:`fe_users.tx_extbase_type` is not
    listed for removal. Only then remove unused fields.

.. attention::

    If the field is removed with the database analyzer before the TCA
    definition is in place, the stored record types are lost.

The database field is created automatically from the TCA definition, an entry
in :file:`ext_tables.sql` is not needed:

.. code-block:: php
    :caption: EXT:my_extension/Configuration/TCA/Overrides/fe_users.php

    use MyVendor\MyExtension\Domain\Model\Customer;
    use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

    ExtensionManagementUtility::addTCAcolumns('fe_users', [
        'tx_extbase_type' => [
            'exclude' => true,
            'label' => 'Record Type',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => 'Website User', 'value' => '0'],
                    ['label' => 'Customer', 'value' => Customer::class],
                ],
                'default' => '0',
            ],
        ],
    ]);
    $GLOBALS['TCA']['fe_users']['ctrl']['type'] = 'tx_extbase_type';
    $GLOBALS['TCA']['fe_users']['types'][Customer::class]
        = $GLOBALS['TCA']['fe_users']['types']['0'];
    ExtensionManagementUtility::addToAllTCAtypes('fe_users', 'tx_extbase_type');

If existing records use the type :php:`Tx_Extbase_Domain_Model_FrontendUser`,
add it to the items and types as well, or change these records to the type `0`.

If several extensions share the field, define it in one of them and only add
items and types in the others.

Models that are mapped to :sql:`fe_users` without a :php:`recordType` need no
changes.

.. index:: Database, TCA, NotScanned, ext:extbase
