..  include:: /Includes.rst.txt

..  _feature-111715-1796367994:

===============================================================
Feature: #111715 - Configure constants available in expressions
===============================================================

See :issue:`111715`

Description
===========

The expression functions :typoscript:`constant()` and :typoscript:`enum()` read
PHP constants and enum cases in TypoScript and TSconfig conditions, in the
conditions of site configurations and in the variants of EXT:form. They are
restricted to an allowlist, see :ref:`breaking-111715-1796290494`.

The new option
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants']`
adds constants and enum cases to this allowlist. Each entry is the name of a
constant, in which :php:`*` matches any characters except :php:`::`.

..  code-block:: php
    :caption: EXT:my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'][]
        = 'MyVendor\\MyExtension\\Domain\\Status::*';

The constants can then be used in a condition:

..  code-block:: typoscript

    [constant("MyVendor\\MyExtension\\Domain\\Status::ENABLED") == 1]
        page.10.value = Enabled
    [end]

Impact
======

Extensions and administrators decide which additional constants and enum cases
can be read in expressions.

..  index:: LocalConfiguration, TSConfig, TypoScript, ext:core
