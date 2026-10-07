..  include:: /Includes.rst.txt

..  _important-110953-1791407734:

====================================================
Important: #110953 - Unified record title resolution
====================================================

See :issue:`110953`

Description
===========

The title of a record is defined by the TCA options `label`, `label_alt`,
`label_alt_force` and `label_userFunc`, which can also be defined per record
type. Previously, the backend resolved record titles in two different ways:
:php-short:`\TYPO3\CMS\Backend\Utility\BackendUtility::getRecordTitle()`,
used for example in the list module, workspaces and the record history,
and an own implementation in FormEngine, used for the editing header and the
headers of inline records. Both formatted field values differently, so the
same record could show different titles.

Both now use the same internal implementation, which formats the field values
with :php:`BackendUtility::getProcessedValue()`. In FormEngine, the field
configuration is taken from the schema of the record. Records with a custom
schema, for example in the site configuration, therefore show the labels of
their static `select` and `radio` items. Relations to other records are
still resolved based on the global TCA.

Record titles in FormEngine are now resolved the same way as by
:php:`BackendUtility::getRecordTitle()`, based on the unprocessed record
values provided by FormEngine as :php:`$result['rawRecord']`. This applies to
the label fields and the `foreign_label` and `symmetric_label` fields of
inline records. Some titles in FormEngine change accordingly:

*   Fields of type `language` show the title of the language.
*   Checkboxes with a single item or without items show "Yes" or "No",
    respecting the `invertStateDisplay` item option. A checkbox used as
    `label` therefore no longer falls back to `label_alt`.
*   The value `0` of a field is used as title, and does no longer fall back
    to `label_alt`.
*   Fields of type `country` without the option `labelField` show the
    localized name of the country.
*   Related records of `inline` and `file` fields show the titles of all
    related records.
*   Texts are cropped to 200 characters.
*   Fields of type `flex` show the text of their values.
*   Item labels of `select`, `radio` and `check` fields are taken from the
    TCA and the page TSconfig `TCEFORM` options `altLabels` and `addItems` of
    select fields, but no longer from item modifications specific to
    FormEngine, for example `removeItems`.
*   The hooks
    :php:`$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_befunc.php']['preProcessValue']`
    and :php:`['postProcessValue']` are applied.

The user function configured with `label_userFunc` now receives the
unprocessed record in FormEngine as well, see
:ref:`breaking-110953-1791441212`. The FormEngine specific
`formattedLabel_userFunc` is not affected and still receives the record of
FormEngine as :php:`$parameters['row']`, as before.

:php:`BackendUtility::getRecordTitle()` now evaluates, as FormEngine does:

*   The field configuration of the record type, including `columnsOverrides`.
*   The page TSconfig `TCEFORM` options `altLabels` and `addItems` of select
    fields, based on the `pid` of the record.
*   HTML tags are only stripped from fields like `text`, but no longer from
    `input` fields configured in `label_alt`, so a value like `a<b` is kept.

In addition, :php:`BackendUtility::getRecordTitle()` and FormEngine:

*   Fall back to `label_alt`, if the `label` field is a relation field
    without related records, instead of showing "N/A". The hook
    :php:`['postProcessValue']` receives an empty value in this case.
*   Show the titles of records related by a `select` field with
    `foreign_table` also for records that are not yet persisted.

:php:`BackendUtility::getProcessedValue()`, used for example for the columns
of the list module and the record history, now evaluates the option
`labelField` of fields of type `country`, and shows unknown country codes as
stored. Fields of type `select` with `foreign_table` and without `MM` show the
titles of the related records also if no record uid is given, instead of
their uids.

..  index:: Backend, PHP-API, TCA, ext:backend
