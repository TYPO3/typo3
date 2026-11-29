..  include:: /Includes.rst.txt

..  _feature-96285-1795937047:

==============================================
Feature: #96285 - Mail logo for system emails
==============================================

See :issue:`96285`

Description
===========

A new setting :php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['logo']` allows to
define a logo, given as :file:`EXT:` path or URL, which is used in the header
of system emails based on the :file:`SystemEmail` layout.

The setting takes precedence over the backend login logo
(:php:`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['backend']['loginLogo']`),
which remains the fallback if no mail logo is set.

The logo can also be set per site with the site setting :yaml:`email.logo` of
the :guilabel:`Email Configuration` site set. It takes precedence over the
global setting, which is used if the site setting is empty.

The logo is shown 150 pixels wide, its height follows the aspect ratio of the
image.

Many email clients do not display SVG images. A raster image such as PNG or
JPG should therefore be preferred.

If the configured logo can not be resolved, it is ignored and the logo
resolution falls back as described above. For custom code, the logo can be
set with :php:`FluidEmail->setLogo()`.

Impact
======

System emails can now show a logo suitable for email clients, independent of
the logo shown on the backend login. Without the setting, the previous logo
resolution is unchanged.

..  index:: LocalConfiguration, Fluid, ext:core
