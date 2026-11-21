..  include:: /Includes.rst.txt

..  _feature-111544-1795264319:

======================================================
Feature: #111544 - Browse backend routes in a terminal
======================================================

See :issue:`111544`

Description
===========

:bash:`vendor/bin/typo3 debug:backend:routes` gained the option
:bash:`--interactive`, short :bash:`-i`, to look around in the backend routes
in a terminal, with the browser known from :bash:`lowlevel:inspect -i`. The
browser comes with the package :composer:`typo3/cms-lowlevel`, without it the
option explains that the package is needed.

..  code-block:: bash

    # All routes
    vendor/bin/typo3 debug:backend:routes -i

    # Only the routes whose name contains "record"
    vendor/bin/typo3 debug:backend:routes -i --filter=record

Each route is one entry, grouped by its type: module, route and AJAX route.
Method and path are shown above the preview of the selected route, which holds
the fields of :bash:`--json`. Its options can be opened like any other level,
objects in them show their properties. :kbd:`/` searches names, paths, targets
and options. The options :bash:`--filter`, :bash:`--limit` and
:bash:`--access` narrow the routes before the browser opens.

Leaving with :kbd:`q` prints the name of the selected route to stdout, while
the browser itself draws on stderr, so the name can be captured in a script:

..  code-block:: bash

    route=$(vendor/bin/typo3 debug:backend:routes -i --filter=record)

Without the package :composer:`typo3/cms-lowlevel`, without a terminal on
stdin and stderr, and together with :bash:`--json` or :bash:`--no-interaction`,
the command exits with code 2.

Impact
======

The backend routes, their targets and options can be explored on the command
line without scrolling through the whole table.

..  index:: Backend, CLI, ext:backend
