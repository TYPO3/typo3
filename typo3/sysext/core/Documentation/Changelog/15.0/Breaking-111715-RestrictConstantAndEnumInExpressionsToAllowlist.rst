.. include:: /Includes.rst.txt

.. _breaking-111715-1796290494:

==============================================================================
Breaking: #111715 - Restrict constant() and enum() in expressions to allowlist
==============================================================================

See :issue:`111715`

Description
===========

Symfony ExpressionLanguage 8.2 deprecates its built-in expression functions
:typoscript:`constant()` and :typoscript:`enum()`, which read any PHP constant
or enum case. TYPO3 now provides both functions through Symfony's
:php:`\Symfony\Component\ExpressionLanguage\ConstantFunctionProvider`, which
only reads the constants and enum cases of an allowlist.

The functions are used in TypoScript and TSconfig conditions, in the
conditions of site configurations and in the variants of EXT:form. By default,
they read:

*   the PHP constants starting with :php:`PHP_`, e.g. :php:`PHP_VERSION`
*   the TYPO3 constants :php:`LF`, :php:`CR` and :php:`CRLF`
*   the class constants and enum cases in the namespace :php:`TYPO3\CMS`, e.g.
    :php:`\TYPO3\CMS\Core\Type\ContextualFeedbackSeverity::OK`

Further constants are allowed with the new setting
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants']`.
Each entry is a constant name, in which :php:`*` matches any characters except
:php:`::`.

Impact
======

Reading a constant or enum case that is not allowed throws a
:php:`\Symfony\Component\ExpressionLanguage\Exception\RuntimeException`
with the message "Constant "..." is not allowed.". A TypoScript or TSconfig
condition that reads such a constant fails with an exception, as it already
did for a constant that is not defined.

Affected installations
======================

Installations with conditions or form variants that use :typoscript:`constant()`
or :typoscript:`enum()` to read a constant other than the ones allowed by
default, for example a constant of an extension or a global constant defined
in :file:`config/system/additional.php`.

Migration
=========

Allow the constants in :file:`config/system/additional.php`, or in the
:file:`ext_localconf.php` of the extension that provides them:

..  code-block:: php
    :caption: EXT:my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'][]
        = 'MyVendor\\MyExtension\\Domain\\Status::*';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'][]
        = 'MY_EXTENSION_*';

.. index:: TSConfig, TypoScript, NotScanned, ext:core
