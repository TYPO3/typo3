..  include:: /Includes.rst.txt

..  _important-107013-1726949058:

===============================================================================
Important: #107013 - Configure individual selectFields for record type sitemaps
===============================================================================

See :issue:`107013`

Description
===========

The :php:`RecordsXmlSitemapDataProvider` now supports a new configuration
option :typoscript:`selectFields` to limit the database fields selected
when building XML sitemaps. This addresses performance issues that can
occur with tables having many columns. Previously, all fields of the
configured table were always selected.

Configuration
=============

The new :typoscript:`selectFields` option can be configured in TypoScript:

..  code-block:: typoscript

    plugin.tx_seo.config.xmlSitemap.sitemaps.mySitemap {
        provider = TYPO3\CMS\Seo\XmlSitemap\RecordsXmlSitemapDataProvider
        config {
            selectFields = uid
        }
    }

If no :typoscript:`selectFields` configuration is provided, the fallback value
remains :sql:`*` to maintain backward compatibility. All fields are selected as
well if the list contains :sql:`*`.

The fields needed to build the sitemap are added automatically, so
:typoscript:`selectFields = uid` is sufficient for the default template. List
additional fields only if a custom template or an extended data provider uses
them.

If :typoscript:`selectFields` is set, every configured field must exist as a
database column. This includes :typoscript:`lastModifiedField`, which defaults
to :sql:`tstamp`.

Mandatory fields
================

Fields the sitemap generation relies on are always selected, even if they are
missing in the :typoscript:`selectFields` list, so that an incomplete
configuration cannot break the generated sitemap:

*   :sql:`uid` and :sql:`pid`
*   the language and translation parent field of a language aware table
*   the system fields defined in :php:`TCA` :php:`ctrl`, for example
    :sql:`tstamp`, :sql:`sortby`, :sql:`delete` and the
    :php:`enablecolumns` :sql:`disabled`, :sql:`starttime`, :sql:`endtime`
    and :sql:`fe_group`
*   the fields used as :typoscript:`lastModifiedField` (:sql:`tstamp` if not
    configured), :typoscript:`changeFreqField` and :typoscript:`priorityField`
*   the workspace fields :sql:`t3ver_oid` and :sql:`t3ver_state` of a
    workspace aware table
*   all fields referenced in :typoscript:`url.fieldToParameterMap`

Workspaces
==========

Records fetched in a workspace are overlaid with their workspace version
before the sitemap entries are built. A record moved in the workspace is listed
once, and only if its new page is part of the sitemap.

Impact
======

This change improves performance for XML sitemap generation when working with
tables that have many columns. The optimization is particularly beneficial for
custom record types with extensive field configurations or when using tables
with many unused fields in the sitemap context.

Existing sitemap configurations continue to work without modification, as the
default behavior of selecting all fields (:sql:`*`) is preserved when the
:typoscript:`selectFields` option is not specified.

..  index:: TypoScript, Frontend, ext:seo
