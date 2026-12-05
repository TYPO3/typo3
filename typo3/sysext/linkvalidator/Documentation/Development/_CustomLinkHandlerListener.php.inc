<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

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
        // Link details of "t3://shop?..." as built by the link handler
        if (($linkParts['type'] ?? '') !== 'shop') {
            return;
        }

        $event->addSoftReference(new SoftReference(
            $event->getSoftReferences()[$event->getKey()]->matchString,
            SoftReferenceSubstitution::forValue(
                $event->getTokenId(),
                (string)($linkParts['identifier'] ?? ''),
                // Link type, matched by the identifier of the linktype
                'shop'
            )
        ));
    }
}
