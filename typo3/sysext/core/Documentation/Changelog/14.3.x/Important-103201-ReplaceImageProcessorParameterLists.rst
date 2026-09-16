..  include:: /Includes.rst.txt

..  _important-103201-1789591324:

============================================================
Important: #103201 - Replace image processor parameter lists
============================================================

See :issue:`103201`

Description
===========

Configuring
:php:`$GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_stripColorProfileParameters']`
now replaces the complete default parameter list. Previously, the local list
was merged by its numeric indexes and could retain trailing default parameters.
For example, configuring :php:`['-strip']` resulted in
:php:`['-strip', '*']`, which caused GraphicsMagick processing to fail.

Existing custom parameter lists now take effect unchanged. No configuration
change is required.

..  index:: LocalConfiguration, ext:core
