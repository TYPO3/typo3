.. include:: /Includes.rst.txt

.. _breaking-111652-1764349335:

=============================================================================
Breaking: #111652 - Extbase methods `_isNew()` and `_getProperties()` removed
=============================================================================

See :issue:`111652` and :issue:`111651`

Description
===========

The methods :php:`_isNew()` and :php:`_getProperties()` have been removed
from :php:`\TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface` and
:php:`\TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject`.

Both methods were marked as :php:`@internal`.

:php:`_isNew()` only checked whether the uid of the object is :php:`null`,
which :php:`getUid()` already provides. The Core now uses
:php:`getUid() === null` instead.

:php:`_getProperties()` is not used by the Core anymore. It returned all
properties of an entity, including private ones, except for those whose name
starts with an underscore.

Although the methods were internal, they are documented as a breaking
change, because extensions are known to call them.


Impact
======

Calling :php:`_isNew()` or :php:`_getProperties()` on a domain object
triggers a PHP fatal error. A class that implements
:php:`DomainObjectInterface` is no longer required to implement the methods.


Affected installations
======================

Extensions that call :php:`_isNew()` or :php:`_getProperties()` on Extbase
domain objects, for example for debug output, exports or :php:`toArray()`
helpers.

The extension scanner finds calls to the methods as a weak match, as it only
matches the method name and cannot tell which class the method is called on.


Migration
=========

Ask the object for its uid instead of calling :php:`_isNew()`:

.. code-block:: php

   // Before
   if ($object->_isNew()) {
       // ...
   }

   // After
   if ($object->getUid() === null) {
       // ...
   }

Instead of :php:`_getProperties()`, read the properties in the entity itself,
for example with a dedicated method. Explicit getters for the properties that
are needed are the more robust solution.

.. code-block:: php

   // Before
   $properties = $blog->_getProperties();

   // After
   $properties = $blog->toArray();

   // A method of the entity class Blog
   public function toArray(): array
   {
       $properties = get_object_vars($this);
       foreach ($properties as $name => $value) {
           if (str_starts_with($name, '_')) {
               unset($properties[$name]);
           }
       }
       return $properties;
   }

.. index:: PHP-API, PartiallyScanned, ext:extbase
