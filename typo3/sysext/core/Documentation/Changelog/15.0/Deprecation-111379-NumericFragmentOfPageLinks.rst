..  include:: /Includes.rst.txt

..  _deprecation-111379-1794219680:

===============================================================================
Deprecation: #111379 - Deprecate implicit prefix of numeric page link fragments
===============================================================================

See :issue:`111379`

Description
===========

The frontend renders a numeric fragment or :typoscript:`section` of a link to
a page with the prefix `c`, the anchor of a content element: the link
`t3://page?uid=13#123`, the TypoScript `typolink.section = 123` and the
Fluid ViewHelper argument `section="123"` render the fragment `#c123`.

This implicit prefix has been deprecated. Content elements are linked as
records, see :ref:`breaking-111379-1794219680`.

Impact
======

A numeric fragment or section of a page link triggers a deprecation level log
entry. In TYPO3 v16 it is rendered as is, `#123`.

Affected installations
======================

Installations with page links that have a numeric fragment and were not
migrated by the upgrade wizard "Migrate links to content elements to record
links", for example in FlexForm values, form definitions, TypoScript or Fluid
templates.

Migration
=========

Link content elements as records, `t3://record?identifier=content&uid=123`,
or set the anchor explicitly, `t3://page?uid=13#c123`,
:typoscript:`typolink.section = c123` or `section="c123"`.

The fragment option of the redirect finisher of EXT:form stores the uid of a
content element and uses the fragment of its record link, it needs no
migration.

..  index:: Fluid, Frontend, TypoScript, NotScanned, ext:frontend
