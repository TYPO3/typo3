..  include:: /Includes.rst.txt

..  _feature-111786-1796981434:

=================================================
Feature: #111786 - Resolve the ancestry of a page
=================================================

See :issue:`111786`

Description
===========

The method
:php:`\TYPO3\CMS\Core\Domain\PageAncestryResolver::resolve()` and the
:php:`\TYPO3\CMS\Core\Domain\PageAncestry` it returns are now part of the
public API. The ancestry of a page is the page itself and its parent pages
up to the root level of the page tree, resolved with one database query and
cached for the current request.

The resolver offers two APIs for different purposes:

:php-short:`\TYPO3\CMS\Core\Domain\PagePath`
    The small API to show the path of a page to editors, returned by
    :php:`resolvePath()` and :php:`resolveShownPath()` and rendered by the
    ViewHelper :html:`<be:pagePath>`, see :ref:`feature-111445-1795900743`.

:php-short:`\TYPO3\CMS\Core\Domain\PageAncestry`
    The broader API to work with the parent pages of a page, returned by
    :php:`resolve(int|Page $page, int $workspaceId, bool $includeDeleted = false)`.

A :php-short:`\TYPO3\CMS\Core\Domain\PageAncestry` is ordered from the page
up to the root level. Its pages are available in three representations,
pick the one that fits what is needed:

:php:`getPageIds()`
    The uids of the pages. No page objects are created.

Iterating, :php:`getPage()` and :php:`getPagesFromRootLevel()`
    :php-short:`\TYPO3\CMS\Core\Domain\Page` objects, created when they are
    accessed. They give access to the system properties of the pages - for
    example hidden, deleted, sorting, start and end time - and to their page
    type, independent of the field names of the installation, and can be
    handed on to Fluid templates.

:php:`getRawPages(bool $includeVirtualRoot = true)`
    The database rows of the pages in the structure of
    :php:`BackendUtility::BEgetRootLine()`: keys count from the root level,
    the rows are ordered from the page to the root level, and a complete
    ancestry ends with a row for the virtual tree root with uid 0. Without the
    virtual tree root, this is the structure of
    :php:`RootlineUtility::get()` expected by TypoScript. Use it to hand the
    pages on to APIs expecting such a rootline array, or to read fields that
    are not configured for every page type.

:php:`isComplete()` tells whether the ancestry reaches the root level. It does
not, if a page in between is deleted or does not exist, or if the page tree
contains a cycle. Such a broken page tree results in an incomplete ancestry
instead of an exception.

The ancestry is resolved as the backend sees it: pages are taken from the
given workspace, pages deleted in the workspace are part of the ancestry,
deleted pages are included on request, and neither language overlays nor
mount points are applied. It is no replacement for
:php:`\TYPO3\CMS\Core\Utility\RootlineUtility` in the frontend.

:php:`\TYPO3\CMS\Core\Site\SiteFinder::getSiteByPageId()` accepts a
:php-short:`\TYPO3\CMS\Core\Domain\PageAncestry` as second argument
:php:`$rootLine`, next to a rootline array. Only the uids of the pages are
evaluated. Without it, the site finder resolves the rootline with
:php-short:`\TYPO3\CMS\Core\Utility\RootlineUtility` as the frontend sees it,
so handing in the ancestry finds the site also for a page new in a workspace,
or for a deleted page with an ancestry resolved with :php:`$includeDeleted`,
and avoids resolving the rootline twice.

..  code-block:: php
    :caption: EXT:my_extension/Classes/Service/MyService.php

    use TYPO3\CMS\Core\Domain\PageAncestryResolver;
    use TYPO3\CMS\Core\Site\SiteFinder;

    final readonly class MyService
    {
        public function __construct(
            private PageAncestryResolver $pageAncestryResolver,
            private SiteFinder $siteFinder,
        ) {}

        public function isInHiddenBranch(int $pageId, int $workspaceId): bool
        {
            $ancestry = $this->pageAncestryResolver->resolve($pageId, $workspaceId);
            foreach ($ancestry as $page) {
                if ($page->getSystemProperties()?->isDisabled()) {
                    return true;
                }
            }
            return false;
        }

        public function isBelowPage(int $pageId, int $workspaceId, int $parentPageId): bool
        {
            return in_array(
                $parentPageId,
                $this->pageAncestryResolver->resolve($pageId, $workspaceId)->getPageIds(),
                true
            );
        }

        public function getSiteIdentifier(int $pageId, int $workspaceId): string
        {
            $ancestry = $this->pageAncestryResolver->resolve($pageId, $workspaceId);
            return $this->siteFinder->getSiteByPageId($pageId, $ancestry)->getIdentifier();
        }
    }

Impact
======

Extensions can resolve the parent pages of a page with one database query,
as uids, as page objects or as rootline array. The rootline array serves as
replacement for the deprecated
:php:`\TYPO3\CMS\Backend\Utility\BackendUtility::BEgetRootLine()`, see
:ref:`deprecation-111786-1796938741`.

..  index:: Backend, PHP-API, ext:core
