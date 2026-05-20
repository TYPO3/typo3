.. include:: /Includes.rst.txt

..  _interfaces:

==========
Interfaces
==========

The following list provides information for all necessary interfaces that are used inside of this documentation.
For up to date information, please check the source code.

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets

.. php:class:: WidgetRendererInterface

   Should be implemented by all widgets.
   This interface defines public API used by ext:dashboard to interact with widgets.

   .. php:method:: renderWidget(WidgetContext $context)

      :returntype: WidgetResult
      :returns: The rendered HTML to display, together with an optional label
                and whether the widget can be refreshed. The context provides
                the current request, the settings and the configuration of
                the widget instance.

   .. php:method:: getSettingsDefinitions()

      :returntype: array
      :returns: The :php:`SettingDefinition` objects of the settings an editor
                can configure for an instance of the widget.

.. php:class:: WidgetInterface

   Can still be implemented by widgets, but :php:`WidgetRendererInterface`
   should be preferred.
   This interface defines public API used by ext:dashboard to interact with widgets.

   .. php:method:: renderWidgetContent()

      :returntype: string
      :returns: The rendered HTML to display.

   .. php:method:: getOptions()

      :returntype: array
      :returns: The options of the widget as set in the registration.

.. php:class:: RequestAwareWidgetInterface

   Only relevant for widgets implementing :php:`WidgetInterface`. Widgets
   implementing :php:`WidgetRendererInterface` receive the request via the
   :php:`WidgetContext`.

   This interface declares a widget has a dependency to the current PSR-7 request.
   When implemented, the dashboard controller will call :php:`setRequest()` immediately
   after widget instantiation to hand over the current request. Widgets that rely on
   :php:`BackendViewFactory` typically need the current request.

   .. php:method:: setRequest(ServerRequestInterface $request)

      :returntype: void

.. php:class:: WidgetConfigurationInterface

   Used internally in ext:dashboard.
   Used to separate internal configuration from widgets.
   Can be required in widget classes and passed to view.

   .. php:method:: getIdentifier()

      :returntype: string
      :returns: Unique identifer of a widget.

   .. php:method:: getServiceName()

      :returntype: string
      :returns: Service name providing the widget implementation.

   .. php:method:: getGroupNames()

      :returntype: array
      :returns: Group names associated to this widget.

   .. php:method:: getTitle()

      :returntype: string
      :returns: Title of a widget, this is used for the widget selector.

   .. php:method:: getDescription()

      :returntype: string
      :returns: Description of a widget, this is used for the widget selector.

   .. php:method:: getIconIdentifier()

      :returntype: string
      :returns: Icon identifier of a widget, this is used for the widget selector.

   .. php:method:: getHeight()

      :returntype: int
      :returns: Height of a widget in rows (1-6).

   .. php:method:: getWidth()

      :returntype: int
      :returns: Width of a widget in columns (1-4).

.. php:class:: AdditionalJavaScriptInterface

   Widgets implementing this interface will add the provided JavaScript files.
   Those files will be loaded in dashboard view if the widget is added at least once.

   .. php:method:: getJsFiles()

      Returns a list of JavaScript file names that should be included, e.g.:

      ..  code-block:: php

          return [
              'EXT:my_extension/Resources/Public/JavaScript/file.js',
              'EXT:my_extension/Resources/Public/JavaScript/file2.js',
          ];

      :returntype: array
      :returns: List of JS files to load.

.. php:class:: AdditionalCssInterface

   Widgets implementing this interface will add the provided Css files.
   Those files will be loaded in dashboard view if the widget is added at least once.

   .. php:method:: getCssFiles()

      Returns a list of Css file names that should be included, e.g.:

      ..  code-block:: php

          return [
              'EXT:my_extension/Resources/Public/Css/widgets.css',
              'EXT:my_extension/Resources/Public/Css/list-widget.css',
          ];

      :returntype: array
      :returns: List of Css files to load.

.. php:class:: ButtonProviderInterface

   .. php:method:: getTitle()

      :returntype: string
      :returns: The title used for the button. E.g. an ``LLL:EXT:`` reference like
                ``LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.moreItems``.

   .. php:method:: getLink()

      :returntype: string
      :returns: The link to use for the button. Clicking the button will open the link.

   .. php:method:: getTarget()

      :returntype: string
      :returns: The target of the link, e.g. ``_blank``.
                ``LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.moreItems``.

.. php:class:: NumberWithIconDataProviderInterface

   .. php:method:: getNumber()

      :returntype: integer
      :returns: The number to display for an number widget.

.. php:class:: EventDataInterface

   .. php:method:: getEventData()

      :returntype: array
      :returns: Returns data which should be send to the widget as JSON encoded value.

.. php:class:: ChartDataProviderInterface

   .. php:method:: getChartData()

      :returntype: array
      :returns: Provide the data for a graph.
         The data and options you have depend on the type of chart.
         More information can be found in the documentation of the specific type:

         Bar
            https://www.chartjs.org/docs/latest/charts/bar.html#data-structure

         Doughnut and pie
            https://www.chartjs.org/docs/latest/charts/doughnut.html#data-structure

         Bubble
            https://www.chartjs.org/docs/latest/charts/bubble.html#data-structure

         Polar area
            https://www.chartjs.org/docs/latest/charts/polar.html#data-structure

         Radar
            https://www.chartjs.org/docs/latest/charts/radar.html#data-structure

.. php:class:: ListDataProviderInterface

   .. php:method:: getItems()

      :returntype: array
      :returns: Provide the array if items.
                Each entry should be a single string.

.. php:class:: PaginatedListDataProviderInterface

   .. php:method:: getPaginator(int $currentPage, int $itemsPerPage)

      :returntype: \TYPO3\CMS\Core\Pagination\PaginatorInterface
      :returns: Provide a paginator for the requested page, showing the
                configured number of items per page. Implement this
                interface instead of :php:`ListDataProviderInterface` to make
                the :ref:`list widget <list-widget>` render a paginator.
