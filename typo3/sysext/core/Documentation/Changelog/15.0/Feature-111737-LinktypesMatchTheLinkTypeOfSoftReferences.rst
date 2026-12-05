..  include:: /Includes.rst.txt

..  _feature-111737-1796490000:

===================================================================
Feature: #111737 - Linktypes match the link type of soft references
===================================================================

See :issue:`111737`

Description
===========

Soft reference substitutions carry the link type of the link they have been
found in, see :ref:`feature-111730-1796461200`. The link validator now
passes it to the linktypes as :php:`linkType` of the reference properties,
next to the substitution :php:`type`.

:php:`\TYPO3\CMS\Linkvalidator\Linktype\AbstractLinktype->fetchType()`
selects a linktype if its identifier equals the link type or, as before, the
substitution type.

This way, an event listener for a custom link handler can add the soft
reference of a link as object, with a substitution type the reference index
understands, and still have it checked by its own linktype:

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/AppendShopLinkElements.php

    $event->addSoftReference(new SoftReference(
        $event->getSoftReferences()[$event->getKey()]->matchString,
        SoftReferenceSubstitution::forValue(
            $event->getTokenId(),
            (string)($linkParts['identifier'] ?? ''),
            'shop'
        )
    ));

A linktype with the identifier :php:`shop` extending
:php-short:`\TYPO3\CMS\Linkvalidator\Linktype\AbstractLinktype` checks
these links.

Impact
======

Linktypes for custom link handlers no longer need a custom substitution type
of the soft reference, which the reference index does not record.

..  index:: PHP-API, ext:linkvalidator
