..  include:: /Includes.rst.txt

..  _feature-111379-1794219681:

============================================================
Feature: #111379 - List records of link handlers in page tab
============================================================

See :issue:`111379`

Description
===========

A record link handler can be displayed in the "Page" tab of the link browser
instead of a tab of its own, with the new page TSconfig option `displayIn`.
The records of the configured table stored on the selected page are listed
below the page and are linked as records. Editing such a link opens the
"Page" tab, expands the page of the record and selects it.

TYPO3 uses this for content elements, which are linked as records, see
:ref:`breaking-111379-1794219680`:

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

The records are listed if the link handler is allowed, for example by the
`allowedTypes` option of a link field. If the "Page" tab is not allowed, but
the link handler is, the link handler gets a tab of its own again, placed by
`displayAfter` and `displayBefore`.

`displayIn = page` is supported for link handlers of the class
:php:`\TYPO3\CMS\Backend\LinkHandler\RecordLinkHandler` (or a subclass)
with a `configuration.table`, displayed in a "Page" tab handled by
:php:`\TYPO3\CMS\Backend\LinkHandler\PageLinkHandler` (or a subclass).
Any other combination keeps the tab of the link handler. In the "Page" tab,
the page tree selects the page whose records are listed: the options
`storagePid` and `pageTreeMountPoints` of the link handler do not apply, and
all records of the page are listed.

The records are sorted by the `sortby` or `default_sortby` setting of the
table and limited to the language of the page and "all languages". The
new PSR-14 event
:php:`\TYPO3\CMS\Backend\LinkHandler\Event\ModifyLinkableRecordsOfPageEvent`
allows listeners to filter, sort and group them. EXT:frontend groups content
elements by the columns of the backend layout of the page with it.

..  code-block:: php
    :caption: Event listener hiding content elements of the type "div"

    <?php

    namespace MyVendor\MyExtension\EventListener;

    use TYPO3\CMS\Backend\LinkHandler\Event\ModifyLinkableRecordsOfPageEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    final readonly class HideDividersInLinkBrowser
    {
        #[AsEventListener]
        public function __invoke(ModifyLinkableRecordsOfPageEvent $event): void
        {
            if ($event->table !== 'tt_content') {
                return;
            }
            $groups = $event->getGroups();
            foreach ($groups as &$group) {
                $group['records'] = array_values(array_filter(
                    $group['records'],
                    static fn(array $record): bool => $record['CType'] !== 'div'
                ));
            }
            $event->setGroups($groups);
        }
    }

The event provides the identifier of the link handler, the table, the record
of the page and the request. A group consists of a label, which may be empty,
and its records. Groups without records are not displayed.

Content elements stored on a page that cannot be viewed, for example a folder,
are not listed: by default they are linked on the page they are stored on, so
the link would not be rendered. To link such a content element on the page it
is displayed on, add the parameter `pageUid` to the link manually, for example
`t3://record?identifier=content&uid=123&pageUid=20`. Installations that link
these content elements elsewhere, with their own TypoScript setup
`config.recordLinks.content`, can replace the listener
`typo3/cms-frontend/exclude-content-elements-of-non-viewable-pages` by a
listener with the same identifier. Records of other tables are not affected.

Impact
======

Content elements are linked in the "Page" tab of the link browser as before.
Other record link handlers, for example of extensions linking records stored
on regular pages, can be displayed there as well.

..  index:: Backend, PHP-API, TSConfig, ext:backend
