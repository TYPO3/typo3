..  include:: /Includes.rst.txt

..  _breaking-107030-1796747406:

======================================================================
Breaking: #107030 - Localization options removed from overrideChildTca
======================================================================

See :issue:`107030`

Description
===========

The TCA options :php:`l10n_mode` and
:php:`['config']['behaviour']['allowLanguageSynchronization']` set for a
column of a child table via :php:`overrideChildTca` of an :php:`inline` or
:php:`file` field were only evaluated by FormEngine. The
:php-short:`\TYPO3\CMS\Core\DataHandling\DataHandler` does not evaluate
:php:`overrideChildTca`, and therefore never synchronized the values of
localized child records with their default language record.

For example, a column configured with :php:`'l10n_mode' => 'exclude'` and
:php:`'l10n_display' => 'defaultAsReadonly'` via :php:`overrideChildTca`
showed the value of the default language record as read-only in the backend
form of a translated child record, while the database kept a different value.

Both options are now removed from :php:`overrideChildTca` by a TCA migration.
This applies to :php:`overrideChildTca` set in :php:`columns`, in
:php:`columnsOverrides` of record types, in nested :php:`overrideChildTca`
and in FlexForm fields.

Impact
======

The options :php:`l10n_mode` and :php:`allowLanguageSynchronization` set in
:php:`overrideChildTca` are removed during TCA processing, and a message is
written to the deprecation log. The
:guilabel:`System > Upgrade > Check TCA Migrations` module lists the affected
configuration.

FormEngine no longer displays these columns as excluded from translation or
as synchronized with the default language, but as editable fields of the
localized child record, which reflects how the values are actually stored.

Affected installations
======================

Installations that set :php:`l10n_mode` or :php:`allowLanguageSynchronization`
for a column inside :php:`overrideChildTca`, for example via Content Blocks
collections.

Migration
=========

Set :php:`l10n_mode` or :php:`allowLanguageSynchronization` in the TCA of the
child table itself. The setting then applies to all records of the child
table, regardless of the parent field.

..  code-block:: php
    :caption: EXT:my_extension/Configuration/TCA/Overrides/tx_myextension_item.php

    $GLOBALS['TCA']['tx_myextension_item']['columns']['hidden']['l10n_mode'] = 'exclude';
    $GLOBALS['TCA']['tx_myextension_item']['columns']['hidden']['l10n_display'] = 'defaultAsReadonly';

    $GLOBALS['TCA']['tx_myextension_item']['columns']['title']['config']['behaviour']['allowLanguageSynchronization'] = true;

..  index:: Backend, TCA, NotScanned, ext:core
