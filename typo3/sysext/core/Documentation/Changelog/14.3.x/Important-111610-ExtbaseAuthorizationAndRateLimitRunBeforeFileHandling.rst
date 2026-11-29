..  include:: /Includes.rst.txt

..  _important-111610-1795972308:

============================================================================
Important: #111610 - Extbase authorization and rate limit run before uploads
============================================================================

See :issue:`111610`

Description
===========

The checks of the Extbase attributes :php:`#[Authorize]`
(see :ref:`feature-107826-1766220191`) and :php:`#[RateLimit]`
(see :ref:`feature-108982-1771078311`) are now evaluated before the file
uploads and file deletions of :php:`#[FileUpload]` properties are processed.

Previously, a request that was denied with HTTP 403 by :php:`#[Authorize]`,
or rejected with HTTP 429 by :php:`#[RateLimit]`, had already stored its
uploaded files in the configured upload folder and had already applied the
requested file deletions, although the action itself was not executed.
Denied and rate-limited requests no longer change any files.

As a consequence, an authorization callback now receives the action arguments
in the state before the file changes of the current request: new file
references are not yet attached, and file references selected for deletion
are not yet removed. The action itself and listeners of
:php:`\TYPO3\CMS\Extbase\Event\Mvc\BeforeActionCallEvent` still receive the
arguments with all file changes applied.

Authorization decides whether a user may perform an action on an object.
Rules about the submitted files, such as their number, type or size, belong
in the validation configuration of :php:`#[FileUpload]`, which is evaluated
before the authorization checks.

..  index:: PHP-API, ext:extbase
