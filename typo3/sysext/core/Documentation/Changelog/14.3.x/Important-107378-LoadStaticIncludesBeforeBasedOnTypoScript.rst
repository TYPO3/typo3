..  include:: /Includes.rst.txt

..  _important-107378-1797459600:

===================================================================
Important: #107378 - Load static includes before basedOn TypoScript
===================================================================

See :issue:`107378`

Description
===========

A TypoScript record (:sql:`sys_template`) that is included by another record
via the field :sql:`basedOn` can have static includes and further
:sql:`basedOn` records of its own. These are now always loaded before the
constants and setup of the record itself, so the record can override them. This
is the same order as for TypoScript records that are directly part of the
rootline.

Previously, the order was reversed as soon as the constants or setup of such a
record contained a condition or an :typoscript:`@import`. Values of the static
includes and of the nested :sql:`basedOn` records then replaced the values of
the record itself.

For example, a record included via :sql:`basedOn` has a static include that
sets :typoscript:`plugin.tx_example.settings.limit = 10`, and contains this
setup:

..  code-block:: typoscript

    plugin.tx_example.settings.limit = 20

    [tree.level > 1]
        plugin.tx_example.settings.layout = compact
    [global]

The resulting limit is now `20`. Previously, it was `10`.

Installations that use :sql:`basedOn` should check the result in the
:guilabel:`Active TypoScript` backend module. Values in such records that had
no effect before are now applied, and have to be removed if they are not wanted.

..  index:: TypoScript, ext:core
