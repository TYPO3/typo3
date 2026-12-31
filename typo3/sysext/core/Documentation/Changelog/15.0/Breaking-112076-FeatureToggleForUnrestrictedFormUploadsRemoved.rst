..  include:: /Includes.rst.txt

..  _breaking-112076-1798722313:

========================================================================
Breaking: #112076 - Feature toggle for unrestricted form uploads removed
========================================================================

See :issue:`112076`

Description
===========

The feature toggle
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.form.allowUnrestrictedFileUploadMimeTypes']`
has been removed. It was introduced as a temporary measure to restore the
insecure behavior of EXT:form, where an empty :yaml:`allowedMimeTypes` list of a
:yaml:`FileUpload` or :yaml:`ImageUpload` form element was treated as "no
restriction".

The toggle is removed from :file:`config/system/settings.php` when the install
tool is accessed or the upgrade wizards are executed on the command line.

Impact
======

File uploads are always refused for :yaml:`FileUpload` and :yaml:`ImageUpload`
form elements with an empty or missing :yaml:`allowedMimeTypes` list.

Affected installations
======================

Installations that enabled the feature toggle and use forms with upload elements
that do not configure :yaml:`allowedMimeTypes`.

The extension scanner reports array access to the removed feature toggle. Form
definitions and checks with :php:`Features->isFeatureEnabled()` are not
detected.

Migration
=========

Configure at least one allowed MIME type for each :yaml:`FileUpload` and
:yaml:`ImageUpload` element, ideally before upgrading:

..  code-block:: yaml

    type: FileUpload
    identifier: fileupload-1
    properties:
      allowedMimeTypes:
        - application/pdf
        - image/jpeg

..  index:: Frontend, LocalConfiguration, YAML, PartiallyScanned, ext:form
