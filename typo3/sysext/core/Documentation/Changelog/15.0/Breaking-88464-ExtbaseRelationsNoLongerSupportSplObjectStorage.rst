.. include:: /Includes.rst.txt

.. _breaking-88464-1798114257:

======================================================================
Breaking: #88464 - Extbase rejects `SplObjectStorage` as relation type
======================================================================

See :issue:`88464`

Description
===========

Extbase treated :php:`\SplObjectStorage` as a collection type for relations,
but never filled it. Eager relations and lazy relations with a native type
ended in a PHP :php:`TypeError`. A lazy relation declared only with
:php:`@var` returned an empty object of the related model instead of the
collection.

The type is no longer supported. The collection type for relations is
:php:`\TYPO3\CMS\Extbase\Persistence\ObjectStorage`.


Impact
======

Reading a record into a model with such a property throws an
:php:`\TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnsupportedRelationException`
that names the property. This happens when the record is mapped, also for lazy
relations and also if the record has no related records. Only a column with the
value :sql:`NULL` is skipped, as for any other property.

For lazy relations declared only with :php:`@var` this is new: such models
could be loaded before if the record had related records and the relation was
not used.

Saving a model is not checked. As before, Extbase does not save new related
objects in an :php:`\SplObjectStorage`, does not update relations that are
stored in the related record, and does not report this.


Affected installations
======================

Extensions with Extbase models that declare a property for a TCA column as
:php:`\SplObjectStorage`, by native type or :php:`@var`.

Not affected is :php:`\SplObjectStorage` in properties without a TCA column,
in other classes, and as data given to validators.


Migration
=========

Replace :php:`\SplObjectStorage` with :php:`ObjectStorage` in the native type,
the :php:`@var` annotation and the initialization of the property.

Initialize the property in :php:`initializeObject()` and call this method from
the constructor. Extbase does not call the constructor when it creates a model
from a database record, but it calls :php:`initializeObject()`.

.. code-block:: php

   // Before
   /**
    * @var \SplObjectStorage<Post>
    */
   protected \SplObjectStorage $posts;

   public function __construct()
   {
       $this->posts = new \SplObjectStorage();
   }

   // After
   use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

   /**
    * @var ObjectStorage<Post>
    */
   protected ObjectStorage $posts;

   public function __construct()
   {
       $this->initializeObject();
   }

   public function initializeObject(): void
   {
       $this->posts = new ObjectStorage();
   }

.. index:: PHP-API, NotScanned, ext:extbase
