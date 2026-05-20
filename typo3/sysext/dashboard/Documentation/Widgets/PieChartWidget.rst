.. include:: /Includes.rst.txt

..  _pie-chart-widget:

================
Pie Chart Widget
================

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets
.. php:class:: TYPO3\CMS\Dashboard\Widgets\PieChartWidget

Widgets using this class will show a pie chart with the provided data.

This kind of widget is useful if you want to show the relational proportions
between data as segments of a full circle.

..  _pie-chart-widget-example:

Example
=======

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      dashboard.widget.myPieChart:
        class: 'TYPO3\CMS\Dashboard\Widgets\PieChartWidget'
        arguments:
          $dataProvider: '@Vendor\MyExtension\Widgets\Provider\MyPieChartDataProvider'
          $options:
            refreshAvailable: true
        tags:
          - name: dashboard.widget
            identifier: 'myPieChart'
            groupNames: 'general'
            title: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myPieChart.title'
            description: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myPieChart.description'
            iconIdentifier: 'content-widget-chart-pie'
            height: 'medium'

..  _pie-chart-widget-options:

Options
=======

.. include:: Options/RefreshAvailable.rst.txt

..  _pie-chart-widget-dependencies:

Dependencies
============

..  confval:: $dataProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`
    :name: pie-chart-widget-dataProvider

    To add data to a Pie Chart widget, you need to have a DataProvider that implements
    the interface :php-short:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`.

    See :ref:`graph-widget-implementation` for further information.

..  confval:: $buttonProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`
    :name: pie-chart-widget-buttonProvider

    Optionally you can add a button with a link to some additional data.
    This button should be provided by a ButtonProvider that implements the interface
    :php-short:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`.

    See :ref:`adding-buttons` for further info and configuration options.
