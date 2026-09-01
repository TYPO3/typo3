..  include:: /Includes.rst.txt

..  _important-110592-1788298110:

================================================================
Important: #110592 - Recursive CONTENT respects content_from_pid
================================================================

See :issue:`110592`

Description
===========

A :typoscript:`CONTENT` object using :typoscript:`select.pidInList = this`
resolved the :typoscript:`this` keyword differently depending on whether
:typoscript:`select.recursive` was set.

Without :typoscript:`recursive`, the keyword resolves to the page configured
in the page property "Show content from page" (database field
:sql:`pages.content_from_pid`), falling back to the current page if that
property is empty. With :typoscript:`recursive` set, the keyword resolved to
the current page instead, so the configured content source page was ignored
and records were selected from the current page and its subpages.

Both places now resolve the keyword the same way. On a page using
"Show content from page", a recursive :typoscript:`CONTENT` object therefore
selects records from the configured page and its subpages.

Installations that use :typoscript:`pidInList = this` together with
:typoscript:`recursive` on pages without the "Show content from page" property
are not affected, since the keyword resolves to the current page there as
before.

Setups that relied on the previous behaviour can select the current page
explicitly instead of using the keyword:

..  code-block:: typoscript

    select {
        pidInList.data = TSFE:id
        recursive = 1
    }

..  index:: TypoScript, Frontend, ext:frontend
