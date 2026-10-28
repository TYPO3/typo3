..  include:: /Includes.rst.txt

..  _important-111272-1796997947:

===============================================================
Important: #111272 - Keep UNSIGNED on DECIMAL and FLOAT columns
===============================================================

See :issue:`111272`

Description
===========

The parser for :file:`ext_tables.sql` files recognized the :sql:`UNSIGNED`
attribute for all numeric column types, but only the integer types kept it.
Columns of the types :sql:`DECIMAL`, :sql:`NUMERIC`, :sql:`FLOAT`,
:sql:`REAL` and :sql:`DOUBLE` declared as :sql:`UNSIGNED` were therefore
always created as signed columns.

The attribute is now kept for these types as well. This matches the columns
created for TCA fields of type :php:`'number'` with
:php:`'format' => 'decimal'`, which are created as
:sql:`DECIMAL ... UNSIGNED` already when :php:`'range' => ['lower' => ...]`
is set to :php:`0` or higher.

Only MySQL and MariaDB support :sql:`UNSIGNED` for these types. PostgreSQL
and SQLite are not affected.

..  code-block:: sql
    :caption: EXT:my_extension/ext_tables.sql

    CREATE TABLE tx_myextension_domain_model_product (
        price DECIMAL(10,2) UNSIGNED DEFAULT '0.00' NOT NULL
    );

Column definitions created on MySQL and MariaDB:

+------------------------+------------------+---------------------------+
| ext_tables.sql         | created before   | created now               |
+========================+==================+===========================+
| DECIMAL(10,2) UNSIGNED | DECIMAL(10,2)    | DECIMAL(10,2) UNSIGNED    |
+------------------------+------------------+---------------------------+
| DOUBLE UNSIGNED        | DOUBLE PRECISION | DOUBLE PRECISION UNSIGNED |
+------------------------+------------------+---------------------------+

Impact on existing installations
--------------------------------

On MySQL and MariaDB, the database analyzer in
:guilabel:`System > Maintenance > Analyze Database Structure` now suggests
changing existing columns that are declared :sql:`UNSIGNED` in an
:file:`ext_tables.sql` file but were created as signed columns so far.
The command :bash:`vendor/bin/typo3 extension:setup`, as well as activating
an extension in the Extension Manager, applies these changes automatically.

Because these columns were signed so far, they may contain negative values:

*   With a strict SQL mode, which is the default of MySQL and MariaDB, the
    change fails with an "Out of range value" error. The column stays signed
    and the analyzer keeps suggesting the change. When the change is applied
    automatically, TYPO3 does not report the failure.

*   Without a strict SQL mode, the change succeeds and the database server
    replaces all negative values with :sql:`0`. TYPO3 does not report this.

Since MySQL 8.0.17, :sql:`UNSIGNED` is deprecated for these column types and
MySQL issues a warning when such a column is created or changed. MariaDB
does not.

Recommendation
--------------

Integrators should check affected columns for negative values before the
database schema is updated, for example with:

..  code-block:: sql

    SELECT COUNT(*) FROM tx_myextension_domain_model_product WHERE price < 0;

Extension authors should remove :sql:`UNSIGNED` from :sql:`DECIMAL`,
:sql:`NUMERIC`, :sql:`FLOAT`, :sql:`REAL` and :sql:`DOUBLE` columns in their
:file:`ext_tables.sql` files, if negative values are valid for these columns.

..  index:: Database, ext:core
