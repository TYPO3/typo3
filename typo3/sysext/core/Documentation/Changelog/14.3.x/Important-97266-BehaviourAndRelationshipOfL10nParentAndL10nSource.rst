..  include:: /Includes.rst.txt

..  _important-97266-1795025430:

=============================================================================
Important: #97266 - Behaviour and Relationship of l10n_parent and l10n_source
=============================================================================

See :issue:`97266`

Description
===========

Every table that can be translated has a translation-related database field
pointing to its original, and most tables have a second one telling where its
content came from. Both are defined in the :php:`ctrl` section of its TCA, and
both are pointers: they store the uid of another record of the same table.
They look alike, but they answer two different questions:

:sql:`l10n_parent` - *"Which record am I a translation of?"*
    Configured as :php:`$GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField']`,
    named :sql:`l18n_parent` in :sql:`tt_content`. It points to the record
    in the default language this record translates, or is `0` if the record
    is not connected to any. It is what connects a translation to its
    original: frontend overlays, :php:`'l10n_mode'`, synchronized fields
    and the "connected" mode of the Layout module all rely on it. It always
    points to a record in the default language, never to another
    translation.

:sql:`l10n_source` - *"Where did my content come from?"*
    Configured as :php:`$GLOBALS['TCA'][$table]['ctrl']['translationSource']`,
    which is optional. Without it, only :sql:`l10n_parent` is evaluated.
    It points to the record whose content was used when this record was
    created: the record in the default language, a translation of it in
    another language, or any record copied in free mode. It describes the
    history of a record, not its relationship. DataHandler sets it when a
    record is localized or copied to another language.

As of this change, the backend applies one rule when it looks up the
translations of a record:

..  important::

    :sql:`l10n_parent` decides. :sql:`l10n_source` is only taken into
    account for records without a parent, which are copies in free mode.

This rule is implemented in
:php:`\TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository::getRecordTranslation()`
and :php:`getRecordTranslations()`. These methods are used, for example:

*   by the "localize" command of DataHandler, to prevent a second
    translation in the same language and to place the new translation after
    the previous one,

*   by DataHandler when localizing a record, to reuse existing translations
    of records referenced in select and group fields, and to find the
    translated parent of inline child records,

*   by the languages offered in the localization wizard and when localizing
    a record manually,

*   by the number of translations shown in the page module, the record
    list, the context menu and before deleting a record.

The list of content elements offered by the localization wizard of the page
module, and the content elements the Layout module shows as untranslated,
follow the same rule.

Previously, :sql:`l10n_source` took precedence over :sql:`l10n_parent`,
which resolved two valid situations wrongly:

*   An editor connects a translation to another record by changing its
    "Translation Original". The translation still counted for the record it
    had been created from. That record could not be translated again, while
    the record it is now connected to was offered for translation a second
    time, leading to two translations in the same language.

*   A translation is created from another translation, for example French
    from German. It was not recognized as translation of the record in the
    default language, so that record could be localized into French a second
    time.

Both situations now behave as expected.

The same rule applies when the :php:`inlineLocalizeSynchronize` command of
DataHandler synchronizes the translations of inline children. A translated
child whose "Translation Original" an editor changed to a record that is no
child of the parent record in the default language is no translation of the
child it was created from anymore. It is removed from the translated parent
record, and the child it was created from is localized again. Synchronizing
inline children through a data map, for example with
:php:`'allowLanguageSynchronization'`, is not changed and still prefers
:sql:`l10n_source`.

How the two translation fields play together
--------------------------------------------

The following table shows the combinations a record in a language other than
the default language can have. X is a record in the default language.

==================  =======================  =========================================
:sql:`l10n_parent`  :sql:`l10n_source`       The record is ...
==================  =======================  =========================================
X                   X                        a translation of X, created from X
X                   a translation of X       a translation of X, created from another
                                             translation of X (for example French
                                             from German)
X                   `0`                      a translation of X, created without
                                             DataHandler's "localize" command, for
                                             example by an import or a data map
X                   another record Z         a translation of X, created from Z and
                                             connected to X by an editor later on
`0`                 Z                        a copy of Z in free mode, not connected
                                             to any record
`0`                 `0`                      a record created directly in its
                                             language, not connected to any record
==================  =======================  =========================================

In the first four cases, the record is a translation of X, whatever
:sql:`l10n_source` says. Copies in free mode are not translations, but they
still count as a copy of Z, so that Z is not offered for copying into the same
language again.

What developers can rely on
---------------------------

*   A record in the default language should have at most one translation
    per language, identified by :sql:`l10n_parent`. Only the "localize"
    command of DataHandler checks this. Data maps, imports and changing
    "Translation Original" are not checked.

*   Localizing a translation into another language in connected mode, for
    example French from German, creates a translation of the same record in
    the default language. Its :sql:`l10n_parent` points to that record, its
    :sql:`l10n_source` to the German translation. DataHandler refuses the
    command if the record in the default language is already translated into
    French, as it does for any other localization.

*   Creating a translation through a data map only requires the language field
    and :sql:`l10n_parent`. Leaving :sql:`l10n_source` empty is valid and does
    not need to be fixed.

*   Changing :sql:`l10n_parent` in live moves a translation to another
    record. :sql:`l10n_source` is left as it is, and keeps telling where the
    content originally came from. For workspaces, see below.

*   Code querying translations should do the same: match
    :sql:`l10n_parent`, and match :sql:`l10n_source` only for records with
    :sql:`l10n_parent = 0`. Using :php:`LocalizationRepository` already does
    so, including the workspace overlay.

Workspaces
----------

In a workspace, the translations of a record are looked up with the
workspace overlay applied. A translation counts for the record the
:sql:`l10n_parent` of its live record points to, as publishing a workspace
keeps the :sql:`l10n_parent` of the live record. Changing "Translation
Original" of a translation in a workspace does not connect it to another
record, neither within the workspace nor after publishing.

Language, page and :sql:`l10n_source` are taken from the workspace version.
A translation moved to another page in a workspace is found on its new page,
and is returned by the uid of its live record.

Existing data and extensions
----------------------------

Existing records do not need to be migrated. For records whose
:sql:`l10n_source` differs from their :sql:`l10n_parent`,
:php:`LocalizationRepository::getRecordTranslation()` and
:php:`getRecordTranslations()` now return different results than before:
such a record is returned as translation of the record its
:sql:`l10n_parent` points to, and no longer as translation of the record its
:sql:`l10n_source` points to.

Extensions that look up translations themselves should follow the rule above,
or use :php:`LocalizationRepository` instead.

Custom implementations of
:php:`\TYPO3\CMS\Backend\Localization\LocalizationHandlerInterface` which
check whether a record has been translated already should look up the
existing translation through the default language record the source record is
connected to, as
:php:`\TYPO3\CMS\Backend\Localization\ManualLocalizationHandler` does.
When translating from another language than the default language, the
existing translation is a translation of that default language record, and is
not found by the uid of the source record.

..  index:: Backend, Database, TCA, ext:backend, ext:core
