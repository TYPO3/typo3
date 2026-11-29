.. include:: /Includes.rst.txt

.. _important-111614-1795950000:

================================================================================
Important: #111614 - Extbase ignores template paths and persistence in FlexForms
================================================================================

See :issue:`111614`

Description
===========

Extbase merges the FlexForm values of a plugin content element into the
configuration of the plugin. FlexForm values are editable by backend users,
while Fluid templates and the storage configuration are defined by
integrators.

Extbase no longer takes the Fluid root paths
:typoscript:`view.templateRootPaths`, :typoscript:`view.partialRootPaths` and
:typoscript:`view.layoutRootPaths` and any :typoscript:`persistence`
configuration, for example :typoscript:`persistence.storagePid`, from FlexForm
values. They must be configured in TypoScript. The storage folder of a plugin
can still be selected by editors with the "Record Storage Page" field of the
content element. :typoscript:`settings` and other :typoscript:`view`
configuration are still taken from FlexForm values.

The login plugin of EXT:felogin additionally ignores the FlexForm values of
:typoscript:`settings.email`, :typoscript:`settings.email_from` and
:typoscript:`settings.email_fromName`. The templates and the sender of the
password recovery mail are only configured in TypoScript.

Extensions that deliberately offer Fluid root paths or :typoscript:`persistence`
configuration in the FlexForm of a plugin can take them from the original
FlexForm configuration in a listener of the PSR-14 event
:php:`\TYPO3\CMS\Extbase\Event\Configuration\BeforeFlexFormConfigurationOverrideEvent`.
The listener should only accept known values and never use a FlexForm value
as a template path.

.. index:: Frontend, FlexForm, PHP-API, NotScanned, ext:extbase
