<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace TYPO3Tests\TestSoftreferenceLinktype\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\DataHandling\Event\AppendLinkHandlerElementsEvent;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;

#[AsEventListener]
final readonly class AddShopSoftReference
{
    public function __invoke(AppendLinkHandlerElementsEvent $event): void
    {
        $content = $event->getContent();
        if (!str_starts_with($content, 'shop:')) {
            return;
        }
        $event->addSoftReference(new SoftReference(
            $content,
            SoftReferenceSubstitution::forValue($event->getTokenId(), substr($content, 5), 'shop')
        ));
        $event->setContent('{softref:' . $event->getTokenId() . '}');
    }
}
