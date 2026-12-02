..  include:: /Includes.rst.txt

..  _feature-105837-1796200000:

=========================================================================
Feature: #105837 - Root keyword for limitToPages in route enhancer config
=========================================================================

See :issue:`105837`

Description
===========

The :yaml:`limitToPages` option for route enhancers in the site configuration
now supports the keyword :yaml:`root`. It matches the root page of the site, so
that no page ID needs to be configured. It can be combined with page IDs and
expressions.

Examples
--------

Apply a route enhancer to the root page and to the pages with the IDs 42 and
123:

..  code-block:: yaml
    :caption: config/sites/<identifier>/config.yaml

    routeEnhancers:
      PageTypeFeed:
        type: PageType
        limitToPages:
          - root
          - 42
          - 123
        map:
          feed.xml: 9818

A limitation applies to a route enhancer as a whole, including all entries of
its :yaml:`map`. If page types need different limitations, configure several
:yaml:`PageType` enhancers with different names.

In this example, the XML sitemap is only available on the root page, while the
feed and the :file:`.html` suffix apply to all pages:

..  code-block:: yaml
    :caption: config/sites/<identifier>/config.yaml

    routeEnhancers:
      # Same name as in the site set "typo3/seo-sitemap", therefore merged
      PageTypeSuffix:
        type: PageType
        limitToPages:
          - root
        map:
          sitemap.xml: 1533906435
      # Route "sitemap-type/{sitemap}" provided by the site set
      Sitemap:
        limitToPages:
          - root
      PageTypeFeed:
        type: PageType
        default: .html
        map:
          feed.xml: 9818

Without the site set, the :yaml:`Sitemap` enhancer needs its complete
definition.

Impact
======

Integrators can limit route enhancers to the root page of a site, for example
to provide :file:`sitemap.xml` only there. Existing configurations are not
affected.

..  index:: YAML, Frontend, ext:core
