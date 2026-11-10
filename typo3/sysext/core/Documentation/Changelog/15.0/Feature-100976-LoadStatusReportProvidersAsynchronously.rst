..  include:: /Includes.rst.txt

..  _feature-100976-1794345765:

==============================================================
Feature: #100976 - Load status report providers asynchronously
==============================================================

See :issue:`100976`

Description
===========

The backend module :guilabel:`System > Reports > Status Report` no longer
runs all status providers before the page is shown. The page is rendered
immediately with a loading indicator per provider group (the value returned
by :php:`getLabel()`). The providers of each group are then executed by one
AJAX request, at most four at the same time, and their merged and sorted
results replace the indicator as soon as they arrive.

The highest severity of each provider group is stored after it has been run,
by the module as well as by the scheduler task. The system status notification
shown after login uses the highest of these values. A provider that throws an
exception is shown with an error status, which also counts as the highest
severity.

Impact
======

The status report is displayed without waiting for slow checks. Existing
status providers keep working without changes in most cases, but they are
now executed in a separate backend AJAX request with the same backend user:

*   :php:`RequestAwareStatusProviderInterface::getStatus()` receives the AJAX
    request. Links must not be derived from the current request URL, use the
    backend :php:`UriBuilder` with the route `system_reports_status` instead.
    The query argument `adminCmd` of the status report module is forwarded to
    the AJAX requests.

*   JavaScript modules and global assignments registered via the
    :php:`PageRenderer` in :php:`getStatus()` (for example
    :php:`loadJavaScriptModule()`) are transferred to the module and loaded
    after the statuses have been inserted. Other assets, such as stylesheets
    added via :php:`addCssFile()` or inline language labels, are not
    transferred and must be loaded by a JavaScript module instead.

*   The statuses are inserted into the page after it has been loaded.
    JavaScript reacting on the markup must listen to the bubbling DOM event
    `typo3:reports:status-provider-loaded`, which is dispatched on the
    wrapper of each group. :js:`event.detail.group` contains the group label.

*   Overridden versions of the template :file:`StatusReport.fluid.html` must
    be adapted: the variable `statusCollection` now maps the group title to the
    group label instead of a list of statuses, the variable
    `severityIconMapping` has been removed and the variable `adminCmd` has
    been added. The statuses of a group are rendered by the new template
    :file:`StatusReportProvider.fluid.html`, which receives the variables
    `statuses` and `severityIconMapping`.

*   The :sql:`sys_registry` entry `status.highestSeverity` of the namespace
    `tx_reports` is not written anymore. The system status notification is
    shown again once the status report has been opened or the scheduler task
    has been executed after the upgrade.

..  index:: Backend, JavaScript, ext:reports
