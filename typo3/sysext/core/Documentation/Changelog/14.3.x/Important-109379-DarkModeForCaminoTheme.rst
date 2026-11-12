..  include:: /Includes.rst.txt

..  _important-109379-1796193507:

===============================================
Important: #109379 - Dark mode for Camino theme
===============================================

See :issue:`109379`

Description
===========

Every color scheme of the Camino theme now has a dark variant. The new site
setting :yaml:`camino.darkLightToggle.type` adds a toggle to the page header
that lets visitors switch between light and dark mode.

The toggle is available as a single button or as a group of buttons, each with
two options (light, dark) or three options (light, system, dark). "System"
follows the setting of the operating system of the visitor. The choice is
stored in the browser.

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    camino:
      darkLightToggle:
        type: ThreeButtons

The header, the footer and content elements with an accented background keep
their colors in dark mode.

Visitors of sites using the Camino theme can choose a dark mode once the
toggle is enabled. Without the toggle, sites stay in light mode, so existing
sites are not affected.

..  index:: Frontend, ext:theme_camino
