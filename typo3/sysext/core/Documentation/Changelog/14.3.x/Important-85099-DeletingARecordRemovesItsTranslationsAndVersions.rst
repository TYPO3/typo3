..  include:: /Includes.rst.txt

..  _important-85099-1796457600:

===========================================================================
Important: #85099 - Deleting a record removes its translations and versions
===========================================================================

See :issue:`85099`

Description
===========

Deleting a record with the DataHandler deletes the records that depend on
it as well, the same way inline children are deleted along with their
parent record:

*   Deleting a record in the default language deletes all its translations.
    A backend user therefore needs access to every language the record is
    translated into.
*   Deleting a live record discards all its versions in workspaces,
    including translations that only exist in a workspace. A backend user
    needs access to these workspaces, unless the record is deleted along
    with its page.
*   Deleting a page in the default language deletes its translations, its
    subpages and all records on these pages, including translations whose
    record in the default language is missing or located on another page.
    New records that only exist in a workspace are discarded as well.

Deleting a page now checks the access to all languages of the page before
anything is deleted. A user without access to one of these languages gets a
single error message, "Attempt to delete page which has prohibited
localizations", and neither the page nor any record on it is deleted. Before,
the records on the page were processed first, which logged one error per
record. Translations in the languages a user has access to can still be
deleted one by one.

A user who may delete a page also deletes the translations and inline
children of the records on it, without the permission to edit content on the
page. Before, each of them logged an error, but was deleted along with the
translated page anyway, or remained on the deleted page if there was no
translated page.

A user who may delete a page in live also discards the workspace versions of
the records on it, even without access to these workspaces. Before, each of
these versions logged an error and remained in the workspace without a live
record.

Each record is deleted exactly once. Translations of records on a deleted
page, and inline children stored in the same table as their parent, were
deleted a second time before, which added duplicate entries to the record
history and the system log. New records of a workspace on a page deleted in
live remained in the workspace without a live page.

..  index:: Backend, ext:core
