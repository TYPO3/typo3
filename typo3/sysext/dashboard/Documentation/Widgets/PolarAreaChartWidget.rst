.. include:: /Includes.rst.txt

..  _polar-area-chart-widget:

=======================
Polar Area Chart Widget
=======================

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets
.. php:class:: TYPO3\CMS\Dashboard\Widgets\PolarAreaChartWidget

Widgets using this class will show a polar area chart with the provided data.

This kind of widget is useful if you want to show comparative data in a
circular layout, similar to a pie chart but where all segments have equal angles
and the radius varies based on the data value.

..  _polar-area-chart-widget-example:

Example
=======

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      dashboard.widget.myPolarAreaChart:
        class: 'TYPO3\CMS\Dashboard\Widgets\PolarAreaChartWidget'
        arguments:
          $dataProvider: '@Vendor\MyExtension\Widgets\Provider\MyPolarAreaChartDataProvider'
          $options:
            refreshAvailable: true
        tags:
          - name: dashboard.widget
            identifier: 'myPolarAreaChart'
            groupNames: 'general'
            title: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myPolarAreaChart.title'
            description: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myPolarAreaChart.description'
            iconIdentifier: 'content-widget-chart-pie'
            height: 'medium'

..  _polar-area-chart-widget-options:

Options
=======

.. include:: Options/RefreshAvailable.rst.txt

..  _polar-area-chart-widget-dependencies:

Dependencies
============

..  confval:: $dataProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`
    :name: polar-area-chart-widget-dataProvider

    To add data to a Polar Area Chart widget, you need to have a DataProvider that implements
    the interface :php-short:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`.

    See :ref:`graph-widget-implementation` for further information.

..  confval:: $buttonProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`
    :name: polar-area-chart-widget-buttonProvider

    Optionally you can add a button with a link to some additional data.
    This button should be provided by a ButtonProvider that implements the interface
    :php-short:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`.

    See :ref:`adding-buttons` for further info and configuration options.
