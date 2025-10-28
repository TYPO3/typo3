.. include:: /Includes.rst.txt

..  _setup:

=====
Setup
=====

The redirects extension requires no extra configuration once it is installed.
However, it is recommended to familiarize yourself with
the settings and commands outlined in this page. Depending on your site and how
editing is handled, changes in the configuration and regular maintenance may be
required.

..  _site-configuration:

Site configuration
==================

The core comes with the following site settings for redirects which can be
configured per site.

..  _site-configuration-backend-module:

Configuration via backend module
---------------------------------

The redirect settings can be configured in the backend via
:guilabel:`Site Management > Settings`.

..  _site-configuration-yaml-files:

Configuration via YAML files
-----------------------------

..  _site-configuration-yaml-files-site-sets:

Sites using site sets (TYPO3 v13+)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

For sites using site sets, add the settings to
:file:`config/sites/<site>/settings.yaml`:

.. code-block:: yaml

   redirects.autoCreateRedirects: false
   redirects.autoCreateRedirectsForHiddenPages: false
   redirects.autoUpdateSlugs: true
   redirects.redirectTTL: 0
   redirects.httpStatusCode: 307

Alternatively, you can define these settings in your site package at
:file:`mysitepackage/Configuration/Sets/mysiteset/settings.yaml` to provide
defaults for all sites using this site set.

..  _site-configuration-yaml-files-legacy:

Legacy site configuration (TYPO3 v12 and earlier)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

In legacy installations without site sets, add the settings to
:file:`config/sites/<site>/config.yaml`:

.. code-block:: yaml

   settings:
     redirects:
       autoUpdateSlugs: true
       autoCreateRedirects: true
       redirectTTL: 0
       httpStatusCode: 307

.. hint::
   In older installations, the file is found in
   :file:`typo3conf/sites/<site>/config.yaml`.

..  _site-configuration-available-settings:

Available settings
------------------

The following settings apply to **automatically created redirects**.
TYPO3 comes with working defaults. It is not necessary to configure these
settings if you use the defaults.

**autoUpdateSlugs**
   Automatically update slugs of all sub pages (default: ``true``)

**autoCreateRedirects**
   Automatically create redirects for pages with a new slug (works only in
   LIVE workspace) (default: ``true``)

**autoCreateRedirectsForHiddenPages**
   Automatically create redirects also for pages which are hidden or whose
   start time lies in the future when their slug changes. Their previous URL
   was not publicly reachable, so no redirect is created for them by default.
   The slugs of their sub pages are updated in either case (default:
   ``false``)

   ..  versionadded:: 15.0

**redirectTTL**
   Time To Live in days for redirect records to be created - ``0`` disables
   TTL, no expiration (default: ``0``)

**httpStatusCode**
   HTTP status code for automatically created redirects, see
   `MDN: HTTP Redirections <https://developer.mozilla.org/en-US/docs/Web/HTTP/Redirections#Temporary_redirections>`__
   (default: ``307``)

The `httpStatusCode` does not affect the default status code for manually created
redirects. This can be adjusted via TCA
:php:`$GLOBALS['TCA']['sys_redirect']['columns']['target_statuscode']['config']['default']`.

..  versionchanged:: 12.1
    Since TYPO3 v12.1, automatically created redirect records are stored on the
    configured root page ID of the site. Previously, they were initially stored
    on the top root page or later on the changed page.

.. seealso::

    The `settings` in the site configuration are generally explained in
    "TYPO3 Explained" > :ref:`t3coreapi:sitehandling-settings`.

..  _console-commands:

Console commands
================

As for commands in general, it is possible to execute them via the command
line or via the TYPO3 scheduler in the backend.
Please see the general information about this in "TYPO3 Explained" >
:ref:`t3coreapi:symfony-console-commands-cli`.

We explain executing the commands from the command line here, it is recommended
to automate regular execution, e.g. via cron.

..  _redirects-cleanup:

redirects:cleanup
-----------------

The CLI command `redirects:cleanup` can be used to periodically cleanup existing
redirects under given conditions.

Use `-h` to see all options:

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:cleanup -h

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:cleanup -h


**Example 1:** Remove all redirects with less than 50 hits **and** older than 30
days.

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:cleanup -c 50 -a 30

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:cleanup -c 50 -a 30


.. hint::

    The `-c` option does nothing if the
    :ref:`hitcounter feature toggle <hit-counter>` is not enabled. Be careful
    when using the `-c` (= `--hitCount`) option. It is advised to combine it with
    `-a`, otherwise this will also cleanup redirects which were just created and
    did not have the possibility to accumulate any hits.

**Example 2:** Clean all redirects for domains foo.com and bar.com older than 90 days
and with hit counter less than 100 which start with the source path `/foo/bar`
and have a status code of 302 or 303.

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:cleanup --domain foo.com --domain bar.com \
            --age 90 --hitCount 100 --path "/foo/bar%" --statusCode 302 --statusCode 303

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:cleanup redirects:cleanup --domain foo.com --domain bar.com \
            --age 90 --hitCount 100 --path "/foo/bar%" --statusCode 302 --statusCode 303


**Example 3:** List all redirects which the given constraints would remove,
without removing anything, by adding the `--dry-run` option.

..  versionadded:: 15.0
    :changelog: feature-110603-1789401735

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:cleanup --domain foo.com --dry-run

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:cleanup --domain foo.com --dry-run


..  hint::

    Since a cleanup deletes redirects permanently, it is recommended to verify
    new constraints with `--dry-run` first.


..  _redirects-checkintegrity:

redirects:checkintegrity
------------------------

The checkintegrity command checks existing redirects for conflicts. A typical
conflict may be a :ref:`redirect loop <redirect-loop>`. In this case the source
and target point to the same page or the redirect loop affects a number of
redirects, each redirecting to the next and looping back to the first, e.g.
`/a => b, /b => /a`.

.. warning::

    Currently, there are known problems where the checkintegrity command
    may report false positives. This can happen if additional routing enhancers
    / decorators are in place.

Example usage to check all sites:

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:checkintegrity

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:checkintegrity

Check only the site mysite:

..  tabs::

    ..  group-tab:: Composer-based installation

        ..  code-block:: bash

            vendor/bin/typo3 redirects:checkintegrity mysite

    ..  group-tab:: Legacy installation

        ..  code-block:: bash

            typo3/sysext/core/bin/typo3 redirects:checkintegrity mysite

This will output one line per redirect conflict. The output may look like
this:

.. code-block:: none

    Redirect (Host: *, Path: /test-1) conflicts with http://mysite/test-1

You can now search for the affected redirects in the redirects module, e.g.
by filtering with *Source Path* `/test-1`.

..  versionchanged:: 14.3.10
    :changelog: important-89325-1792047896

The command also finds redirects that are never used. A redirect is
shadowed when another enabled redirect always matches first: for every
request that the redirect would match, and at any time that it is active.
The command sets the integrity status of such a redirect to `shadowed`
(:php:`\TYPO3\CMS\Redirects\Utility\RedirectConflict::SHADOWED`). The
redirects module shows it as **Shadowed by another redirect**, and you can
filter the list by this status.

The check compares:

*   **Source Domain**, where an empty domain is the same as `*`,
*   **Source Path**, ignoring a trailing slash,
*   :guilabel:`Is regular expression?` and :guilabel:`Respect GET Parameters`,
    where regular expressions are only compared as text,
*   the start and end time of both redirects.

Disabled redirects are never reported. Neither are redirects that overlap
with another redirect for only a part of their active time. A redirect for
a specific domain is not shadowed by a redirect for all domains (`*`),
because TYPO3 matches the specific domain first.

After an update, the command can therefore report redirects that already
existed. Remove or change them. The next run of the command resets their
status.

..  versionchanged:: 14.3.11

    Before, only the command updated the shadowed status.

Saving, changing or deleting a redirect also updates the shadowed status
of every redirect with the same source domain. The backend then warns
about a redirect that shadows another one or is shadowed itself. It does
not prevent saving, since a shadowed redirect can be intended.

..  _editor-permission:

Configure editor permission
===========================

By default, editors (without admin privileges) cannot access redirects directly and they cannot
revert automatic redirects. This can be problematic, because the notification
with the option to revert redirects and the notification that they were reverted
appears regardless, even if an editor does not have access and the redirects
are not reverted.

In order to make **reverting redirects** possible for non-admin backend users,
configure this in the backend group :guilabel:`Access Lists` tab:

-   Activate :guilabel:`Redirect [sys_redirect]` in :guilabel:`Tables (listing)`
-   Activate :guilabel:`Redirect [sys_redirect]` in :guilabel:`Tables (modify)`

In order to give editors full access to the **redirects module**, give them
access to the :sql:`sys_redirect` table as outlined above and configure this in
the backend group :guilabel:`Access Lists` tab:

-   Activate :guilabel:`Link Management > Redirects [redirects]` in
    :guilabel:`Modules`.

.. warning::

    It is recommended to only give trusted and experienced backend users access
    to the redirects module because they will have access to all redirects for
    the entire installation and may unintentionally wreak havoc on the site.

    Especially problematic can be redirect loops because they result in
    broken pages, but these can be detected, using :ref:`redirects:checkintegrity
    <redirects-checkintegrity>`.

By default the fields *Source Domain*, *Source Path* and *Target* are enabled,
the rest are excluded fields, which must be enabled for the respective backend user
group in the :guilabel:`Access Lists` tab > :guilabel:`Allowed excludefields` >
:guilabel:`Redirect`.

.. figure:: ../Images/RedirectAllowedExcludefields.png
    :class: shadow

    Allowed excludefields

..  _hit-counter:

Hit counter
===========

The hit counter can be activated via
:ref:`Feature Toggle <t3coreapi:feature-toggles>`, either in the backend in
:guilabel:`Settings` > :guilabel:`Feature Toggles` >
:guilabel:`Redirects: hit count` or in the
configuration file :file:`system/settings.php` or
:file:`system/additional.php`.

.. code-block:: php

    'SYS' => [
        'features' => [
            'redirects.hitCount' => true
        ],
    ],

This feature toggle is disabled by default, because it comes with a small performance
impact that requires additional SQL :sql:`UPDATE` queries.

Every time a page is accessed the hit counter will be incremented. Based on the
hit counter, a delete policy for unnecessary redirects can be defined.

Visit the :ref:`redirects:cleanup <redirects-cleanup>` with the option
`-c` for more information.


..  _system-reports:

System reports
==============

The redirect conflicts will also be shown in the system report, available
via :guilabel:`Reports` > :guilabel:`Status Report` in the TYPO3 backend.

It is required to run `redirects:checkintegrity` regularly, so that the results
can be displayed in the report.
The information is stored in the registry (:sql:`sys_registry` table in the
database).

.. figure:: ../Images/SystemReportConflicts.png
    :class: with-shadow

    Redirect conflicts in system report

In case :ref:`redirects:checkintegrity <redirects-checkintegrity>` was not run
within the last 24 hours an additional informational status will appear in the
report:

..  attention::
    List of conflicting redirects may not be up to date!
    Regularly run the console command `redirects:checkintegrity`.

This can be configured in the extension configuration with these 2 settings:

*   :ref:`showCheckIntegrityInfoInReports <extconf_showCheckIntegrityInfoInReports>`
*   :ref:`showCheckIntegrityInfoInReportsSeconds <extconf_showCheckIntegrityInfoInReportsSeconds>`

..  _extconf:

Extension configuration
=======================

**Reports**

..  _extconf_showCheckIntegrityInfoInReports:

..  confval:: Show information in reports if checkintegrity was not run.

    :Field: showCheckIntegrityInfoInReports

    Show informational status in the reports if redirects:checkintegrity was
    not run within the last 24 hours, or rather the number of seconds indicated
    in the setting
    :ref:`showCheckIntegrityInfoInReportsSeconds <extconf_showCheckIntegrityInfoInReportsSeconds>`.

..  _extconf_showCheckIntegrityInfoInReportsSeconds:

..  confval:: Number of seconds to consider last checkintegrity report.

    :Field: showCheckIntegrityInfoInReportsSeconds
    :Default: 86400 (is 24 hours in seconds)

    Number of seconds which must pass until the informational message is shown
    about checkintegrity in the reports.
