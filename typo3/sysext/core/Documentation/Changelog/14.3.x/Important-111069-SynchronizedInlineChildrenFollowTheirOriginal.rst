..  include:: /Includes.rst.txt

..  _important-111069-1795893072:

=======================================================================
Important: #111069 - Synchronized inline children follow their original
=======================================================================

See :issue:`111069`

Description
===========

An inline field of a translated record is synchronized with the record in the
default language if it uses :php:`'l10n_mode' => 'exclude'`, or
:php:`'allowLanguageSynchronization'` while the translation keeps the field in
sync with its parent. DataHandler then maintains the children of every
translation from the children of the default language record. This applies to
fields of type :php:`'inline'` and of type :php:`'file'`, live and in
workspaces, and for any number of translations.

Which children a translation receives
-------------------------------------

*   With :php:`'l10n_mode' => 'exclude'` and a child table with language
    support, each translation receives a copy of each child. The copy has the
    language of the translation and points to the child in the default language
    as its translation parent.

*   With :php:`'allowLanguageSynchronization'` and a child table with language
    support, each translation receives a localization of each child, like the
    "Localize" action of the inline field creates it.

*   With a child table without language support, each translation receives its
    own copy of each child, in both modes. The copy keeps a reference to its
    original in the field configured as :php:`ctrl['origUid']` of the child
    table, which DataHandler needs to tell the copies apart. Without
    :php:`origUid`, the copies are removed and created again whenever the field
    is synchronized.

A child that is added to or removed from the record in the default language is
added to or removed from every translation, and each translation owns exactly
one copy or localization of it.

Without synchronization, translations and their children are independent of
the default language. Children of a table without language support are not
copied to the translations then.

Values of the children
----------------------

Values submitted for a child in the default language together with its parent
record are applied to its copies in all translations. This includes the
visibility: hiding or showing the child in the default language hides or shows
its copies as well. The pointer to the parent, the sorting, the language fields
and nested inline relations are kept, they belong to each copy.

Localizations created by :php:`'allowLanguageSynchronization'` are translations
of their own. They keep their values, their title for example, when the child
in the default language is changed.

What is not covered
-------------------

*   Values are only applied to the copies when the child is submitted together
    with its parent, as the backend form of the parent does. Changing the child
    on its own, for example in the list module, does not change its copies.

*   Children that are copied or localized when their parent is localized are
    hidden if the child table uses :php:`ctrl['hideAtCopy']`. Children added
    to the default language later are copied with the visibility of their
    original. Since editors cannot change children of a field using
    :php:`'l10n_mode' => 'exclude'` in a translation, set
    :typoscript:`TCEMAIN.table.<tableName>.disableHideAtCopy = 1` in page
    TSconfig for such child tables.

*   Localizations created by :php:`'allowLanguageSynchronization'` keep their
    visibility when the child in the default language is hidden or shown.

..  index:: Backend, Database, TCA, ext:core
