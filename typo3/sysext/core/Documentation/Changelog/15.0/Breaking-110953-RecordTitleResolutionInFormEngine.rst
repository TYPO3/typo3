..  include:: /Includes.rst.txt

..  _breaking-110953-1791441212:

==================================================================
Breaking: #110953 - Record title resolution in the backend changed
==================================================================

See :issue:`110953`

Description
===========

FormEngine now resolves record titles the same way as
:php:`\TYPO3\CMS\Backend\Utility\BackendUtility::getRecordTitle()`. This
changes the user function configured with `label_userFunc` and the FormEngine
data provider :php:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle`.
In addition, :php:`BackendUtility::getRecordTitle()` no longer accepts a record
object of another table.

User function "label_userFunc"
------------------------------

The user function configured with the TCA option `label_userFunc`, also when
defined per record type, receives the record as :php:`$parameters['row']`.
Previously, the record differed depending on where the title was resolved:

*   :php:`BackendUtility::getRecordTitle()`, used for example in the list
    module, passed the unprocessed database row.
*   FormEngine passed its processed record, in which for example values of
    `select` and `group` fields are arrays and values of `datetime` fields
    are :php:`\DateTimeInterface` objects.

The user function now always receives the unprocessed record, with values
as stored in the database. This also applies to records of the site
configuration, whose values are passed as stored in the site configuration.
New records, which are not yet persisted, have a uid starting with `NEW`.

The FormEngine specific option `formattedLabel_userFunc` is not affected and
still receives the record of FormEngine as before.

Data provider "TcaRecordTitle"
------------------------------

The following protected methods of
:php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle` have been
removed:

*   :php:`getRecordTitleByLabelProperties()`
*   :php:`getRecordTitleForField()`
*   :php:`getRecordTitleForRadioType()`
*   :php:`getRecordTitleForInlineType()`
*   :php:`getRecordTitleForSelectType()`
*   :php:`getRecordTitleForCountryType()`
*   :php:`getRecordTitleForGroupType()`
*   :php:`getRecordTitleForFolderType()`
*   :php:`getRecordTitleForCheckboxType()`
*   :php:`getRecordTitleForStandardTextField()`
*   :php:`getRecordTitleForDatetimeType()`
*   :php:`getRecordTitleForPasswordType()`
*   :php:`getLanguageService()`

The class has a constructor with a required argument now. In addition, it
requires the unprocessed record :php:`$result['rawRecord']`, which is provided
by the data provider
:php:`\TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRawRecord`.

The label options `label`, `label_alt`, `label_alt_force`, `label_userFunc`
and `label_userFunc_options` are taken from the TCA schema in
:php:`$result['tcaSchemata']`, including the configuration of the record
type. Changes of these options in :php:`$result['processedTca']['ctrl']` by
custom data providers are no longer evaluated. Only `formattedLabel_userFunc`
is still read from :php:`$result['processedTca']`.

Record objects of another table
-------------------------------

:php:`BackendUtility::getRecordTitle()` throws an
:php:`\InvalidArgumentException`, if a record object of another table than
the given one is passed. Previously, the title was silently resolved with the
label configuration of the given table.

Impact
======

User functions configured with `label_userFunc` that access values of the
processed FormEngine record, for example :php:`$parameters['row']['field'][0]`
for a `select` field, no longer get the expected value in FormEngine. This
may lead to wrong record titles or PHP errors.

Calling one of the removed methods from a class extending
:php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle` results
in a PHP fatal error. Instantiating the class without constructor arguments
results in a PHP error as well. Custom form data groups that contain
:php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle`, but
not :php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRawRecord`,
throw an exception.

Label options changed in :php:`$result['processedTca']['ctrl']` by custom data
providers no longer affect the record title in FormEngine.

Calling :php:`BackendUtility::getRecordTitle()` with a table name and a record
object of another table throws an exception.

Affected installations
======================

Installations are affected, which

*   use `label_userFunc` in TCA or site configuration TCA with a user
    function that relies on processed values of FormEngine,
*   extend or XCLASS
    :php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle`,
    instantiate it manually or use it in a custom form data group,
*   change label options in :php:`$result['processedTca']['ctrl']` with a
    custom form data provider,
*   call :php:`BackendUtility::getRecordTitle()` with a table name that does
    not match the table of the given record object.

The extension scanner does not detect these usages.

Migration
=========

Read the values in user functions configured with `label_userFunc` as stored
in the database, for example:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Backend/RecordTitle.php

    // Before
    $type = $parameters['row']['type'][0] ?? '';
    // After
    $type = $parameters['row']['type'] ?? '';

In TYPO3 v14, the user function receives the processed record in FormEngine
and the unprocessed record elsewhere, e.g. in the list module. A user function
that must support TYPO3 v14 and v15 therefore has to handle both formats:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Backend/RecordTitle.php

    use TYPO3\CMS\Core\Information\Typo3Version;

    $type = $parameters['row']['type'] ?? '';
    // @todo Remove when dropping support for TYPO3 v14
    if ((new Typo3Version())->getMajorVersion() < 15 && is_array($type)) {
        $type = $type[0] ?? '';
    }

Use the TCA options `label_userFunc` or `formattedLabel_userFunc` instead of
extending :php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle`.
Retrieve the data provider from the dependency injection container instead of
instantiating it manually. Add
:php-short:`\TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRawRecord` to
custom form data groups, before the data providers that process the record
values, as done in the form data group `tcaDatabaseRecord`.

Configure label options in TCA, per record type where needed, instead of
changing them in :php:`$result['processedTca']['ctrl']` at runtime.

Pass the table of the record object to
:php:`BackendUtility::getRecordTitle()`:

..  code-block:: php

    $title = BackendUtility::getRecordTitle($record->getMainType(), $record);

See also the :ref:`Important entry <important-110953-1791407734>`.

..  index:: Backend, PHP-API, TCA, NotScanned, ext:backend
