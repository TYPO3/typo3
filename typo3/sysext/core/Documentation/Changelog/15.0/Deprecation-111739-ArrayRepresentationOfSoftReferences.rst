..  include:: /Includes.rst.txt

..  _deprecation-111739-1796493600:

==============================================================
Deprecation: #111739 - Array representation of soft references
==============================================================

See :issue:`111739`

Description
===========

Soft reference parsers return their matches as
:php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference` objects,
see :ref:`feature-111730-1796461200`. The array representation of the
matches has been marked as deprecated:

*   :php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult->getMatchedElements()`
*   Passing matches as arrays to
    :php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult::create()`
*   :php:`\TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent->getElements()`
*   :php:`\TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent->setElements()`
*   :php:`\TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent->addElements()`

Impact
======

Calling the listed methods, or passing an array as match to
:php:`SoftReferenceParserResult::create()`, triggers a PHP
:php:`E_USER_DEPRECATED` error. The array representation will be removed in
TYPO3 v16.0.

Affected installations
======================

Installations with custom soft reference parsers returning their matches as
arrays, with code reading the matches of soft reference parsers as arrays, or
with event listeners for custom link handlers adding their matches as arrays.

The extension scanner reports usages of :php:`getMatchedElements()` as a
weak match. The method names of the event are too generic to be detected
reliably.

Migration
=========

Create the matches as
:php-short:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference` objects with an optional
:php-short:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution`
and return them with :php:`SoftReferenceParserResult::fromSoftReferences()`:

..  code-block:: php
    :caption: Before

    return SoftReferenceParserResult::create('{softref:' . $tokenId . '}', [
        $tokenId => [
            'matchString' => $content,
            'subst' => [
                'type' => 'db',
                'recordRef' => 'tx_myextension_item:' . $uid,
                'tokenID' => $tokenId,
                'tokenValue' => $content,
            ],
        ],
    ]);

..  code-block:: php
    :caption: After

    return SoftReferenceParserResult::fromSoftReferences('{softref:' . $tokenId . '}', [
        $tokenId => new SoftReference(
            $content,
            SoftReferenceSubstitution::forRecord($tokenId, $content, 'tx_myextension_item', $uid)
        ),
    ]);

Read the matches with :php:`SoftReferenceParserResult->getSoftReferences()`.

Listeners of
:php-short:`\TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent`
use :php:`getSoftReferences()`, :php:`setSoftReferences()` and
:php:`addSoftReference()` instead, see
:ref:`feature-111730-1796461200`. A custom substitution type, which a
linktype of the link validator is selected by, becomes the link type of the
substitution, see :ref:`feature-111737-1796490000`.

..  index:: PHP-API, PartiallyScanned, ext:core
