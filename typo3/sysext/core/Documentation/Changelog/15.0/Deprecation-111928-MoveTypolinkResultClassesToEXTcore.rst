..  include:: /Includes.rst.txt

..  _deprecation-111928-1797514171:

=================================================================
Deprecation: #111928 - Move typolink result classes to `EXT:core`
=================================================================

See :issue:`111928`

Description
===========

The value object of a generated link, its interface and the exception thrown
when no link can be generated have been moved from `EXT:frontend` to
`EXT:core`. They are part of the new
:php:`\TYPO3\CMS\Core\LinkHandling\LinkFactoryInterface`, which is
available in `EXT:core`.

The following classes have been moved, and their old class names deprecated:

* :php:`\TYPO3\CMS\Frontend\Typolink\LinkResult` is now
  :php:`\TYPO3\CMS\Core\LinkHandling\LinkResult`
* :php:`\TYPO3\CMS\Frontend\Typolink\LinkResultInterface` is now
  :php:`\TYPO3\CMS\Core\LinkHandling\LinkResultInterface`
* :php:`\TYPO3\CMS\Frontend\Typolink\UnableToLinkException` is now
  :php:`\TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException`

The old class names are registered as aliases via
:php-short:`TYPO3\ClassAliasLoader\ClassAliasMap` and continue to work in
TYPO3 v15.

:php:`\TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException`
now extends :php:`\TYPO3\CMS\Core\Exception` instead of
:php:`\TYPO3\CMS\Frontend\Exception`.

Impact
======

The extension scanner reports usages of the old class names.

The old class names will be removed in TYPO3 v16.

Affected installations
======================

Extensions that use one or more of the old class names listed above, for
example custom typolink builders returning a link result, event listeners
for :php:`\TYPO3\CMS\Frontend\Event\AfterLinkIsGeneratedEvent` or code
catching the exception.

Extensions catching :php:`\TYPO3\CMS\Frontend\Exception` to handle a link
that could not be generated no longer catch it.

Migration
=========

Replace the old class names with the new ones:

..  code-block:: diff
    :caption: EXT:my_extension/Classes/Typolink/MyLinkBuilder.php

    -use TYPO3\CMS\Frontend\Typolink\LinkResult;
    -use TYPO3\CMS\Frontend\Typolink\LinkResultInterface;
    -use TYPO3\CMS\Frontend\Typolink\UnableToLinkException;
    +use TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException;
    +use TYPO3\CMS\Core\LinkHandling\LinkResult;
    +use TYPO3\CMS\Core\LinkHandling\LinkResultInterface;

Catch :php:`\TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException`
directly instead of :php:`\TYPO3\CMS\Frontend\Exception`.

..  index:: Frontend, PHP-API, FullyScanned, ext:frontend
