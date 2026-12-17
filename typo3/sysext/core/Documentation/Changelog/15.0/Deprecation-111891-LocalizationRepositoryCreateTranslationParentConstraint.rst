..  include:: /Includes.rst.txt

..  _deprecation-111891-1797525312:

==================================================================================
Deprecation: #111891 - LocalizationRepository->createTranslationParentConstraint()
==================================================================================

See :issue:`111891`

Description
===========

The protected method
:php:`\TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository->createTranslationParentConstraint()`
has been marked as deprecated and will be removed in TYPO3 v16.0.

The Core does not use it any more: the translation lookups of
:php-short:`\TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository`
decide by the translation parent of a record, see :ref:`important-97266-1795025430`.


Impact
======

Calling the method from a subclass triggers a PHP :php:`E_USER_DEPRECATED`
error.


Affected installations
======================

Installations with extensions that extend
:php-short:`\TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository`
and call :php:`createTranslationParentConstraint()`. The extension scanner
reports such calls as weak match.


Migration
=========

Use the public methods :php:`getRecordTranslation()` and
:php:`getRecordTranslations()` of
:php-short:`\TYPO3\CMS\Backend\Domain\Repository\Localization\LocalizationRepository`
to look up the translations of a record.

..  index:: PHP-API, PartiallyScanned, ext:backend
