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

namespace TYPO3\CMS\Redirects\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Redirects\Event\SlugRedirectChangeItemCreatedEvent;
use TYPO3\CMS\Redirects\RedirectUpdate\RedirectSourceCollection;

/**
 * Removes all redirect sources of a page which is not publicly reachable when its slug
 * changes: the page is hidden or its start time lies in the future. Nobody outside can
 * know the previous URL of such a page, so a redirect for it is superfluous. The slugs
 * of sub pages are updated nevertheless, and each sub page is evaluated on its own.
 *
 * Can be disabled with the site setting "redirects.autoCreateRedirectsForHiddenPages".
 *
 * @internal only to be used within redirects, not part of TYPO3 Core API.
 */
final readonly class OmitSourcesForHiddenPage
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private Context $context,
    ) {}

    #[AsEventListener(identifier: 'redirects-omit-sources-for-hidden-page', after: 'redirects-add-page-type-zero-source')]
    public function __invoke(SlugRedirectChangeItemCreatedEvent $event): void
    {
        $changeItem = $event->getSlugRedirectChangeItem();
        if ((bool)$changeItem->getSite()->getSettings()->get('redirects.autoCreateRedirectsForHiddenPages', false)) {
            return;
        }
        if (!$this->isHidden($changeItem->getOriginal())) {
            return;
        }
        $event->setSlugRedirectChangeItem($changeItem->withSourcesCollection(new RedirectSourceCollection()));
    }

    private function isHidden(array $page): bool
    {
        $schema = $this->tcaSchemaFactory->get('pages');
        if ($schema->hasCapability(TcaSchemaCapability::RestrictionDisabledField)
            && (bool)($page[$schema->getCapability(TcaSchemaCapability::RestrictionDisabledField)->getFieldName()] ?? false)
        ) {
            return true;
        }
        if ($schema->hasCapability(TcaSchemaCapability::RestrictionStartTime)) {
            $starttime = (int)($page[$schema->getCapability(TcaSchemaCapability::RestrictionStartTime)->getFieldName()] ?? 0);
            return $starttime > (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        }
        return false;
    }
}
