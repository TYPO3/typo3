..  include:: /Includes.rst.txt

..  _feature-111375-1794218567:

=====================================================================
Feature: #111375 - Browse the Configuration module data in a terminal
=====================================================================

See :issue:`111375`

Description
===========

:bash:`vendor/bin/typo3 lowlevel:inspect` gained the option
:bash:`--interactive`, short :bash:`-i`, to look around in the data of the
:guilabel:`System > Configuration` backend module in a terminal.

..  code-block:: bash

    # Start on the list of providers
    vendor/bin/typo3 lowlevel:inspect -i

    # Start inside a provider
    vendor/bin/typo3 lowlevel:inspect -i tca tt_content

Each screen shows one level: its keys on the left and the selected entry on the
right, as a small tree or as the complete value. The arrow keys move and go in
and out, also with the keys known from :bash:`less` and :bash:`vim`. :kbd:`/`
searches keys and values below the current level like the search of the backend
module, :kbd:`n` and :kbd:`N` go to the next and previous hit. :kbd:`L` switches
between raw label references and translated labels, starting with the state of
:bash:`--resolve-labels`. :kbd:`?` lists all keys. :kbd:`Ctrl` + :kbd:`Z`
suspends it like any other terminal program, and :bash:`fg` resumes it.

Leaving with :kbd:`q` prints the :bash:`lowlevel:inspect` call for the selected
entry to stdout, while the browser itself draws on stderr. The call can be run
again, for example with :bash:`--json`, or captured in a script:

..  code-block:: bash

    path=$(vendor/bin/typo3 lowlevel:inspect -i tca)

Without a terminal on stdin and stderr, and together with :bash:`--flat`,
:bash:`--json`, :bash:`--depth`, :bash:`--no-size-limit` or
:bash:`--no-interaction`, the command exits with code 2.

Impact
======

The configuration, TCA, routes, event listeners and the other data of the
Configuration module can be explored on the command line without knowing the
exact keys in advance.

..  index:: CLI, ext:lowlevel
