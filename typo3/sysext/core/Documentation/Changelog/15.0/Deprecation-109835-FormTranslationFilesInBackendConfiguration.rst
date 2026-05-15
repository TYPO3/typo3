..  include:: /Includes.rst.txt

..  _deprecation-109835-1791836074:

=====================================================================
Deprecation: #109835 - Form translationFiles in backend configuration
=====================================================================

See :issue:`109835`

Description
===========

The backend parts of the form configuration used to translate their labels
through a list of :yaml:`translationFiles`. Every string value was looked up in
these files as a "naked" translation key, for example
:yaml:`formEditor.elements.Text.label`.

The following :yaml:`translationFiles` options are deprecated:

*   :yaml:`prototypes.<prototypeName>.formEditor.translationFiles`
*   :yaml:`prototypes.<prototypeName>.formEngine.translationFiles`
*   :yaml:`prototypes.<prototypeName>.finishersDefinition.<finisherIdentifier>.FormEngine.translationFiles`
*   :yaml:`formManager.translationFiles`

The form configuration shipped with the Form Framework does not configure them
anymore. All its labels use translation references like
:yaml:`form.database:formEditor.elements.Text.label` now, see
:ref:`feature-109835-1747307001`.

The frontend translation of a form is not affected. The option
:yaml:`renderingOptions.translation.translationFiles` of the :yaml:`Form`
element and of a form definition is not deprecated.

Impact
======

Values that are not a translation reference are still looked up as naked keys
in the configured :yaml:`translationFiles` and, as a fallback, in
:file:`EXT:form/Resources/Private/Language/Database.xlf`. The fallback applies
whether or not a :yaml:`translationFiles` option is configured, so a custom
form configuration that reuses naked keys of the core keeps its labels.

Configuring one of the deprecated options triggers a deprecation level log
entry, and so does a naked key that is resolved through
:file:`EXT:form/Resources/Private/Language/Database.xlf`. Both will stop
working in TYPO3 v16.

Affected installations
======================

Installations with a custom form configuration that sets one of the deprecated
:yaml:`translationFiles` options, or that uses naked translation keys in the
backend parts of the configuration, for example in the :yaml:`formEditor`
section of a form element.

Migration
=========

Replace naked translation keys by translation references and remove the
deprecated :yaml:`translationFiles` options:

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Form/MyFormSetup.yaml

    # Before
    prototypes:
      standard:
        formEditor:
          translationFiles:
            20: 'EXT:my_extension/Resources/Private/Language/Backend.xlf'
        formElementsDefinition:
          MyElement:
            formEditor:
              label: formEditor.elements.MyElement.label
              editors:
                200:
                  label: formEditor.elements.FormElement.editor.label.label

    # After
    prototypes:
      standard:
        formElementsDefinition:
          MyElement:
            formEditor:
              label: 'my_extension.backend:formEditor.elements.MyElement.label'
              editors:
                200:
                  label: 'form.database:formEditor.elements.FormElement.editor.label.label'

..  index:: YAML, NotScanned, ext:form
