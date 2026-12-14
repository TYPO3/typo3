..  include:: /Includes.rst.txt

..  _important-111132-1797254794:

=============================================================================
Important: #111132 - Undelete restores only children deleted at the same time
=============================================================================

See :issue:`111132`

Description
===========

Deleting a record with :php-short:`\TYPO3\CMS\Core\DataHandling\DataHandler`
also deletes its children in relations of type :php:`'inline'` and
:php:`'file'`. Restoring the record, for example in the "Recycler" module or
with the :php:`undelete` command of the DataHandler, restored all deleted
children still pointing to it. This included children an editor had deleted
on purpose before the parent was deleted, so content removed for a reason came
back without notice.

The :php:`undelete` command now only restores the children that were deleted
together with the parent. A delete writes the same timestamp
(:php:`ctrl['tstamp']`) to a record and to all children it deletes along with
it, so only children with the same timestamp as the restored record are
restored. Children deleted before the parent stay deleted, and can still be
restored on their own.

This also applies to records deleted before this change, no migration is
needed.

Limitations
-----------

*   A child deleted on its own within the same second as its parent is
    restored together with it.

*   Children of tables without a timestamp column, or of a parent table
    without one, are all restored, as before.

*   Inline relations stored in an MM table and relations within FlexForm
    fields are not restored by the :php:`undelete` command, as before.

Possible future solutions
-------------------------

An exact solution needs a schema change and is therefore not part of this
bugfix.

All records deleted within one DataHandler run share the same correlation
scope, which is written to :sql:`sys_history`. Storing this scope on the
deleted record itself would identify a deletion exactly, independent of the
time it took. The :php:`undelete` command could then restore only the
children deleted with the same scope, and the "Recycler" module could offer
to restore a whole deletion as one unit.

Resolving the deletion from the :sql:`sys_history` entries alone is not
sufficient:

*   The history entries are removed by the "Table garbage collection"
    scheduler task after 30 days by default, while the "Recycler" cleaner task
    keeps deleted records for 180 days by default. Records deleted earlier
    would be restored without their children.

*   A correlation scope covers every record of a DataHandler run, not only the
    children of the restored record. Restoring one of several records deleted
    together, for example by deleting multiple content elements at once in the
    "List" module, would restore all of them.

..  index:: Backend, Database, ext:core
