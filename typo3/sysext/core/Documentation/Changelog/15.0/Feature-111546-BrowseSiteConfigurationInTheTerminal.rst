..  include:: /Includes.rst.txt

..  _feature-111546-1795264322:

==============================================================
Feature: #111546 - Browse the site configuration in a terminal
==============================================================

See :issue:`111546`

Description
===========

:bash:`vendor/bin/typo3 site:show` gained the option :bash:`--interactive`,
short :bash:`-i`, to look around in the configuration of all sites in a
terminal, with the browser known from :bash:`lowlevel:inspect -i`. The browser
comes with the package :composer:`typo3/cms-lowlevel`, without it the option
explains that the package is needed.

..  code-block:: bash

    # Start on the list of sites
    vendor/bin/typo3 site:show -i

    # Start inside one site
    vendor/bin/typo3 site:show -i main

Each site is one entry, with its base shown above the preview. Languages, route
enhancers, error handling and settings can be opened like any other level, and
:kbd:`/` searches keys and values. With :bash:`--interactive` the identifier of
the site is optional. Without it, :bash:`site:show` still needs the
identifier.

Leaving with :kbd:`q` prints the selected part of the configuration as YAML to
stdout, in the same form as :bash:`site:show`, while the browser itself draws
on stderr:

..  code-block:: bash

    vendor/bin/typo3 site:show -i main > route-enhancers.yaml

Without the package :composer:`typo3/cms-lowlevel`, without a terminal on
stdin and stderr, and together with :bash:`--no-interaction`, the command exits
with code 2.

Impact
======

Large site configurations can be explored on the command line, and a part of
them can be copied as YAML, for example into the configuration of another site.

..  index:: CLI, YAML, ext:core
