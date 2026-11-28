.. include:: /Includes.rst.txt

.. _breaking-111652-1764349335:

=====================================================
Breaking: #111652 - Extbase method `_isNew()` removed
=====================================================

See :issue:`111652`

Description
===========

The method :php:`_isNew()` has been removed from
:php:`\TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface` and
:php:`\TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject`.

The method was marked as :php:`@internal` and only checked whether the uid
of the object is :php:`null`, which :php:`getUid()` already provides. The
Core now uses :php:`getUid() === null` instead.

Although the method was internal, it is documented as a breaking change,
because extensions are known to call it.


Impact
======

Calling :php:`_isNew()` on a domain object triggers a PHP fatal error.


Affected installations
======================

Extensions that call :php:`_isNew()` on Extbase domain objects.

The extension scanner finds calls to the method as a weak match.


Migration
=========

Ask the object for its uid instead:

.. code-block:: php

   // Before
   if ($object->_isNew()) {
       // ...
   }

   // After
   if ($object->getUid() === null) {
       // ...
   }

.. index:: PHP-API, PartiallyScanned, ext:extbase
