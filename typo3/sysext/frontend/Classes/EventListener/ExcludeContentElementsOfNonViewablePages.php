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

namespace TYPO3\CMS\Frontend\EventListener;

use TYPO3\CMS\Backend\LinkHandler\Event\ModifyLinkableRecordsOfPageEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\DataHandling\PageDoktypeRegistry;

/**
 * Does not offer content elements stored on pages which can not be viewed, for example
 * folders, in the page tab of the link browser: by default a content element is linked on
 * the page it is stored on, so such a link is not rendered. Only a link with the manually
 * added parameter "pageUid" leads to another page.
 *
 * Installations linking these content elements elsewhere with a custom TypoScript setup
 * config.recordLinks.content can replace this listener by one with the same identifier.
 *
 * @internal
 */
final readonly class ExcludeContentElementsOfNonViewablePages
{
    public function __construct(
        private PageDoktypeRegistry $pageDoktypeRegistry,
    ) {}

    #[AsEventListener('typo3/cms-frontend/exclude-content-elements-of-non-viewable-pages')]
    public function __invoke(ModifyLinkableRecordsOfPageEvent $event): void
    {
        if ($event->table === 'tt_content'
            && !$this->pageDoktypeRegistry->isPageViewable((int)$event->page['doktype'], (int)$event->page['uid'])
        ) {
            $event->setGroups([]);
        }
    }
}
