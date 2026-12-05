..  include:: /Includes.rst.txt

..  _feature-111730-1796461200:

===========================================================
Feature: #111730 - Provide soft references as value objects
===========================================================

See :issue:`111730`

Description
===========

Soft reference parsers return the matches found in the content of a field as
:php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult`.
Until now, the matches were only available as nested arrays, which are
documented in the class comment only.

The matches are now available as value objects as well:

:php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference`
    The matched string, an optional substitution and an optional error
    message.

:php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution`
    The token ID and the token value which replaces the token in the content,
    and whether the value references a record (table and uid) or is a plain
    value, such as a URL, an email address or a phone number. It is created
    with :php:`forRecord()` or :php:`forValue()`. The property
    :php:`linkType` tells the kind of link the value has been found in: the
    type of :php:`\TYPO3\CMS\Core\LinkHandling\LinkService`, such as
    :php:`page`, :php:`url` or :php:`email`, or the identifier of a custom link
    handler. The link type is not part of the array representation.

:php:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceTargetType`
    The enum :php:`Record` or :php:`Value`, backed by the former type strings
    :php:`'db'` and :php:`'string'`.

Parsers can create their result from these objects, consumers read them with
:php:`getSoftReferences()`. The keys of the matches are kept, the reference
index stores them as :sql:`softref_id`. All soft reference parsers of the Core
create value objects now.

..  code-block:: php
    :caption: EXT:my_extension/Classes/SoftReference/MyParser.php

    use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
    use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult;
    use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;

    return SoftReferenceParserResult::fromSoftReferences(
        '{softref:' . $tokenId . '}',
        [
            new SoftReference(
                $content,
                SoftReferenceSubstitution::forRecord($tokenId, (string)$uid, 'tx_myextension_item', $uid)
            ),
        ]
    );

Soft references of custom link handlers
---------------------------------------

The soft reference parsers :php:`typolink` and :php:`typolink_tag` dispatch
the PSR-14 event
:php:`\TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent` for
links of a type they do not know, for example links of a custom link handler.

Listeners can now add the soft reference of such a link as
:php-short:`\TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference` object
with :php:`addSoftReference()`, which marks the event as resolved. The soft
references found so far are available with :php:`getSoftReferences()`, the
one of the current link under the key :php:`getKey()`, which is also the key
:php:`addSoftReference()` stores the soft reference under. If the soft reference
has a substitution, the parser replaces the link with its token in the content,
unless the listener has changed the content with :php:`setContent()`. This
works the same for the soft reference parsers :php:`typolink` and
:php:`typolink_tag`.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/AppendShopLinkElements.php

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent;
    use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
    use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;

    #[AsEventListener]
    final class AppendShopLinkElements
    {
        public function __invoke(AppendLinkHandlerElementsEvent $event): void
        {
            $linkParts = $event->getLinkParts();
            if (($linkParts['type'] ?? '') !== 'shop') {
                return;
            }
            $uid = (int)($linkParts['uid'] ?? 0);
            $event->addSoftReference(new SoftReference(
                $event->getSoftReferences()[$event->getKey()]->matchString,
                SoftReferenceSubstitution::forRecord(
                    $event->getTokenId(),
                    (string)$uid,
                    'tx_shop_product',
                    $uid,
                    'shop'
                )
            ));
        }
    }

Matches as arrays
-----------------

Results created from arrays with :php:`SoftReferenceParserResult::create()`
keep working, :php:`create()` also accepts objects and arrays mixed.
:php:`getSoftReferences()` converts arrays, and :php:`getMatchedElements()`
still returns the array representation. Elements added to the event as arrays
with :php:`addElements()` are kept as they are, including substitutions of a
custom type. A substitution of the type :php:`'external'`, used by the
typolink soft reference parsers for URLs in earlier versions, is a value.
Substitutions of other unknown types are not converted, as before they are
not added to the reference index.

Impact
======

Soft reference parsers, listeners for custom link handlers and code consuming
the results of soft reference parsers can work with typed objects instead of
nested arrays.

The reference index now adds substitutions of the type :php:`'external'` as
:sql:`_STRING` rows, like substitutions of the type :php:`'string'`. Before,
it skipped them. No soft reference parser of the Core creates this type
anymore, but parsers of extensions may still do so. Run the reference index
update to add these rows for existing records.

..  index:: PHP-API, ext:core
