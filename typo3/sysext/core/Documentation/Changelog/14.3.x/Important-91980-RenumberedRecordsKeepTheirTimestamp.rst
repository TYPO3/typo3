..  include:: /Includes.rst.txt

..  _important-91980-1794558542:

===========================================================
Important: #91980 - Renumbered records keep their timestamp
===========================================================

See :issue:`91980`

Description
===========

The field configured as :php:`$GLOBALS['TCA'][$table]['ctrl']['tstamp']`
holds the time a record was last modified. TYPO3 updates it when a
value of the record changes, or when the record changes its position: it is
moved, or reordered among its siblings.

The timestamp is not updated when a record is only renumbered, which means
its sorting value changes to make room for another record while its position
among its siblings stays the same. It is not updated either when a record is
written again with unchanged values.

This applies to:

*   Records on the same page whose sorting values are increased to make room
    for a record that is moved or inserted in between them. This was already
    the case before.

*   Children of an inline relation using :php:`'foreign_field'`, including
    file references, which DataHandler writes each time their parent record
    is saved. Before, the timestamp of all children was updated each time the
    parent record was saved, even when none of their values changed. Now, a
    child is only written when one of its values changes. Its timestamp is
    updated when it is attached to another parent, when one of its own values
    changes, or when it is moved to another position among the children. The
    children whose order relative to each other is kept are only renumbered
    and keep their timestamp.

*   Children of a 1:n relation persisted with Extbase. Before, Extbase updated
    the timestamp of each child it renumbered. Now, it follows the same rule
    as DataHandler.

Two limits apply to reordered children, because only their former and their
new order are known:

*   When two neighbouring children are swapped, the child that comes first
    afterwards counts as moved, no matter which of the two an editor dragged.

*   Children with equal former sorting values, for example :php:`0` after an
    import, have no known former order and count as not moved.

Code that needs to detect records with changed sorting values must not rely
on the timestamp field, but compare the sorting field itself.

..  index:: Database, TCA, ext:core, ext:extbase
