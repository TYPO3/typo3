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

What is not covered
-------------------

*   Changes to a child in the default language after it has been copied, to its
    title, the crop of a file reference or its visibility for example, are not
    applied to its copies and localizations in the translations. They keep the
    values the child had when it was copied.

*   Children that are copied or localized when their parent is localized are
    hidden if the child table uses :php:`ctrl['hideAtCopy']`. Children added
    to the default language later are copied with the visibility of their
    original. Since editors cannot change children of a field using
    :php:`'l10n_mode' => 'exclude'` in a translation, set
    :typoscript:`TCEMAIN.table.<tableName>.disableHideAtCopy = 1` in page
    TSconfig for such child tables.

..  index:: Backend, Database, TCA, ext:core
