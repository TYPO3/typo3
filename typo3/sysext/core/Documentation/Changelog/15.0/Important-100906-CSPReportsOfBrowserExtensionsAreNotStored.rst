..  include:: /Includes.rst.txt

..  _important-100906-1797871586:

=====================================================================
Important: #100906 - CSP reports of browser extensions are not stored
=====================================================================

See :issue:`100906`

Description
===========

Browser extensions can inject scripts or styles into a website, which are then
blocked by its Content-Security-Policy. The browser reports these violations
like any other, although they cannot be resolved in TYPO3.

Such reports are not stored anymore, and are therefore not shown in the
:guilabel:`Content Security Policy` backend module. A report is skipped if its
:json:`source-file` or :json:`blocked-uri` uses one of these schemes:

*   `chrome-extension`
*   `moz-extension`
*   `safari-extension`
*   `safari-web-extension`

Reports that do not mention the browser extension in one of these fields are
still stored. Existing reports are not removed.

Extensions that need the skipped reports can listen to the PSR-14 event
:php:`\TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\BeforePersistingReportEvent`
and assign :php:`$event->originalReport` to :php:`$event->report`. The listener
has to be executed after `security-csp-browser-extension-report-filter`.

..  index:: Backend, Frontend, PHP-API, ext:core
