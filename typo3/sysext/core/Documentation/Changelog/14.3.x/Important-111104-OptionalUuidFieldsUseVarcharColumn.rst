..  include:: /Includes.rst.txt

..  _important-111104-1797330000:

=======================================================================
Important: #111104 - Optional UUID fields use a VARCHAR database column
=======================================================================

See :issue:`111104`

Description
===========

Since :ref:`breaking-103141-1733501374`, the database column of a TCA field of
type :php:`'uuid'` is created with the Doctrine DBAL type :php:`GUID`. This also
applied to fields configured with :php:`'required' => false`. Such fields store
an empty string if no UUID is set, which the native :sql:`UUID` type of
PostgreSQL rejects. Creating a record without a UUID failed with a database
error.

The column of an optional field is now created as
:sql:`VARCHAR(36) DEFAULT '' NOT NULL`. Required fields, which is the default for
this type, keep using the :php:`GUID` type.

For existing installations, the database analyzer suggests changing the columns
of optional UUID fields. Stored values are kept.

Columns defined explicitly in an :file:`ext_tables.sql` file are not affected.

..  index:: Database, TCA, ext:core
