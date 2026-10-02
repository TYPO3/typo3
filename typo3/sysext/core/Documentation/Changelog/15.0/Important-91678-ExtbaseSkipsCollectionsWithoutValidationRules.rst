..  include:: /Includes.rst.txt

..  _important-91678-1790970143:

====================================================================
Important: #91678 - Extbase skips collections without rules to check
====================================================================

See :issue:`91678`

Description
===========

When a domain object is passed to an Extbase controller action, it is
validated against the rules of its model, which are declared with the
:php:`#[Validate]` attribute. This validation followed every collection
property, such as an :php:`ObjectStorage`, even if the elements of the
collection had no validation rule at all.

Because of this, any model with a collection property was validated as well
when it was referenced from another model. Lazy-loaded relations were then
loaded from the database, and all elements of all collections were iterated,
only to find nothing to check. With nested models, a single action call could
cause a large number of getter calls and database queries.

Collection properties are now only validated if the element class, or any
class related to it, declares validation rules. A model that only consists of
such collections and properties without rules is not validated anymore, and
lazy relations pointing to it stay unloaded.

Validation results do not change, as the skipped collections could not
produce any error. The only exception is a property that is declared as a
collection without a native type, but holds another value: The error
"The given subject was not a collection." is no longer reported for it, if
its elements have nothing to validate.

Extensions that used :php:`#[IgnoreValidation]` on action arguments solely to
work around the performance impact may reconsider removing it.

..  index:: PHP-API, ext:extbase
