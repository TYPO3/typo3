..  include:: /Includes.rst.txt

..  _feature-78560-1792097596:

===================================================================================
Feature: #78560 - Allow dots and colons in tag names of GeneralUtility::array2xml()
===================================================================================

See :issue:`78560`

Description
===========

The method :php:`\TYPO3\CMS\Core\Utility\GeneralUtility::array2xml()` removes
all characters from tag names except alphanumeric characters, :php:`-` and
:php:`_`. This makes it impossible to create XML with names such as
:xml:`<ns:element>` or :xml:`<my.element>`.

The new option :php:`allowInTagName` allows to keep the characters
:php:`.` and :php:`:` in tag names. Other characters cannot be added, so the
generated XML stays well-formed.

Impact
======

By default, nothing changes. Passing the option in the :php:`$options` array
keeps the listed characters in the tag names, including nested elements.

..  code-block:: php

    use TYPO3\CMS\Core\Utility\GeneralUtility;

    $xml = GeneralUtility::array2xml(
        ['ns:element.name' => 'value'],
        '',
        0,
        'phparray',
        0,
        ['allowInTagName' => ['.', ':']]
    );

..  index:: PHP-API, ext:core
