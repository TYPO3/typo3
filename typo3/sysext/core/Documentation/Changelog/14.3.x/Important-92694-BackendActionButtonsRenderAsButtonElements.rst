..  include:: /Includes.rst.txt

..  _important-92694-1789741655:

====================================================================
Important: #92694 - Backend action buttons render as button elements
====================================================================

See :issue:`92694`

Description
===========

Backend buttons that trigger a JavaScript action instead of navigating
were rendered as anchor elements with a ``#`` fragment as target:

..  code-block:: html

    <a role="button" href="#" class="btn btn-sm btn-default">…</a>

Such an anchor is not activated by the space key, offers a misleading context
menu and is announced as a link by assistive technology.

:php:`\TYPO3\CMS\Backend\Template\Components\ComponentFactory->createViewButton()`
now builds the button with
:php:`\TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton`
and renders a real button element:

..  code-block:: html

    <button type="button" class="btn btn-sm btn-default">…</button>

The core uses this for the "View webpage" button and other action buttons
of the backend, for example in the record editing form, the workspaces module
and the form manager.

Impact
======

The rendered markup of the "View webpage" button changed from ``<a>`` to
``<button>``. All ``data-`` attributes and ``t3js-`` CSS classes are kept.
Extensions styling or scripting it with an element-bound selector such as
``a[data-identifier="newForm"]`` need to drop the element name.

:php:`ComponentFactory->createViewButton()` returns a
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton`
instead of a
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton` now.
Both implement
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface`,
so passing the button to the button bar is unaffected. Extensions declaring
:php-short:`\TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton` as a
type for the returned button need to widen that declaration.

Without preview attributes, the button is disabled. This is expressed with
the ``disabled`` attribute instead of ``aria-disabled`` and a CSS class, use
:php:`GenericButton->setDisabled()` to change it.

..  index:: Backend, PHP-API, ext:backend
