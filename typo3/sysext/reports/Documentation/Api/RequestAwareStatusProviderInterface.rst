.. include:: /Includes.rst.txt

..  _RequestAwareStatusProviderInterface:

===================================
RequestAwareStatusProviderInterface
===================================

This interface extends
:php:interface:`TYPO3\\CMS\\Reports\\StatusProviderInterface`. It can be used
if information from the current request is required for the status message.

The status report module runs the providers of each group in an AJAX request
of their own, so the request passed to :php:`getStatus()` is that AJAX
request and not the request of the module. Do not derive links from the
current request URL. Build them with the backend :php:`UriBuilder` and the
route `system_reports_status` instead. The query argument `adminCmd` of the
module is forwarded to the AJAX requests.

The scheduler task :ref:`runs the providers without a request
<scheduler-task>`, :php:`getStatus()` then receives `null`.

.. include:: /CodeSnippets/Generated/RequestAwareStatusProviderInterface.rst.txt
