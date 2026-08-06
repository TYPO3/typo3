..  include:: /Includes.rst.txt

..  _important-108236-1796832415:

========================================================================
Important: #108236 - Form select ViewHelper accepts PHP enums as options
========================================================================

See :issue:`108236`

Description
===========

The Fluid ViewHelper :html:`<f:form.select>` now accepts the cases of a
PHP enum as :html:`options` without :html:`optionValueField` and
:html:`optionLabelField`. Before, it failed with the exception
"No identifying value for object".

Each enum case renders as one option:

*   A backed enum uses its backing value as option value.
*   A pure enum uses its name as option value.
*   Both use the name of the case as option label.

This is the same value that is already resolved for a bound enum property,
so the option of the current property value is preselected.
:html:`optionValueField` and :html:`optionLabelField` still override these
defaults, for example to show a translated label.

The argument :html:`options` also accepts the fully qualified class name of
an enum. The ViewHelper then uses all cases of that enum as options. A string
that is not the class name of an existing enum throws an
:php:`\TYPO3Fluid\Fluid\Core\ViewHelper\InvalidArgumentValueException`.

..  code-block:: html
    :caption: Example of an enum as options

    <f:form.select property="role" options="{roles}" />

    <f:form.select property="role" options="\MyVendor\MyExtension\Enum\Role" />

Here, :html:`{roles}` holds the result of :php:`Role::cases()`.

..  index:: Fluid, NotScanned, ext:fluid
