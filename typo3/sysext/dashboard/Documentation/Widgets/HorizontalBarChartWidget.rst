.. include:: /Includes.rst.txt

..  _horizontal-bar-chart-widget:

===========================
Horizontal Bar Chart Widget
===========================

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets
.. php:class:: TYPO3\CMS\Dashboard\Widgets\HorizontalBarChartWidget

Widgets using this class will show a bar chart in horizontal orientation with the provided data.

This kind of widget is useful if you want to show a ranking or comparison of items
where long category names are easier to read on the vertical axis.

..  _horizontal-bar-chart-widget-example:

Example
=======

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      dashboard.widget.myHorizontalBarChart:
        class: 'TYPO3\CMS\Dashboard\Widgets\HorizontalBarChartWidget'
        arguments:
          $dataProvider: '@Vendor\MyExtension\Widgets\Provider\MyHorizontalBarChartDataProvider'
          $options:
            refreshAvailable: true
        tags:
          - name: dashboard.widget
            identifier: 'myHorizontalBarChart'
            groupNames: 'general'
            title: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myHorizontalBarChart.title'
            description: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myHorizontalBarChart.description'
            iconIdentifier: 'content-widget-chart-bar'
            height: 'medium'
            width: 'medium'

..  _horizontal-bar-chart-widget-options:

Options
=======

.. include:: Options/RefreshAvailable.rst.txt

..  _horizontal-bar-chart-widget-dependencies:

Dependencies
============

..  confval:: $dataProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`
    :name: horizontal-bar-chart-widget-dataProvider

    To add data to a Horizontal Bar Chart widget, you need to have a DataProvider that implements
    the interface :php-short:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`.

    See :ref:`graph-widget-implementation` for further information.

..  confval:: $buttonProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`
    :name: horizontal-bar-chart-widget-buttonProvider

    Optionally you can add a button with a link to some additional data.
    This button should be provided by a ButtonProvider that implements the interface
    :php-short:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`.

    See :ref:`adding-buttons` for further info and configuration options.
