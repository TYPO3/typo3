..  include:: /Includes.rst.txt

..  _deprecation-111786-1796938741:

==========================================================================
Deprecation: #111786 - BackendUtility::BEgetRootLine() and getRecordPath()
==========================================================================

See :issue:`111786`

Description
===========

The methods
:php:`\TYPO3\CMS\Backend\Utility\BackendUtility::BEgetRootLine()` and
:php:`\TYPO3\CMS\Backend\Utility\BackendUtility::getRecordPath()` have been
deprecated. Both query the database once for each level of the page tree.

The parent pages of a page are resolved by
:php:`\TYPO3\CMS\Core\Domain\PageAncestryResolver` with one database query
and cached for the current request, see
:ref:`feature-111786-1796981434`:

*   :php:`resolve(int|Page $page, int $workspaceId, bool $includeDeleted = false)`
    returns a :php:`\TYPO3\CMS\Core\Domain\PageAncestry` with the uids,
    the page objects or the database rows of the page and its parent pages.
*   :php:`resolvePath(int $pageId, int $workspaceId)` and
    :php:`resolveShownPath(BackendUserAuthentication $backendUser, int $pageId)`
    return a :php:`\TYPO3\CMS\Core\Domain\PagePath` to show the path of a
    page, which the ViewHelper :html:`<be:pagePath>` renders.

The protected method :php:`BackendUtility::getPageForRootline()` is only used
by the deprecated methods and will be removed together with them.

Impact
======

Calling one of the methods triggers a PHP :php:`E_USER_DEPRECATED` error.
The extension scanner reports usages.

Affected installations
======================

Installations with extensions calling
:php-short:`\TYPO3\CMS\Backend\Utility\BackendUtility::BEgetRootLine()` or
:php-short:`\TYPO3\CMS\Backend\Utility\BackendUtility::getRecordPath()`.

Migration
=========

Inject :php-short:`\TYPO3\CMS\Core\Domain\PageAncestryResolver`.

:php:`PageAncestry::getRawPages()` returns the rows in the structure of
:php:`BEgetRootLine()`, so existing code reading the array keeps working.
The arguments of :php:`BEgetRootLine()` map as follows:

*   :php:`$workspaceOL`: hand over the workspace to resolve the pages in,
    :php:`0` for the live workspace.
*   :php:`$useDeleteClause = false`: set :php:`$includeDeleted` to
    :php:`true`.
*   :php:`$additionalFields`: not needed, the rows hold all fields.
*   :php:`$clause`: there is no replacement for an SQL clause. To end the
    path for a backend user, use :php:`resolveShownPath()`, otherwise
    evaluate the pages of the ancestry.

Where only the uids or some properties of the pages are needed, use
:php:`getPageIds()` or the :php-short:`\TYPO3\CMS\Core\Domain\Page` objects
of the ancestry instead of the rows.

To show the path of a page instead of :php:`getRecordPath()`, use
:php:`resolveShownPath()` or :php:`resolvePath()` and the ViewHelper
:html:`<be:pagePath>`. Note that a path is ordered from the root level down
to the page, while :php:`BEgetRootLine()` returned the page first.

Before:

..  code-block:: php

    use TYPO3\CMS\Backend\Utility\BackendUtility;

    $rootLine = BackendUtility::BEgetRootLine($pageId, '', true);
    $site = $this->siteFinder->getSiteByPageId($pageId, $rootLine);

    $isSiteRoot = false;
    foreach ($rootLine as $page) {
        $isSiteRoot = $isSiteRoot || (bool)($page['is_siteroot'] ?? false);
    }

    $path = BackendUtility::getRecordPath(
        $pageId,
        $backendUser->getPagePermsClause(Permission::PAGE_SHOW),
        20
    );

After:

..  code-block:: php

    use TYPO3\CMS\Core\Domain\PageAncestryResolver;

    public function __construct(
        private readonly PageAncestryResolver $pageAncestryResolver,
    ) {}

    // ...

    $ancestry = $this->pageAncestryResolver->resolve($pageId, $workspaceId);
    $rootLine = $ancestry->getRawPages();
    $site = $this->siteFinder->getSiteByPageId($pageId, $ancestry);

    $isSiteRoot = false;
    foreach ($rootLine as $page) {
        $isSiteRoot = $isSiteRoot || (bool)($page['is_siteroot'] ?? false);
    }

    $shownPath = $this->pageAncestryResolver->resolveShownPath($backendUser, $pageId);

..  code-block:: html

    <html xmlns:be="http://typo3.org/ns/TYPO3/CMS/Backend/ViewHelpers"
          data-namespace-typo3-fluid="true">

    <be:pagePath path="{shownPath}" titleLimit="20" />

..  index:: Backend, PHP-API, FullyScanned, ext:backend
