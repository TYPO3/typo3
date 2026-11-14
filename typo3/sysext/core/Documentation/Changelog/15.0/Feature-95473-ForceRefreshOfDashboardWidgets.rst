..  include:: /Includes.rst.txt

..  _feature-95473-1794681720:

====================================================
Feature: #95473 - Force refresh of dashboard widgets
====================================================

See :issue:`95473`

Description
===========

The refresh button of a dashboard widget now sends the additional query
argument :php:`refresh` to the AJAX route :php:`dashboard_widget_get`. The
argument is not sent when the widget is loaded initially or when switching
pages, so widgets can tell an explicit refresh request apart from a regular
load and decide on their own whether to skip internal caches.

No core widget changes its behavior based on the argument. In particular, the
:php:`\TYPO3\CMS\Dashboard\Widgets\RssWidget` keeps serving cached feed items,
to avoid putting load on external servers with every click. Custom widgets
implementing :php:`\TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface` can
read the argument from the request in their widget context:

..  code-block:: php

    public function renderWidget(WidgetContext $context): WidgetResult
    {
        $forceRefresh = (bool)($context->request->getQueryParams()['refresh'] ?? false);
        // ...
    }

Impact
======

Widget authors can offer a real refresh, for example by bypassing a cache of
their own, when the refresh button is clicked. Existing widgets continue to
work unchanged and ignore the new argument.

..  index:: Backend, PHP-API, ext:dashboard
