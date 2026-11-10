:navigation-title: Scheduler task

.. include:: /Includes.rst.txt
..  _scheduler-task:

=====================================
Scheduler task "System Status Update"
=====================================

If the system extension :composer:`typo3/cms-scheduler` is installed,
you can create automatic reports with the help of a scheduler task.

To create a task for the reports functionality go to
:guilabel:`Administration > Scheduler`, click on :guilabel:`+ (add Task)` and chose
:guilabel:`System Status Update (reports)` as :guilabel:`Class`.

Enter :guilabel:`Notification Email Addresses` where the reports should be sent
and chose whether you want to be informed with each run.

The remaining settings are standard task settings provided by the scheduler
extension.

The task collects the statuses of all registered status providers. A provider
implementing :php:interface:`TYPO3\\CMS\\Reports\\ExtendedStatusProviderInterface`
contributes its detailed status instead. The task runs without an HTTP request,
so a :php:interface:`TYPO3\\CMS\\Reports\\RequestAwareStatusProviderInterface`
receives `null` and should skip checks that need a request. A provider that
throws an exception is reported as an error in the notification mail.

.. figure:: /Images/SchedulerTask.png
   :alt: TYPO3 Backend module "Scheduler", "New task" popup, Category "Reports"

   Create a :guilabel:`System Status Update` task in module :guilabel:`Administration > Scheduler`

..  _scheduler-task-mail:

System status notification mail
===============================

You will receive mails looking like this:

.. code-block:: text
    :caption: Example mail from the System status notification

    This report contains all System Status Notifications from your TYPO3
    installation. Please check the status report for more information.

    Site: [DDEV] TYPO3

    Issues:
    [WARN] System environment check                 - 1 Test(s)
    ### Trusted hosts pattern is insecure: 1
