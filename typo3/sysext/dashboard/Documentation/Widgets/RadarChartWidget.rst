.. include:: /Includes.rst.txt

..  _radar-chart-widget:

==================
Radar Chart Widget
==================

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets
.. php:class:: TYPO3\CMS\Dashboard\Widgets\RadarChartWidget

Widgets using this class will show a radar chart with the provided data.

This kind of widget is useful if you want to display multivariate data on a
two-dimensional chart with three or more quantitative variables represented on axes
starting from the same point.

..  _radar-chart-widget-example:

Example
=======

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      dashboard.widget.myRadarChart:
        class: 'TYPO3\CMS\Dashboard\Widgets\RadarChartWidget'
        arguments:
          $dataProvider: '@Vendor\MyExtension\Widgets\Provider\MyRadarChartDataProvider'
          $options:
            refreshAvailable: true
        tags:
          - name: dashboard.widget
            identifier: 'myRadarChart'
            groupNames: 'general'
            title: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myRadarChart.title'
            description: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myRadarChart.description'
            iconIdentifier: 'content-widget-chart-bar'
            height: 'medium'

..  _radar-chart-widget-options:

Options
=======

.. include:: Options/RefreshAvailable.rst.txt

..  _radar-chart-widget-dependencies:

Dependencies
============

..  confval:: $dataProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`
    :name: radar-chart-widget-dataProvider

    To add data to a Radar Chart widget, you need to have a DataProvider that implements
    the interface :php-short:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`.

    See :ref:`graph-widget-implementation` for further information.

    Datasets are drawn as lines without a filled area. Set :php:`borderColor`
    for each dataset, otherwise its line is hardly visible.

    ..  code-block:: php
        :caption: EXT:my_extension/Classes/Widgets/Provider/MyRadarChartDataProvider.php

        public function getChartData(): array
        {
            $colors = WidgetApi::getDefaultChartColors();
            return [
                'labels' => ['Speed', 'Quality', 'Price'],
                'datasets' => [
                    [
                        'label' => 'Product A',
                        'backgroundColor' => $colors[0],
                        'borderColor' => $colors[0],
                        'data' => [52, 61, 58],
                    ],
                    [
                        'label' => 'Product B',
                        'backgroundColor' => $colors[2],
                        'borderColor' => $colors[2],
                        'data' => [40, 66, 50],
                    ],
                ],
            ];
        }

..  confval:: $buttonProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`
    :name: radar-chart-widget-buttonProvider

    Optionally you can add a button with a link to some additional data.
    This button should be provided by a ButtonProvider that implements the interface
    :php-short:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`.

    See :ref:`adding-buttons` for further info and configuration options.
