..  include:: /Includes.rst.txt

..  _important-78961-1792142682:

=============================================================================
Important: #78961 - Extbase deletes the former child of a one-to-one relation
=============================================================================

See :issue:`78961`

Description
===========

A one-to-one relation can be stored in the child record, which points to its
parent through a foreign field. In TCA, this is a field of type
:php:`file` or :php:`inline` with :php:`maxitems` set to :php:`1`.

When the property of such a relation is set to :php:`null` or to another
object, Extbase now deletes the record of the former child, as FormEngine
does. Before, the former child stayed attached to the parent and was loaded
again with the next request. This happens with and without
:php:`#[Cascade('remove')]` on the property.

Moving a child to another object keeps the record. The child record is pointed
to the new parent, in whichever order the objects are persisted.

The column of the parent now holds the number of children, :php:`1` or
:php:`0`, instead of the uid of the child.

A record of a table with a delete field is flagged as deleted. A record of a
table without a delete field is deleted permanently.

To keep a child, hand it over to another object instead of setting the
property to :php:`null`.

Records written by Extbase before this change are not cleaned up. A parent
may still have a former child attached, or more than one child although
:php:`maxitems` is :php:`1`. The backend shows these children, and they can be
removed there.

Relations stored in the column of the parent, such as :php:`select` or
:php:`group` fields, are not affected.

..  index:: PHP-API, ext:extbase
