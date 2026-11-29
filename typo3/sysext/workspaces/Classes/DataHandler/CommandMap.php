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

namespace TYPO3\CMS\Workspaces\DataHandler;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Platform\PlatformInformation;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Core\Versioning\VersionState;
use TYPO3\CMS\Workspaces\Dependency\DependencyCollectionAction;
use TYPO3\CMS\Workspaces\Dependency\DependencyResolver;
use TYPO3\CMS\Workspaces\Dependency\ElementEntity;

/**
 * Handles the \TYPO3\CMS\Core\DataHandling\DataHandler command map and is
 * only used in combination with \TYPO3\CMS\Core\DataHandling\DataHandler
 *
 * @internal
 */
readonly class CommandMap
{
    public function __construct(
        protected EventDispatcherInterface $eventDispatcher,
        protected ConnectionPool $connectionPool,
    ) {}

    /**
     * Processes the command map.
     */
    public function process(array $commandMap, int $workspace): array
    {
        $commandMap = $this->resolveWorkspacesPublishDependencies($commandMap, $workspace);
        $commandMap = $this->resolveWorkspacesSetStageDependencies($commandMap, $workspace);
        $commandMap = $this->resolveWorkspacesDiscardDependencies($commandMap, $workspace);
        return $this->orderPageDeletionsLast($commandMap);
    }

    /**
     * Splits a command map publishing a whole workspace in several runs into the commands to be
     * published first and the commands publishing page deletions. Publishing a record publishes
     * the records depending on it along with it, so the records in a dependency group with a page
     * deletion, such as the file references of the page, are published with the page deletions.
     *
     * @return array{0: array, 1: array} The commands to be published first, the commands publishing page deletions
     */
    public function separatePageDeletionsWithDependencies(array $commandMap, int $workspace): array
    {
        [$commandMap, $pageDeletions] = $this->separatePageDeletions($commandMap);
        if ($pageDeletions === []) {
            return [$commandMap, []];
        }
        $deletePlaceholderIds = array_column($this->getPageDeletions($pageDeletions), 'uid');
        $dependency = $this->createPublishDependencyResolver($commandMap, $workspace);
        foreach ($dependency->getOuterMostParents() as $outerMostParent) {
            $dependentElements = $dependency->getNestedElements($outerMostParent);
            $pageDeletionElements = array_filter(
                $dependentElements,
                static fn(ElementEntity $element): bool => $element->getTable() === 'pages' && in_array($element->getId(), $deletePlaceholderIds, true)
            );
            if ($pageDeletionElements === []) {
                continue;
            }
            foreach ($dependentElements as $element) {
                $table = $element->getTable();
                $liveId = (int)$element->getDataValue('liveId');
                if (isset($commandMap[$table][$liveId])) {
                    $pageDeletions[$table][$liveId] = $commandMap[$table][$liveId];
                    unset($commandMap[$table][$liveId]);
                }
            }
        }
        return [$commandMap, $pageDeletions];
    }

    /**
     * Splits a command map into the commands publishing the deletion of a page and all others.
     *
     * @return array{0: array, 1: array} The other commands, the commands publishing page deletions
     */
    protected function separatePageDeletions(array $commandMap): array
    {
        $pageDeletions = array_intersect_key($commandMap['pages'] ?? [], $this->getPageDeletions($commandMap));
        if ($pageDeletions === []) {
            return [$commandMap, []];
        }
        $commandMap['pages'] = array_diff_key($commandMap['pages'], $pageDeletions);
        return [$commandMap, ['pages' => $pageDeletions]];
    }

    /**
     * Finds the "version" commands publishing the deletion of a page.
     *
     * @return array<int, array{uid: int, t3ver_oid: int, t3ver_wsid: int, l10n_parent: int}> Delete placeholders, keyed by the live uid
     */
    public function getPageDeletions(array $commandMap): array
    {
        $versionIds = [];
        foreach ($commandMap['pages'] ?? [] as $liveId => $commandCollection) {
            $properties = $commandCollection['version'] ?? null;
            if (in_array($properties['action'] ?? '', ['publish', 'swap'], true)
                && MathUtility::canBeInterpretedAsInteger($properties['swapWith'] ?? null)
            ) {
                $versionIds[$liveId] = (int)$properties['swapWith'];
            }
        }
        $deletePlaceholders = $this->fetchDeletePlaceholdersOfPages($versionIds);
        return array_filter(array_map(static fn(int $versionId): ?array => $deletePlaceholders[$versionId] ?? null, $versionIds));
    }

    /**
     * Publishing the deletion of a page deletes its live subtree recursively. Pages and records
     * moved away from that subtree in the workspace are located in it until their move is
     * published, so the deletions have to be processed after the commands of all tables.
     * Translations follow their page, as they are kept if its deletion is refused.
     */
    protected function orderPageDeletionsLast(array $commandMap): array
    {
        [$commandMap, $pageDeletions] = $this->separatePageDeletions($commandMap);
        if ($pageDeletions === []) {
            return $commandMap;
        }
        $translationDeletions = array_filter(
            $this->getPageDeletions($pageDeletions),
            static fn(array $deletePlaceholder): bool => $deletePlaceholder['l10n_parent'] > 0
        );
        $pageCommands = $commandMap['pages'] ?? [];
        unset($commandMap['pages']);
        $commandMap['pages'] = $pageCommands + array_diff_key($pageDeletions['pages'], $translationDeletions) + $pageDeletions['pages'];
        return $commandMap;
    }

    /**
     * @param int[] $versionIds
     * @return array<int, array{uid: int, t3ver_oid: int, t3ver_wsid: int, l10n_parent: int}>
     */
    protected function fetchDeletePlaceholdersOfPages(array $versionIds): array
    {
        $deletePlaceholders = [];
        $connection = $this->connectionPool->getConnectionForTable('pages');
        // Leave some room for the other parameters of the query
        $chunkSize = PlatformInformation::getMaxBindParameters($connection->getDatabasePlatform()) - 10;
        foreach (array_chunk($versionIds, $chunkSize) as $versionIdChunk) {
            $queryBuilder = $connection->createQueryBuilder();
            $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $result = $queryBuilder
                ->select('uid', 't3ver_oid', 't3ver_wsid', 'l10n_parent')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($versionIdChunk, Connection::PARAM_INT_ARRAY)),
                    $queryBuilder->expr()->gt('t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('t3ver_state', $queryBuilder->createNamedParameter(VersionState::DELETE_PLACEHOLDER->value, Connection::PARAM_INT))
                )
                ->executeQuery();
            while ($row = $result->fetchAssociative()) {
                $row = array_map(intval(...), $row);
                $deletePlaceholders[$row['uid']] = $row;
            }
        }
        return $deletePlaceholders;
    }

    /**
     * Resolves workspaces related dependencies for swapping/publishing of the command map.
     * Workspaces records that have children or (relative) parents which are versionized
     * but not published with this request, are removed from the command map. Otherwise
     * this would produce hanging record sets and lost references.
     */
    protected function resolveWorkspacesPublishDependencies(array $commandMap, int $workspace): array
    {
        $dependency = $this->createPublishDependencyResolver($commandMap, $workspace);
        $elementsToBeVersioned = $dependency->getElements();
        // Use the uid of the live record instead of the workspace record:
        $elementsToBeVersioned = $this->transformDependentElementsToUseLiveId($elementsToBeVersioned);
        $outerMostParents = $dependency->getOuterMostParents();
        foreach ($outerMostParents as $outerMostParent) {
            $dependentElements = $dependency->getNestedElements($outerMostParent);
            $dependentElements = $this->transformDependentElementsToUseLiveId($dependentElements);
            // Gets the difference (intersection) between elements that were submitted by the user
            // and the evaluation of all dependent records that should be used for this action instead:
            $intersectingElements = array_intersect_key($dependentElements, $elementsToBeVersioned);
            if (!empty($intersectingElements)) {
                $intersectingElement = current($intersectingElements);
                $orderedCommandMap = [];
                $commonProperties = $this->getCommonSwapProperties($intersectingElement);
                /** @var ElementEntity $element */
                foreach ($dependentElements as $element) {
                    $table = $element->getTable();
                    $id = $element->getDataValue('liveId');
                    unset($commandMap[$table][$id]['version']);
                    if ($element->isInvalid()) {
                        continue;
                    }
                    $orderedCommandMap[$table][$id]['version'] = array_merge($commonProperties, ['swapWith' => $element->getId()]);
                }
                // Ensure that ordered command map is on top of the command map:
                ArrayUtility::mergeRecursiveWithOverrule($orderedCommandMap, $commandMap);
                $commandMap = $orderedCommandMap;
            }
        }
        return $commandMap;
    }

    protected function createPublishDependencyResolver(array $commandMap, int $workspace): DependencyResolver
    {
        $dependency = GeneralUtility::makeInstance(DependencyResolver::class);
        $dependency->setWorkspace($workspace);
        $dependency->setEventDispatcher($this->eventDispatcher);
        $dependency->setAction(DependencyCollectionAction::Publish);
        foreach ($commandMap as $table => $liveIdCollection) {
            foreach ($liveIdCollection as $liveId => $commandCollection) {
                foreach ($commandCollection as $command => $properties) {
                    if ($command === 'version' && isset($properties['action']) && in_array($properties['action'], ['publish', 'swap'], true)) {
                        if (isset($properties['swapWith']) && MathUtility::canBeInterpretedAsInteger($properties['swapWith'])) {
                            $dependency->addElement($table, (int)$properties['swapWith'], ['liveId' => $liveId, 'properties' => $properties]);
                        }
                    }
                }
            }
        }
        return $dependency;
    }

    /**
     * Resolves workspaces related dependencies for staging of the command map.
     * Workspaces records that have children or (relative) parents which are versionized
     * but not staged with this request, are removed from the command map.
     */
    protected function resolveWorkspacesSetStageDependencies(array $commandMap, int $workspace): array
    {
        $dependency = GeneralUtility::makeInstance(DependencyResolver::class);
        $dependency->setWorkspace($workspace);
        $dependency->setEventDispatcher($this->eventDispatcher);
        $dependency->setAction(DependencyCollectionAction::StageChange);
        foreach ($commandMap as $table => $versionIdCollection) {
            foreach ($versionIdCollection as $versionIdList => $commandCollection) {
                foreach ($commandCollection as $command => $properties) {
                    if ($command === 'version' && isset($properties['action']) && $properties['action'] === 'setStage') {
                        if (isset($properties['stageId']) && MathUtility::canBeInterpretedAsInteger($properties['stageId'])) {
                            $commandMap = $this->explodeSetStage($commandMap, $table, $versionIdList, $properties);
                        }
                    }
                }
            }
        }
        foreach ($commandMap as $table => $versionIdCollection) {
            foreach ($versionIdCollection as $versionIdList => $commandCollection) {
                foreach ($commandCollection as $command => $properties) {
                    if ($command === 'version' && isset($properties['action']) && $properties['action'] === 'setStage') {
                        if (isset($properties['stageId']) && MathUtility::canBeInterpretedAsInteger($properties['stageId'])) {
                            $dependency->addElement($table, $versionIdList, ['versionId' => $versionIdList, 'properties' => $properties]);
                        }
                    }
                }
            }
        }
        $elementsToBeVersioned = $dependency->getElements();
        $outerMostParents = $dependency->getOuterMostParents();
        foreach ($outerMostParents as $outerMostParent) {
            $dependentElements = $dependency->getNestedElements($outerMostParent);
            // Gets the difference (intersection) between elements that were submitted by the user
            // and the evaluation of all dependent records that should be used for this action instead:
            $intersectingElements = array_intersect_key($dependentElements, $elementsToBeVersioned);
            if (!empty($intersectingElements)) {
                $intersectingElement = current($intersectingElements);
                $orderedCommandMap = [];
                $commonProperties = $this->getSetStageProperties($intersectingElement);
                /** @var ElementEntity $element */
                foreach ($dependentElements as $element) {
                    $table = $element->getTable();
                    $id = $element->getId();
                    unset($commandMap[$table][$id]['version']);
                    if ($element->isInvalid()) {
                        continue;
                    }
                    $orderedCommandMap[$table][$id]['version'] = array_merge($commonProperties, $this->getSetStageProperties($element));
                }
                // Ensure that ordered command map is on top of the command map:
                ArrayUtility::mergeRecursiveWithOverrule($orderedCommandMap, $commandMap);
                $commandMap = $orderedCommandMap;
            }
        }
        return $commandMap;
    }

    /**
     * Resolves workspaces related dependencies for discarding of the command map.
     * Workspaces records that are children or (relative) parents of a discarded record
     * and are delete placeholders, but not discarded with this request, are added to the
     * command map.
     *
     * Every element keeps the command it was requested with, and dependent elements pulled
     * in by the resolver take the command of the element that was requested, so the native
     * "discard" command is never turned into an empty "version" command.
     */
    protected function resolveWorkspacesDiscardDependencies(array $commandMap, int $workspace): array
    {
        $dependency = GeneralUtility::makeInstance(DependencyResolver::class);
        $dependency->setWorkspace($workspace);
        $dependency->setEventDispatcher($this->eventDispatcher);
        $dependency->setAction(DependencyCollectionAction::Discard);
        foreach ($commandMap as $table => $versionIdCollection) {
            foreach ($versionIdCollection as $versionId => $commandCollection) {
                if (is_array($commandCollection) && array_key_exists('discard', $commandCollection)) {
                    if ($this->isLegacyDiscardCommand($commandCollection['version'] ?? null)) {
                        // Both commands address the same record, which must be discarded only once
                        unset($commandMap[$table][$versionId]['version']);
                    }
                    $dependency->addElement($table, (int)$versionId, [
                        'command' => 'discard',
                        'properties' => $commandCollection['discard'],
                    ]);
                } elseif ($this->isLegacyDiscardCommand($commandCollection['version'] ?? null)) {
                    // @todo: can be removed once testing framework is not using 'clearWSID' and 'flush' anymore
                    $dependency->addElement($table, (int)$versionId, [
                        'command' => 'version',
                        'properties' => $commandCollection['version'],
                    ]);
                }
            }
        }
        $elementsToBeVersioned = $dependency->getElements();
        $outerMostParents = $dependency->getOuterMostParents();
        foreach ($outerMostParents as $outerMostParent) {
            $dependentElements = $dependency->getNestedElements($outerMostParent);
            // Gets the difference (intersection) between elements that were submitted by the user
            // and the evaluation of all dependent records that should be used for this action instead:
            $intersectingElements = array_intersect_key($dependentElements, $elementsToBeVersioned);
            if (!empty($intersectingElements)) {
                $intersectingElement = current($intersectingElements);
                $orderedCommandMap = [];
                /** @var ElementEntity $element */
                foreach ($dependentElements as $element) {
                    $table = $element->getTable();
                    $id = $element->getId();
                    unset($commandMap[$table][$id]['discard']);
                    if ($this->isLegacyDiscardCommand($commandMap[$table][$id]['version'] ?? null)) {
                        unset($commandMap[$table][$id]['version']);
                    }
                    if ($element->isInvalid()) {
                        continue;
                    }
                    $requestedElement = $element->hasDataValue('command') ? $element : $intersectingElement;
                    if ($requestedElement->getDataValue('command') === 'version') {
                        $orderedCommandMap[$table][$id]['version'] = $this->getCommonClearProperties($requestedElement);
                    } else {
                        $orderedCommandMap[$table][$id]['discard'] = $requestedElement->getDataValue('properties');
                    }
                }
                // Ensure that ordered command map is on top of the command map:
                ArrayUtility::mergeRecursiveWithOverrule($orderedCommandMap, $commandMap);
                $commandMap = $orderedCommandMap;
            }
        }
        return $commandMap;
    }

    /**
     * Explodes id-lists in the command map for staging actions.
     */
    protected function explodeSetStage(array $commandMap, string $table, string|int $versionIdList, array $properties): array
    {
        $extractedCommandMap = [];
        $versionIds = GeneralUtility::trimExplode(',', (string)$versionIdList, true);
        if (count($versionIds) > 1) {
            foreach ($versionIds as $versionId) {
                if (isset($commandMap[$table][$versionId]['version'])) {
                    throw new \RuntimeException('Command map for [' . $table . '][' . $versionId . '][version] was already set.', 1289391048);
                }
                $extractedCommandMap[$table][$versionId]['version'] = $properties;
            }
            // Merge command map elements to the bottom of the current command map.
            ArrayUtility::mergeRecursiveWithOverrule($commandMap, $extractedCommandMap);
        }
        return $commandMap;
    }

    protected function isLegacyDiscardCommand(mixed $properties): bool
    {
        return is_array($properties) && in_array($properties['action'] ?? null, ['clearWSID', 'flush'], true);
    }

    /**
     * Transforms dependent elements to use the liveId as array key.
     *
     * @param ElementEntity[] $elements
     */
    protected function transformDependentElementsToUseLiveId(array $elements): array
    {
        $transformedElements = [];
        foreach ($elements as $element) {
            $elementName = $element->getTable() . ':' . $element->getDataValue('liveId');
            $transformedElements[$elementName] = $element;
        }
        return $transformedElements;
    }

    /**
     * Gets common properties of dependent elements for clearing.
     */
    protected function getCommonClearProperties(ElementEntity $element): array
    {
        $commonSwapProperties = [];
        $elementProperties = $element->getDataValue('properties');
        if (isset($elementProperties['action'])) {
            $commonSwapProperties['action'] = $elementProperties['action'];
        }
        return $commonSwapProperties;
    }

    /**
     * Gets common properties of dependent elements for swapping/publishing.
     */
    protected function getCommonSwapProperties(ElementEntity $element): array
    {
        $commonSwapProperties = [];
        $elementProperties = $element->getDataValue('properties');
        if (isset($elementProperties['action'])) {
            $commonSwapProperties['action'] = $elementProperties['action'];
        }
        if (isset($elementProperties['comment'])) {
            $commonSwapProperties['comment'] = $elementProperties['comment'];
        }
        if (isset($elementProperties['notificationAlternativeRecipients'])) {
            $commonSwapProperties['notificationAlternativeRecipients'] = $elementProperties['notificationAlternativeRecipients'];
        }
        return $commonSwapProperties;
    }

    /**
     * Gets common properties of dependent elements for staging.
     */
    protected function getSetStageProperties(ElementEntity $element): array
    {
        $commonSetStageProperties = [];
        $elementProperties = $element->getDataValue('properties');
        if (isset($elementProperties['stageId'])) {
            $commonSetStageProperties['stageId'] = $elementProperties['stageId'];
        }
        if (isset($elementProperties['comment'])) {
            $commonSetStageProperties['comment'] = $elementProperties['comment'];
        }
        if (isset($elementProperties['action'])) {
            $commonSetStageProperties['action'] = $elementProperties['action'];
        }
        if (isset($elementProperties['notificationAlternativeRecipients'])) {
            $commonSetStageProperties['notificationAlternativeRecipients'] = $elementProperties['notificationAlternativeRecipients'];
        }
        return $commonSetStageProperties;
    }
}
