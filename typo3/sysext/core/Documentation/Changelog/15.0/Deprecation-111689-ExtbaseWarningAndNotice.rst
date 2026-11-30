.. include:: /Includes.rst.txt

.. _deprecation-111689-1796043031:

=========================================================
Deprecation: #111689 - Extbase Warning and Notice objects
=========================================================

See :issue:`111689`

Description
===========

The Extbase classes

*   :php:`\TYPO3\CMS\Extbase\Error\Warning`
*   :php:`\TYPO3\CMS\Extbase\Error\Notice`

and the following methods of
:php:`\TYPO3\CMS\Extbase\Error\Result` have been marked as deprecated:

*   :php:`addWarning()`
*   :php:`addNotice()`
*   :php:`getWarnings()`
*   :php:`getNotices()`
*   :php:`getFirstWarning()`
*   :php:`getFirstNotice()`
*   :php:`hasWarnings()`
*   :php:`hasNotices()`
*   :php:`getFlattenedWarnings()`
*   :php:`getFlattenedNotices()`

The classes and methods originate from the Flow framework. Neither the
validation nor the property mapping of TYPO3 Core creates warnings or
notices, and nothing in TYPO3 Core reads them.

Impact
======

Instantiating :php-short:`\TYPO3\CMS\Extbase\Error\Warning` or
:php-short:`\TYPO3\CMS\Extbase\Error\Notice` and calling any of the listed
methods of :php-short:`\TYPO3\CMS\Extbase\Error\Result` will trigger a PHP
:php:`E_USER_DEPRECATED` error. The classes and methods will be removed in
TYPO3 v16.0.

Affected installations
======================

Installations with extensions that create warning or notice objects, add them
to a :php-short:`\TYPO3\CMS\Extbase\Error\Result`, or read them from it.

The extension scanner reports usages of the classes as a strong match and
calls of :php:`getFirstWarning()`, :php:`getFirstNotice()`,
:php:`getFlattenedWarnings()` and :php:`getFlattenedNotices()` as a weak
match. The remaining method names are too generic to be detected reliably.

Migration
=========

There is no replacement in :php-short:`\TYPO3\CMS\Extbase\Error\Result`,
because TYPO3 Core never evaluates warnings or notices.

Anything that must make the validation fail is reported as
:php-short:`\TYPO3\CMS\Extbase\Error\Error` using :php:`Result->addError()`.
Note that an error, unlike a warning or notice, makes the validation fail.

Feedback for the user that must not make the validation fail is given by
the extension itself, for example as a
:php-short:`\TYPO3\CMS\Core\Messaging\FlashMessage` with a
:php-short:`\TYPO3\CMS\Core\Type\ContextualFeedbackSeverity`:

..  code-block:: php

    $flashMessage = new FlashMessage(
        'Value is unusual',
        '',
        ContextualFeedbackSeverity::WARNING
    );

.. index:: PHP-API, PartiallyScanned, ext:extbase
