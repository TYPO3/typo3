..  include:: /Includes.rst.txt

..  _feature-106507-1797539692:

================================================================
Feature: #106507 - Session backends can look up sessions by user
================================================================

See :issue:`106507`

Description
===========

When the password of a user is changed or reset, TYPO3 removes the sessions of
that user. For this purpose, session backends can implement the new optional
interface
:php:`\TYPO3\CMS\Core\Session\Backend\UserAwareSessionBackendInterface`.
Its method :php:`getByUserId()` returns the sessions of a single user.

:php:`\TYPO3\CMS\Core\Session\Backend\DatabaseSessionBackend` implements the
interface, so the memory needed to invalidate sessions no longer depends on the
total number of stored sessions.

Session backends that do not implement the interface keep working: TYPO3 loads
all their sessions and filters them by user, as before. This includes
:php:`\TYPO3\CMS\Core\Session\Backend\RedisSessionBackend`. Custom session
backends that can efficiently select sessions by user should implement the
interface.

Impact
======

Changing or resetting a password only fetches the sessions of the affected
user from the database, so the memory usage no longer depends on the total
number of sessions.

..  index:: PHP-API, ext:core
