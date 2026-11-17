..  include:: /Includes.rst.txt

..  _breaking-111471-1794910459:

==========================================================================
Breaking: #111471 - Setting excludeForPackaging moved to Extension Manager
==========================================================================

See :issue:`111471`

Description
===========

The setting
:php:`$GLOBALS['TYPO3_CONF_VARS']['EXT']['excludeForPackaging']` has been
moved to the extension configuration of the Extension Manager, as
:php:`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['extensionmanager']['excludeForPackaging']`.
The Extension Manager was its only consumer: it excludes matching files and
folders when an extension is downloaded as ZIP archive.

The section :php:`$GLOBALS['TYPO3_CONF_VARS']['EXT']` is gone with it.

The upgrade migrates a custom value in :file:`config/system/settings.php`.
The setting can now be changed in the Install Tool under
:guilabel:`Settings > Extension Configuration > extensionmanager`.

Impact
======

Extensions that read
:php:`$GLOBALS['TYPO3_CONF_VARS']['EXT']['excludeForPackaging']` no longer
find it.

Affected installations
======================

Extensions that read the setting. The extension scanner reports them.

Installations that set the option in :file:`config/system/additional.php`,
which the upgrade does not migrate.

Migration
=========

Read the setting with
:php:`GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('extensionmanager', 'excludeForPackaging')`
instead.

Move an assignment in :file:`config/system/additional.php` to
:php:`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['extensionmanager']['excludeForPackaging']`.

..  index:: LocalConfiguration, FullyScanned, ext:extensionmanager
