..  include:: /Includes.rst.txt

..  _breaking-111379-1794219680:

=========================================================
Breaking: #111379 - Links to content elements are records
=========================================================

See :issue:`111379`

Description
===========

Links to content elements were stored as page links with the uid of the
content element as fragment, for example `t3://page?uid=13#123`. Several
places treated a numeric fragment of a page link as uid of a content element:
the reference index registered a relation to the content element, the link
browser listed the content elements of a page in the "Page" tab, link fields
and pages of type "Link" looked the content element up, and the link
validator checked it.

Content elements are now linked like any other record, with the record link
handler:

..  code-block:: text

    t3://record?identifier=content&uid=123

TYPO3 ships the configuration for the identifier `content`:

..  code-block:: typoscript
    :caption: Page TSconfig, EXT:frontend/Configuration/page.tsconfig

    TCEMAIN.linkHandler.content {
      handler = TYPO3\CMS\Backend\LinkHandler\RecordLinkHandler
      label = backend.browse_links:contentElements
      displayIn = page
      displayAfter = page
      configuration {
        table = tt_content
      }
    }

..  code-block:: typoscript
    :caption: TypoScript setup, added by EXT:frontend

    config.recordLinks.content.typolink {
      parameter.field = pid
      section.field = uid
      section.wrap = c|
    }

The link leads to the page the content element is stored on, also after the
content element has been moved to another page. A content element displayed on
another page, for example with the content element "Insert Records", can be
linked there with the optional parameter `pageUid`:

..  code-block:: text

    t3://record?identifier=content&uid=123&pageUid=20

The parameter is available for all record links and takes precedence over the
page configured with `config.recordLinks.<identifier>.typolink.parameter`. It
has to be added manually: neither the link browser nor the upgrade wizard add
it, but the link browser keeps it when the link is edited. The page is
registered in the reference index, adjusted on import and checked by the link
validator.

The fragment of a page link is a plain fragment. It no longer creates a
relation to a content element in the reference index, and the link browser,
link fields, pages of type "Link" and the link validator no longer look up a
content element for it.

Impact
======

The "Page" tab of the link browser still lists the content elements of the
selected page, now grouped by the columns of its backend layout, and creates
record links to them. The content element link handler has no tab of its own,
see :ref:`feature-111379-1794219681`. A link field or RTE configuration
that allows content elements but no pages gets a tab "Content elements".

Links to content elements behave like links to other records:

*   A link to a hidden content element, a content element outside of its
    start and end time or a content element with access restrictions is not
    rendered, only its text.
*   A link to a content element of the default language that is not
    translated is not rendered on a page in a language with the fallback
    type "strict". With the fallback type "fallback", the content element is
    displayed in the default language and the link is rendered.
*   Links are rendered in the frontend only. Rendering the record link in
    other contexts, for example on the command line, fails like for any other
    record link.

Existing page links with a numeric fragment are no longer known to the
reference index as relations to content elements. This affects for example
workspace dependencies, the import and export of records and the link
validator. The upgrade wizard "Migrate links to content elements to record
links" migrates them.

The link validator checks links to content elements with the link type
`record`. The link type `db` (:php:`\TYPO3\CMS\Linkvalidator\Linktype\InternalLinktype`)
checks pages only and no longer the content element of a page link with the
fragment `#c123`. Its constant :php:`InternalLinktype::MOVED`, the protected
property :php:`$responseContent` and the protected method
:php:`checkContent()` have been removed. Broken links found by an earlier
check are reported correctly only after the link validator ran again.

The rich text editor marks record links as broken if the link validator
reported them, including links to content elements. Page links with the
fragment `#c123` are no longer marked because of a missing content element.
The listener `rte-check-link-to-record` of EXT:linkvalidator handles every
record link and stops the propagation of the
:php:`\TYPO3\CMS\Core\Html\Event\BrokenLinkAnalysisEvent`, like the
listeners for pages and URLs do. Listeners of extensions checking record
links have to be ordered before it.

The site configuration fields "Show content from page" of the error handling
and "Source" of static routes no longer allow record links. Their handlers
never supported record links, and the "Page" tab would otherwise offer content
elements there. Link the page instead; the anchor of a content element can be
added as fragment, for example `t3://page?uid=13#c123`.

Rich text fields whose RTE configuration lists `page` but not `content` in
`allowedTypes` cannot edit links migrated to record links in the link browser:
the link browser opens without the current link. Add `content` to the RTE
configuration.

The redirect finisher of EXT:form renders the uid of a content element in its
`fragment` option with the record link of the content element and uses its
fragment, `#c123` with the shipped `config.recordLinks.content`. No fragment
is added if the content element cannot be linked, for example because it is
hidden.

The template :file:`EXT:backend/Resources/Private/Templates/LinkBrowser/Page.fluid.html`
no longer receives the variable `contentElements`. It receives the variable
`linkableRecords` instead, which lists the records of all link handlers
displayed in the "Page" tab.

The numeric fragment of a page link still renders the anchor `#c123`; this is
deprecated, see :ref:`deprecation-111379-1794219680`.

Affected installations
======================

All installations with links to content elements.

Installations that already configure a record link handler with the
identifier `content` (`TCEMAIN.linkHandler.content` or
`config.recordLinks.content`). Their configuration is merged with the one
shipped by TYPO3: a `config.recordLinks.content.typolink` without its own
`section` now renders the anchor `#c<uid>`, and `parameter.field = pid`
takes precedence over a fixed `parameter`. Remove the shipped properties
explicitly, for example with `section >`, to keep the previous URLs. The
upgrade wizard "Migrate links to content elements to record links" reports a
record link handler `content` configured for another table on the root level,
on pages on the root level and on site root pages in its description.

Installations with record links that use a query parameter named `pageUid`: it
is no longer added to the URL, but defines the target page of the link.

Extensions that override the link browser template
:file:`LinkBrowser/Page.fluid.html` or extend
:php:`\TYPO3\CMS\Linkvalidator\Linktype\InternalLinktype`.

Extensions that extend the internal
:php:`\TYPO3\CMS\Backend\LinkHandler\PageLinkHandler`: its dependencies are
injected into the constructor now.

Installations that remove `TCEMAIN.linkHandler.content` to hide content
elements in the link browser: the configuration is also needed to render the
links. Hide them with the `allowedTypes` option of the link field or the RTE
configuration instead.

Link fields with an explicit `allowedTypes` list without `content` or
`record`, and RTE configurations with an explicit `allowedTypes` list without
`content`: editors can no longer link content elements there. Add `content`
to the list.

Installations that configure the link types checked by the link validator
(page TSconfig `mod.linkvalidator.linktypes`) without `record`: links to
content elements are no longer checked.

Migration
=========

Rename a record link handler with the identifier `content` that does not link
to content elements **before** running the upgrade wizard, and migrate the
links stored with that identifier to the new one.

Add `content` to explicit `allowedTypes` lists of link fields and RTE
configurations, and `record` to `mod.linkvalidator.linktypes`, where content
elements should be linked and checked.

Run the upgrade wizard "Migrate links to content elements to record links"
and update the reference index afterwards. The wizard migrates page links
with a numeric fragment in all fields with the soft reference parser
`typolink` or `typolink_tag`:

*   `t3://page?uid=13#123` becomes `t3://record?identifier=content&uid=123`
    if the content element 123 is stored on page 13 and the link has no further
    parameters.
*   Otherwise, and in records on the root level (pid 0), in page properties,
    in redirects, in link fields whose `allowedTypes` do not include `record`
    or `content`, or in records on pages where the identifier `content` does
    not link to the table `tt_content`, the link becomes
    `t3://page?uid=13#c123`, which renders the same URL as before.

The wizard only migrates links starting with `t3://page?uid=`. It does not
migrate the legacy notation `13#123`, links with parameters before the uid
such as `t3://page?type=1&uid=13#123`, links in FlexForm values, form
definitions, TypoScript, Fluid templates or fields of extensions without a
soft reference parser for links. Migrate them manually.

..  index:: Backend, Database, Frontend, TSConfig, TypoScript, PartiallyScanned, ext:backend, ext:core, ext:form, ext:frontend, ext:linkvalidator
