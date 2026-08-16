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

namespace TYPO3\CMS\Redirects\Import;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Redirects\Event\AfterRedirectImportEvent;

/**
 * Writes the importable lines of an import through the DataHandler, so that permission
 * checks, hooks, history and cache flushing behave exactly as for a redirect created by
 * hand in the backend.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectImporter
{
    /**
     * Records written per process_datamap() call. Keeps memory and runtime of a large import
     * in check without giving up the DataHandler.
     */
    private const CHUNK_SIZE = 100;

    /**
     * Marks a redirect as created by an import, see TCA of sys_redirect.
     */
    private const CREATION_TYPE_IMPORTED = 2;

    public function __construct(
        private RedirectImportAnalyzer $analyzer,
        private SiteFinder $siteFinder,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param list<RedirectImportItem> $items
     * @return list<RedirectImportItem>
     */
    public function import(array $items, RedirectImportSettings $settings): array
    {
        // Analyzed again right before writing: the preview may be a few minutes old and
        // someone else could have created a colliding redirect in the meantime.
        $items = $this->analyzer->analyze($items, $settings);

        foreach (array_chunk($items, self::CHUNK_SIZE, true) as $chunk) {
            $this->writeChunk($items, $chunk, $settings);
        }

        $items = array_values($items);
        $this->eventDispatcher->dispatch(new AfterRedirectImportEvent($items, $settings));

        return $items;
    }

    /**
     * @param array<int, RedirectImportItem> $items All items, updated in place
     * @param array<int, RedirectImportItem> $chunk The slice to write, keys point into $items
     */
    private function writeChunk(array &$items, array $chunk, RedirectImportSettings $settings): void
    {
        $dataMap = [];
        $keysByIdentifier = [];

        foreach ($chunk as $key => $item) {
            if (!$item->getState()->isImportable()) {
                continue;
            }

            $identifier = 'NEW' . $item->getLine();
            $keysByIdentifier[$identifier] = $key;
            $dataMap['sys_redirect'][$identifier] = [
                'pid' => $this->resolveStoragePid($item),
                'source_host' => $item->getSourceHost(),
                'source_path' => $item->getSourcePath(),
                'respect_query_parameters' => $item->getRespectQueryParameters() ? 1 : 0,
                'target' => $item->getTargetLink(),
                'target_statuscode' => $settings->getTargetStatusCode(),
                'redirect_type' => $settings->getRedirectType(),
                'creation_type' => self::CREATION_TYPE_IMPORTED,
            ];
        }

        if ($dataMap === []) {
            return;
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();

        $errorMessage = implode(' ', $dataHandler->errorLog);
        foreach ($keysByIdentifier as $identifier => $key) {
            $uid = $dataHandler->substNEWwithIDs[$identifier] ?? null;
            $items[$key] = $uid !== null
                ? $items[$key]->withCreatedUid((int)$uid)->withState(RedirectImportItemState::Created)
                : $items[$key]->withState(RedirectImportItemState::Failed, $errorMessage);
        }
    }

    /**
     * Redirects are stored on the root page of their site, the same way SlugService does it
     * for auto created redirects. Falls back to the site of the source host, and finally to
     * the root level for an external target on the wildcard host.
     */
    private function resolveStoragePid(RedirectImportItem $item): int
    {
        if ($item->getPageId() !== null) {
            try {
                return $this->siteFinder->getSiteByPageId($item->getPageId())->getRootPageId();
            } catch (SiteNotFoundException) {
                // Fall through to the source host below.
            }
        }

        $host = $item->getSourceHost();
        if ($host !== '' && $host !== '*') {
            foreach ($this->siteFinder->getAllSites() as $site) {
                foreach ($site->getAllLanguages() as $language) {
                    if ($language->getBase()->getHost() === $host) {
                        return $site->getRootPageId();
                    }
                }
            }
        }

        return 0;
    }
}
