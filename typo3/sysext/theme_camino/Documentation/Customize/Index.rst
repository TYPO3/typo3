:navigation-title: Customize

..  include:: /Includes.rst.txt
..  _customizing-camino:

============================
Customizing the Camino theme
============================

..  contents::
    :depth: 1

..  _frontend-color-schemes:

Frontend color schemes
======================

There are four different color schemes to choose from.

..  _caramel-cream:

Caramel Cream
-------------

..  figure:: /Images/CustomizeCaramel.png
    :alt: Screenshot of the Caramel Cream color scheme

..  _ocean-breeze:

Ocean Breeze
------------

..  figure:: /Images/CustomizeOcean.png
    :alt: Screenshot of the Ocean breeze color scheme

..  _forest-mist:

Forest Mist
-----------

..  figure:: /Images/CustomizeForest.png
    :alt: Screenshot of the Forest Mist color scheme

..  _violet-velvet:

Violet Velvet
-------------

..  figure:: /Images/CustomizeViolet.png
    :alt: Screenshot of the Violet Velvet color scheme

..  _change-color-scheme:

How to change the color scheme
==============================

:guilabel:`Sites > Setup > Edit Site Settings (cog icon)`

..  figure:: /Images/CustomizeSiteSettings.png
    :class: with-border
    :alt: Screenshot of the Site settings module
    :zoom: lightbox

:guilabel:`Theme Camino > Color Scheme`

..  figure:: /Images/CustomizeThemeSelector.png
    :class: with-border
    :alt: Screenshot of the theme selection drop-down
    :zoom: lightbox

..  _dark-light-mode-toggle:

Offer a toggle for dark and light mode
======================================

Every color scheme has a dark variant. By default the website is always shown
in light mode. To let visitors choose, enable a toggle in the page header:

:guilabel:`Sites > Setup > Edit Site Settings (cog icon)`

:guilabel:`Theme Camino > Toggle for dark/light mode`

The toggle is available as a single button that switches to the next mode, or
as a group of buttons with one button per mode. Both come with two options
(light, dark) or three options (light, system, dark). "System" follows the
setting of the visitor's operating system and is used until the visitor makes
a choice. The choice is stored in the browser of the visitor.

The header, the footer and content elements with an accented background keep
their colors in dark mode, so a custom logo works in both modes as well.

..  _add-custom-logo:

Add a custom logo
=================

The Camino logo is at the top of page and in the footer.

To change the logo, select the root page of your site:
:guilabel:`Root Page > Page Properties > Appearance > Logo`

..  figure:: /Images/CustomizeLogo.png
    :class: with-border
    :alt: Screenshot of the logo appearance tab
    :zoom: lightbox

Save your changes. Then `clear the cache <https://docs.typo3.org/permalink/t3start:how-to-clear-cache>`_.
