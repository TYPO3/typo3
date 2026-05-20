.. include:: /Includes.rst.txt

..  _bubble-chart-widget:

===================
Bubble Chart Widget
===================

.. php:namespace:: TYPO3\CMS\Dashboard\Widgets
.. php:class:: TYPO3\CMS\Dashboard\Widgets\BubbleChartWidget

Widgets using this class will show a bubble chart with the provided data.

This kind of widget is useful if you want to visualize three-dimensional data
where the position and size of each bubble represent different values.

..  _bubble-chart-widget-example:

Example
=======

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      dashboard.widget.myBubbleChart:
        class: 'TYPO3\CMS\Dashboard\Widgets\BubbleChartWidget'
        arguments:
          $dataProvider: '@Vendor\MyExtension\Widgets\Provider\MyBubbleChartDataProvider'
          $options:
            refreshAvailable: true
        tags:
          - name: dashboard.widget
            identifier: 'myBubbleChart'
            groupNames: 'general'
            title: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myBubbleChart.title'
            description: 'LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:widgets.myBubbleChart.description'
            iconIdentifier: 'content-widget-chart-bar'
            height: 'medium'
            width: 'medium'

..  _bubble-chart-widget-options:

Options
=======

.. include:: Options/RefreshAvailable.rst.txt

..  _bubble-chart-widget-dependencies:

Dependencies
============

..  confval:: $dataProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`
    :name: bubble-chart-widget-dataProvider

    To add data to a Bubble Chart widget, you need to have a DataProvider that implements
    the interface :php-short:`\TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface`.

    See :ref:`graph-widget-implementation` for further information.

    Each entry in :php:`data` needs the position :php:`x` and :php:`y` and the
    radius :php:`r` of the bubble in pixels. A list of numbers, as used for a
    bar chart, results in an empty chart.

    ..  code-block:: php
        :caption: EXT:my_extension/Classes/Widgets/Provider/MyBubbleChartDataProvider.php

        public function getChartData(): array
        {
            return [
                'datasets' => [
                    [
                        'label' => 'My data',
                        'backgroundColor' => WidgetApi::getDefaultChartColors()[0],
                        'data' => [
                            ['x' => 20, 'y' => 30, 'r' => 15],
                            ['x' => 40, 'y' => 10, 'r' => 10],
                        ],
                    ],
                ],
            ];
        }

..  confval:: $buttonProvider
    :type: :php:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`
    :name: bubble-chart-widget-buttonProvider

    Optionally you can add a button with a link to some additional data.
    This button should be provided by a ButtonProvider that implements the interface
    :php-short:`\TYPO3\CMS\Dashboard\Widgets\ButtonProviderInterface`.

    See :ref:`adding-buttons` for further info and configuration options.
