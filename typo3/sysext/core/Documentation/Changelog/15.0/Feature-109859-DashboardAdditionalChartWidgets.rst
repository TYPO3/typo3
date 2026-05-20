.. include:: /Includes.rst.txt

.. _feature-109859:

============================================================
Feature: #109859 - Additional chart widgets in EXT:dashboard
============================================================

See :issue:`109859`

Description
===========

Five additional chart widget types are now available in :composer:`typo3/cms-dashboard`:

*  :php:`\TYPO3\CMS\Dashboard\Widgets\BubbleChartWidget` – displays a bubble chart
   useful for visualizing three-dimensional data where position and bubble size
   each represent a different value.

*  :php:`\TYPO3\CMS\Dashboard\Widgets\HorizontalBarChartWidget` – displays a bar
   chart with horizontal orientation (``indexAxis: 'y'``), ideal for ranking lists
   or categories with long labels.

*  :php:`\TYPO3\CMS\Dashboard\Widgets\PieChartWidget` – displays a pie chart
   useful for showing proportional relationships between data points.

*  :php:`\TYPO3\CMS\Dashboard\Widgets\PolarAreaChartWidget` – displays a polar area
   chart where all segments have equal angles and the radius reflects the data value.

*  :php:`\TYPO3\CMS\Dashboard\Widgets\RadarChartWidget` – displays a radar chart
   for visualizing multivariate data across multiple axes.

All five widgets follow the same registration pattern as the existing
:php:`\TYPO3\CMS\Dashboard\Widgets\BarChartWidget` and
:php:`\TYPO3\CMS\Dashboard\Widgets\DoughnutChartWidget` and accept a
:php:`ChartDataProviderInterface` implementation as their data source.


Impact
======

Integrators and developers can now register these additional chart widget types
directly via :file:`EXT:my_extension/Configuration/Services.yaml` without
requiring a third-party extension.

Example registration for a pie chart widget:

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

.. index:: Backend, ext:dashboard
