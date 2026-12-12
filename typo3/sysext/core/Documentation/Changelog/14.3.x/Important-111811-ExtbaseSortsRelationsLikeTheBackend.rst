..  include:: /Includes.rst.txt

..  _important-111811-1798026998:

=============================================================
Important: #111811 - Extbase sorts relations like the backend
=============================================================

See :issue:`111811`

Description
===========

Extbase now returns 1:n relations of a domain object in the same order as the
backend and :php:`\TYPO3\CMS\Core\Database\RelationHandler`, in the live
workspace as well as in a workspace.

Relations stored as comma-separated list
    Without :php:`'foreign_default_sortby'`, the related objects follow the
    order of the list, as sorted by an editor. Before, they were returned in
    the order the database happened to return them, which is usually the order
    of their uids, but is not defined at all on PostgreSQL. As Extbase writes
    the list back in the order of the object storage, persisting such a
    relation could also overwrite the order chosen in the backend.

Inline relations with :php:`'foreign_field'`
    Without :php:`'foreign_sortby'` and :php:`'foreign_default_sortby'`, the
    children are sorted by the :php:`'sortby'` field of their table, or by its
    :php:`'default_sortby'` if it has none. Before, Extbase did not sort them.
    When Extbase adds a child to such a relation or moves it, it now writes the
    position into the :php:`'sortby'` field of the child table, as
    :php:`\TYPO3\CMS\Core\DataHandling\DataHandler` does.

Positions written by Extbase
    When Extbase adds a child to a sorted inline relation or moves it, it now
    numbers all children of the relation from 1, as DataHandler does when the
    parent record is saved. Before, only the children following the change
    were numbered. Children sorted in steps of 256, as DataHandler sorts
    records created on their own, stayed before a child appended by Extbase.

Sorting in a workspace
    Children of an inline relation that are re-sorted in a workspace are now
    returned in the order of the workspace. Before, they kept their live order.
    Relations sorted by :sql:`uid` are not affected, as a record keeps its live
    uid when its version is published. The order of MM relations in a workspace
    is not changed.

Extensions that relied on the previous order of these relations get their
objects in a different order. To keep a specific order, configure
:php:`'foreign_sortby'` or :php:`'foreign_default_sortby'` for the relation in
TCA, or sort the objects in the domain model or the template.

..  index:: TCA, PHP-API, ext:extbase
