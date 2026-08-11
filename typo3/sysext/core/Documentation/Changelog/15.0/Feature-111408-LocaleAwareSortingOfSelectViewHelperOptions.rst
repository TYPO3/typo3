..  include:: /Includes.rst.txt

..  _feature-111408-1786465980:

====================================================================
Feature: #111408 - Locale aware sorting of select ViewHelper options
====================================================================

See :issue:`111408`

Description
===========

The ViewHelpers :html:`<f:form.select>` and :html:`<f:form.countrySelect>` sort
their options by label if the argument :html:`sortByOptionLabel="true"` is set:

..  code-block:: html

    <f:form.select name="fruit" options="{options}" sortByOptionLabel="true" />
    <f:form.countrySelect name="country" sortByOptionLabel="true" />

Both ViewHelpers now sort with :php:`\Collator`, using the collation rules of
the current locale. Labels are ordered the way readers of that language
expect: :php:`"apple"` sorts before :php:`"Banana"`, and :php:`"Ärger"` sorts
next to :php:`"Arger"` instead of after :php:`"Zebra"`. Languages with their
own rules are respected as well, for example Swedish sorts :php:`"Ö"` after
:php:`"Z"`.

The locale is resolved from the site language in frontend context and from the
language of the backend user in backend context. For
:html:`<f:form.countrySelect>` the argument :html:`alternativeLanguage` takes
precedence, because it already selects the language the country names are
translated into:

..  code-block:: html

    <f:form.countrySelect
        name="country"
        alternativeLanguage="sv"
        sortByOptionLabel="true"
    />

Labels are still compared as strings and never numerically, so a label
:php:`"10"` sorts before a label :php:`"9"`.

Previously, the options were sorted with :php:`SORT_LOCALE_STRING` before
PHP 8.6 and with :php:`SORT_STRING` on PHP 8.6 and newer, which deprecates
:php:`SORT_LOCALE_STRING`. The order thus depended on the PHP version, on the
process locale (:php:`LC_COLLATE`), which TYPO3 only sets in frontend context,
and on the locales installed on the server. In all other cases the labels were
compared byte wise, which sorts all upper case letters before all lower case
ones and puts every character outside of ASCII behind :php:`"z"`.

Impact
======

Select fields rendered with :html:`sortByOptionLabel="true"` list their options
in the natural order of the current language, independent of the PHP version,
the process locale and the locales installed on the server.

The order of the rendered :html:`<option>` tags changes for labels containing
upper case letters or characters outside of ASCII. Tests of extensions that
assert the complete markup of such a select field may need to be adjusted.
For :html:`<f:form.select>`, the previous byte wise order can still be
achieved by sorting the options before passing them to the ViewHelper and
omitting :html:`sortByOptionLabel`.

..  index:: Fluid, Frontend, Backend, ext:fluid
