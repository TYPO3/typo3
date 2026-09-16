..  include:: /Includes.rst.txt

..  _important-91029-1789587440:

==========================================================================
Important: #91029 - Validation errors of nested objects are no longer lost
==========================================================================

See :issue:`91029`

Description
===========

:php:`\TYPO3\CMS\Extbase\Validation\ValidatorResolver` caches one base
validator conjunction per class name. A model that refers to its own type -
directly or through a collection, for example a post holding related posts -
is therefore validated by the very same validator instance that is validating
the outer object at that moment.

:php:`validate()` started a fresh result object on every call and returned it
afterwards. A nested call thus discarded the result of the outer call that had
not finished yet, together with every error already collected in it. The outer
object was reported as valid although it was not, and no error message and no
exception pointed to what had happened.

A nested object referring back to an object that is still being validated
received that running result as its own. Once the nested object had collected
an error, merging the results ran out of memory.

:php:`validate()` now remembers the result of a running call and restores it
when the nested call is done. An object that is referred to again reports
a copy of the errors it has collected so far. This affects
:php:`\TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator` and therefore
every validator built on it, including
:php:`GenericObjectValidator` and :php:`CollectionValidator`.

Extbase forms and controller argument validation report these errors again.
Objects that were wrongly considered valid are now correctly rejected, so an
installation that unknowingly relied on the missing validation will see
validation errors where a record was previously saved without complaint. That
is the intended behaviour, but it is worth knowing when updating.

..  index:: PHP-API, ext:extbase
