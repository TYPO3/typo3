..  include:: /Includes.rst.txt

..  _feature-111809-1797058952:

==========================================
Feature: #111809 - Redirect import module
==========================================

See :issue:`111809`

Description
===========

EXT:redirects ships a new backend module :guilabel:`Link Management > Import
Redirects`. It creates redirects from a pasted list of source and target URLs,
without CLI access and without a file upload.

The point of the module is what happens to the target: a target pointing at a
page of the installation is resolved through the routing and stored as a page
reference instead of a plain URL. Importing::

    /old-shoes;https://example.com/products/shoes

stores the target as :php:`t3://page?uid=42&_language=0`. The redirect therefore
keeps working when the slug of the target page changes later on - exactly like a
redirect created with the link browser. Targets of a foreign domain are stored
as given.

A target may also name the page directly, either by its id or as a page link::

    /old-shoes;42
    /alte-schuhe;t3://page?uid=42&_language=1

Such a target is not routed at all, so it does not depend on the slug of the
page. The page has to exist and belong to a site, and the language has to be
available in that site.

Input format
------------

One redirect per line, source and target separated by a semicolon. A list
copied out of a spreadsheet, which is separated by tabs and holds no semicolon
at all, is recognized as well. An optional header row :php:`source;target` is
recognized and skipped::

    /old-page;https://example.com/products/shoes
    /campaign;https://other-domain.example/landingpage
    /old-page?id=5;https://example.com/contact

Everything else - source host, HTTP status code, redirect type - is configured
for the whole import in the form, not per line.

The import runs in two steps. The first one only analyzes and shows a preview of
what would happen for each line: the resolved page id and language, the
normalized source, and a state such as "ready to import", "exists already with a
different target" or "target cannot be resolved". The second step writes every
line that is ready to import and reports the others.

The number of redirects one import can handle is not limited by the module. It
depends on the resources and the performance of the server, mainly
:php:`max_execution_time` and :php:`memory_limit`. If an import runs into one of
them, split the list into several imports of, for example, 1,000 redirects
each.

Records are written through the DataHandler, so permissions, hooks, history and
cache flushing behave exactly as for a redirect created by hand. Imported
redirects are marked with the new creation type :php:`2` ("imported") and can be
filtered by it in the redirects module.

Sources carrying query parameters
---------------------------------

A source such as :php:`/old-page?id=5` is imported with
:php:`respect_query_parameters` enabled automatically, because a redirect whose
source carries a query string only ever matches with that flag set. Such a
redirect matches only when the incoming query parameters are identical,
including their order.

PSR-14 events
-------------

Two events allow to hook into an import:

:php:`\TYPO3\CMS\Redirects\Event\ModifyRedirectImportItemEvent`
    Dispatched for every line before source and target are analyzed. Allows to
    rewrite source or target - project specific normalization of trailing
    slashes, legacy domains or path prefixes - or to discard a line by putting a
    final state on it.

:php:`\TYPO3\CMS\Redirects\Event\AfterRedirectImportEvent`
    Dispatched after the import has been written, carrying the final state of
    every line. Meant for logging, reporting or notifications.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/NormalizeImportedRedirect.php

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Redirects\Event\ModifyRedirectImportItemEvent;

    final class NormalizeImportedRedirect
    {
        #[AsEventListener]
        public function __invoke(ModifyRedirectImportItemEvent $event): void
        {
            $item = $event->getItem();
            $event->setItem($item->withSource(
                str_replace('/legacy-shop/', '/shop/', $item->getSource()),
                $item->getTarget()
            ));
        }
    }

Impact
======

Editors with edit permissions on :sql:`sys_redirect` can import redirects
directly in the backend, and see which page each target resolves to before
anything is written.

The new creation type :php:`2` appears as an additional option of the
:sql:`creation_type` field of :sql:`sys_redirect`. Code evaluating that field
should be prepared for it.

..  index:: Backend, PHP-API, ext:redirects
