..  include:: /Includes.rst.txt

..  _feature-111545-1795264320:

=======================================================
Feature: #111545 - Browse backend modules in a terminal
=======================================================

See :issue:`111545`

Description
===========

:bash:`vendor/bin/typo3 debug:backend:modules` gained the option
:bash:`--interactive`, short :bash:`-i`, to look around in the backend modules
in a terminal, with the browser known from :bash:`lowlevel:inspect -i`. The
browser comes with the package :composer:`typo3/cms-lowlevel`, without it the
option explains that the package is needed.

..  code-block:: bash

    # All modules
    vendor/bin/typo3 debug:backend:modules -i

    # Only the modules of the core
    vendor/bin/typo3 debug:backend:modules -i --core-only

Each module is one entry, grouped under the title of its main module and in
the order of the module tree. Its title is shown above the preview, which holds
what the table hides as well: access, icon, aliases, workspaces, submodules,
the labels as registered and the routes of the module. :kbd:`L` switches the
titles and descriptions between their label references and the English text.

Leaving with :kbd:`q` prints the identifier of the selected module to stdout,
while the browser itself draws on stderr, so the identifier can be captured in
a script:

..  code-block:: bash

    module=$(vendor/bin/typo3 debug:backend:modules -i)

Without the package :composer:`typo3/cms-lowlevel`, without a terminal on
stdin and stderr, and together with :bash:`--csv-export` or
:bash:`--no-interaction`, the command exits with code 2.

Impact
======

The registration of every backend module can be explored on the command line,
including the parts the table does not show.

..  index:: Backend, CLI, ext:backend
