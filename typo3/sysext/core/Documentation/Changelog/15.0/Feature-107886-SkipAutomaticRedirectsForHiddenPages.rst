..  include:: /Includes.rst.txt

..  _feature-107886-1795607274:

============================================================
Feature: #107886 - Skip automatic redirects for hidden pages
============================================================

See :issue:`107886`

Description
===========

When the slug of a page changes, TYPO3 automatically creates a redirect from
the previous URL to the page. This happened for hidden pages as well, for
example for a newly created page an editor is still working on. Each rename
of such a draft left behind a redirect for a URL nobody outside could ever
have visited.

Automatic redirects are now no longer created for a page which is not publicly
reachable at the time its slug changes. This behaviour is active by default
for every site, no configuration is needed. A page counts as hidden if

*   it is disabled (:sql:`hidden` is set), or
*   its start time lies in the future.

A page whose end time lies in the past still gets a redirect, since its URL
was publicly reachable before.

The slugs of sub pages are still updated. Each sub page is evaluated on its
own record: a visible sub page of a hidden page still gets a redirect, because
a hidden page does not hide its sub pages in the frontend. This also applies
below a hidden page with :guilabel:`Extend to Subpages` enabled, whose sub pages
are not reachable either but still get a redirect.

The new site setting :yaml:`redirects.autoCreateRedirectsForHiddenPages`
restores the previous behaviour:

..  code-block:: yaml
    :caption: config/sites/<my-site>/settings.yaml

    redirects:
      autoCreateRedirectsForHiddenPages: true

The decision is taken by the event listener
:php:`\TYPO3\CMS\Redirects\EventListener\OmitSourcesForHiddenPage` with the
identifier :yaml:`redirects-omit-sources-for-hidden-page`. It runs after the
redirect sources of TYPO3 have been added in the
:php:`\TYPO3\CMS\Redirects\Event\SlugRedirectChangeItemCreatedEvent` and
removes them for hidden pages.

Impact
======

The feature is active by default: renaming a hidden or not yet started page no
longer creates a redirect, in every site that has not set
:yaml:`redirects.autoCreateRedirectsForHiddenPages`. Sites that need a redirect
in that case, for example because pages are hidden only temporarily while
their URL is already known, can enable this site setting.

..  index:: Backend, ext:redirects
