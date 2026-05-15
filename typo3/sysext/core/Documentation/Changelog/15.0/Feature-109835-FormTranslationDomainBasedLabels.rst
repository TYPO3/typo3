..  include:: /Includes.rst.txt

..  _feature-109835-1747307001:

=============================================================
Feature: #109835 - Form translation using domain-based labels
=============================================================

See :issue:`109835`

Description
===========

The Form Framework now uses the domain-based translation syntax for all backend
labels in its YAML configuration. Instead of relying on an indirect
:yaml:`translationFiles` lookup, labels directly reference their translation
domain:

..  code-block:: yaml

    label: 'form.database:formEditor.elements.Text.label'

Here :yaml:`form.database` maps to
:file:`EXT:form/Resources/Private/Language/Database.xlf`, and the part after the
colon is the translation key.

Labels in the backend parts of the form configuration (form editor, form manager
and the finisher settings of the form content element) are translated when they
are a translation reference: either the domain-based syntax or a full
:yaml:`LLL:EXT:` reference. Other values, like CSS classes, file paths or
identifiers, are left untouched.

Third-party extensions can follow the same pattern by referencing the
translation domain of their own label files in their form YAML files.

Impact
======

Form YAML configuration becomes more explicit and easier to understand. Extension
authors no longer need to configure :yaml:`translationFiles`, which is
deprecated, see :ref:`deprecation-109835-1791836074`.

..  index:: YAML, ext:form
