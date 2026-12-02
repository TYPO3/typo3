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

namespace TYPO3\CMS\Backend\Form\ItemTree;

use Doctrine\DBAL\Types\Types;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface;
use TYPO3\CMS\Core\Domain\Repository\RecordDescendantsRepository;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\RelationshipType;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the tree of a field with a "foreign_table" from the records FormEngine already
 * fetched for it, which are overlaid for the workspace and filtered by "foreign_table_where",
 * page TSconfig and permissions. The relation between the records is taken from
 * "treeConfig.parentField" or "treeConfig.childrenField".
 *
 * A record with several parents is shown below the first one. The root node "0", labelled
 * with the title of the table, holds the top-level records. When the record being edited is
 * part of the tree, it cannot be selected, and if the field is the parent field of the tree,
 * its descendants cannot be selected either. Category mounts of backend users restrict
 * trees of "sys_category".
 *
 * Other tree providers may use this provider as the base of their own tree.
 */
final readonly class DatabaseItemTreeProvider implements ItemTreeProviderInterface
{
    public const string ROOT_IDENTIFIER = '0';

    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private IconFactory $iconFactory,
        private RecordDescendantsRepository $recordDescendantsRepository,
        private ConnectionPool $connectionPool,
    ) {}

    public function getNodes(ItemTreeContext $context): ItemTreeNodes
    {
        $table = (string)($context->fieldConfiguration['foreign_table'] ?? '');
        if ($table === '' || !$this->tcaSchemaFactory->has($table)) {
            throw new \UnexpectedValueException(
                sprintf('The tree of field "%s" in table "%s" has no valid "foreign_table".', $context->field, $context->table),
                1796330431
            );
        }
        $schema = $this->tcaSchemaFactory->get($table);
        $parentRelations = $this->resolveParentRelations($context, $schema);
        $unselectable = $this->resolveUnselectableIdentifiers($context, $table, $parentRelations);

        $nodes = [$this->createRootNode($schema)];
        foreach ($context->availableRows as $uid => $row) {
            $identifier = (string)$uid;
            $icon = $this->iconFactory->getIconForRecord($table, $row, IconSize::SMALL);
            $nodes[] = new ItemTreeNode(
                identifier: $identifier,
                parentIdentifier: $this->resolveDisplayedParent($parentRelations[$identifier] ?? [], $context),
                label: BackendUtility::getRecordTitle($table, $row) ?: $identifier,
                icon: $icon->getIdentifier(),
                overlayIcon: $icon->getOverlayIcon()?->getIdentifier() ?? '',
                selectable: !isset($unselectable[$identifier]),
            );
        }
        $nodes = $this->withoutUnreachableNodes(ItemTreeNodes::fromIterable($nodes), $context);
        if ($table === 'sys_category') {
            $nodes = $this->restrictToCategoryMounts($nodes, $context);
        }
        return $nodes;
    }

    private function createRootNode(TcaSchema $schema): ItemTreeNode
    {
        $icon = $this->iconFactory->getIconForRecord($schema->getName(), [], IconSize::SMALL);
        $languageService = $this->getLanguageService();
        return new ItemTreeNode(
            identifier: self::ROOT_IDENTIFIER,
            label: $schema->getTitle($languageService !== null ? $languageService->sL(...) : null),
            icon: $icon->getIdentifier(),
            overlayIcon: $icon->getOverlayIcon()?->getIdentifier() ?? '',
            selectable: false,
        );
    }

    /**
     * @return array<array-key, list<string>> Identifiers of all parents of each record, in the order of the relation
     */
    private function resolveParentRelations(ItemTreeContext $context, TcaSchema $schema): array
    {
        $table = $schema->getName();
        $tree = $context->tree;
        $isParentMode = $tree->parentField !== '';
        $lookupField = $isParentMode ? $tree->parentField : $tree->childrenField;
        if ($lookupField === '') {
            throw new \UnexpectedValueException(
                sprintf('The tree of field "%s" in table "%s" needs "treeConfig.parentField" or "treeConfig.childrenField".', $context->field, $context->table),
                1796330432
            );
        }
        $columnConfiguration = $schema->hasField($lookupField) ? $schema->getField($lookupField)->getConfiguration() : [];
        $isRelation = in_array($columnConfiguration['type'] ?? '', ['select', 'category', 'inline', 'file'], true);
        $relations = [];
        foreach ($context->availableRows as $uid => $row) {
            $uid = (int)$uid;
            if ($isRelation && ($columnConfiguration['MM'] ?? false)) {
                // MM relations are resolved to the children of the record in both modes
                $relatedUids = $this->resolveManyToManyChildUids($table, $lookupField, $uid, $row, $columnConfiguration, $isParentMode);
                $relatedAreParents = false;
            } elseif ($isRelation && ($columnConfiguration['foreign_field'] ?? false)) {
                // The foreign field of a record points to its parent in both modes
                $relatedUids = GeneralUtility::intExplode(',', (string)($row[$columnConfiguration['foreign_field']] ?? ''), true);
                $relatedAreParents = true;
            } else {
                $relatedUids = GeneralUtility::intExplode(',', (string)($row[$lookupField] ?? ''), true);
                $relatedAreParents = $isParentMode;
            }
            foreach ($relatedUids as $relatedUid) {
                if ($relatedUid <= 0 || $relatedUid === $uid) {
                    continue;
                }
                if ($relatedAreParents) {
                    $relations[(string)$uid][] = (string)$relatedUid;
                } else {
                    $relations[(string)$relatedUid][] = (string)$uid;
                }
            }
        }
        return $relations;
    }

    /**
     * The first available parent of a record is the one it is shown below. A record whose
     * parents are not available is kept out of the tree, unless it is a starting point.
     *
     * @param list<string> $parents
     */
    private function resolveDisplayedParent(array $parents, ItemTreeContext $context): string
    {
        foreach ($parents as $parent) {
            if (isset($context->availableRows[(int)$parent])) {
                return $parent;
            }
        }
        return $parents[0] ?? self::ROOT_IDENTIFIER;
    }

    /**
     * @return list<int>
     */
    private function resolveManyToManyChildUids(string $table, string $lookupField, int $uid, array $row, array $columnConfiguration, bool $isParentMode): array
    {
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);
        if ($isParentMode) {
            // Look from the other side, so the relation yields the children of the record
            $columnConfiguration['MM_opposite_field'] = 'children';
        }
        $relationHandler->start((string)($row[$lookupField] ?? ''), $table, $columnConfiguration['MM'], $uid, $table, $columnConfiguration);
        return array_map(intval(...), $relationHandler->tableArray[$table] ?? []);
    }

    /**
     * The record being edited cannot become its own parent. If the field is the parent field of
     * the tree, its descendants cannot be selected either, as that would create a loop.
     *
     * @param array<array-key, list<string>> $parentRelations
     * @return array<array-key, true>
     */
    private function resolveUnselectableIdentifiers(ItemTreeContext $context, string $table, array $parentRelations): array
    {
        if ($table !== $context->table) {
            return [];
        }
        $recordUid = (int)($context->row['t3ver_oid'] ?? 0) > 0 ? (int)$context->row['t3ver_oid'] : (int)($context->row['uid'] ?? 0);
        if ($recordUid <= 0) {
            return [];
        }
        $unselectable = [(string)$recordUid => true];
        if ($context->field !== $context->tree->parentField) {
            return $unselectable;
        }
        if ($this->parentFieldHoldsSingleUid($table, $context->tree->parentField)) {
            foreach ($this->recordDescendantsRepository->findDescendantUids($table, $context->tree->parentField, [$recordUid], $context->workspaceId) as $descendant) {
                $unselectable[(string)$descendant] = true;
            }
        } else {
            // All parents count here, not only the one a record is shown below
            /** @var array<array-key, list<string>> $childrenByParent */
            $childrenByParent = [];
            foreach ($parentRelations as $identifier => $parents) {
                foreach ($parents as $parent) {
                    $childrenByParent[$parent][] = (string)$identifier;
                }
            }
            $stack = [(string)$recordUid];
            while ($stack !== []) {
                foreach ($childrenByParent[array_pop($stack)] ?? [] as $child) {
                    if (!isset($unselectable[$child])) {
                        $unselectable[$child] = true;
                        $stack[] = $child;
                    }
                }
            }
        }
        return $unselectable;
    }

    private function parentFieldHoldsSingleUid(string $table, string $parentField): bool
    {
        $schema = $this->tcaSchemaFactory->get($table);
        if ($schema->hasField($parentField)) {
            $configuration = $schema->getField($parentField)->getConfiguration();
            if (($configuration['MM'] ?? false) || ($configuration['foreign_field'] ?? false)) {
                return false;
            }
            $holdsSingleUid = match ($configuration['type'] ?? '') {
                'number' => true,
                'select', 'category' => RelationshipType::fromTcaConfiguration($configuration)->hasOne(),
                default => false,
            };
            if (!$holdsSingleUid) {
                return false;
            }
        }
        // A column declared as string cannot be compared with the uid on all platforms, e.g. PostgreSQL
        $columnInfo = $this->connectionPool
            ->getConnectionForTable($table)
            ->getSchemaInformation()
            ->getTableInfo($table)
            ->getColumnInfo($parentField);
        return in_array($columnInfo?->typeName, [Types::INTEGER, Types::SMALLINT, Types::BIGINT], true);
    }

    /**
     * Records whose parent is not available, e.g. due to "removeItems", are only shown
     * if they are starting points or below one.
     */
    private function withoutUnreachableNodes(ItemTreeNodes $nodes, ItemTreeContext $context): ItemTreeNodes
    {
        $reachable = [];
        foreach ([self::ROOT_IDENTIFIER, ...$context->tree->startingPoints] as $root) {
            if ($nodes->has($root)) {
                $reachable[$root] = true;
                foreach ($nodes->descendantsOf($root) as $descendant) {
                    $reachable[$descendant] = true;
                }
            }
        }
        return $nodes->filter(static fn(ItemTreeNode $node): bool => isset($reachable[$node->identifier]));
    }

    /**
     * A backend user with category mounts only sees the mounted subtrees. Each starting point -
     * or the root node, if there are none - is evaluated on its own: it is kept as it is if it
     * is mounted or below a mount. Otherwise, only the mounted subtrees inside it are kept, as
     * its direct children, and it cannot be selected. Of several starting points, one without
     * such a mount is removed, and every category is shown once only.
     */
    private function restrictToCategoryMounts(ItemTreeNodes $nodes, ItemTreeContext $context): ItemTreeNodes
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication || $backendUser->isAdmin()) {
            return $nodes;
        }
        $mounts = array_map(strval(...), $backendUser->getCategoryMountPoints());
        if ($mounts === []) {
            return $nodes;
        }
        $roots = $context->tree->startingPoints !== [] ? $context->tree->startingPoints : [self::ROOT_IDENTIFIER];
        $roots = array_values(array_filter($roots, $nodes->has(...)));
        $uncoveredRoots = array_values(array_filter(
            $roots,
            static fn(string $root): bool => array_intersect([$root, ...$nodes->ancestorsOf($root)], $mounts) === []
        ));
        if ($uncoveredRoots === []) {
            return $nodes;
        }
        $kept = [];
        $newParents = [];
        foreach (array_diff($roots, $uncoveredRoots) as $root) {
            $kept[$root] = true;
            foreach ($nodes->descendantsOf($root) as $descendant) {
                $kept[$descendant] = true;
            }
            if ($this->isBelowAny($nodes, $root, $uncoveredRoots)) {
                $newParents[$root] = '';
            }
        }
        $removedRoots = [];
        foreach ($uncoveredRoots as $root) {
            $hasMount = false;
            // Depth-first, so a mount is found before the mounts below it, which it keeps
            foreach ($nodes->descendantsOf($root) as $descendant) {
                if (isset($kept[$descendant]) || !in_array($descendant, $mounts, true)) {
                    continue;
                }
                $hasMount = true;
                $kept[$descendant] = true;
                $newParents[$descendant] = $root;
                foreach ($nodes->descendantsOf($descendant) as $mountDescendant) {
                    $kept[$mountDescendant] = true;
                }
            }
            if ($hasMount || count($roots) === 1) {
                $kept[$root] = true;
            } else {
                $removedRoots[$root] = true;
            }
        }
        $result = [];
        foreach ($nodes as $node) {
            $identifier = $node->identifier;
            if (isset($removedRoots[$identifier])
                || (!isset($kept[$identifier]) && $this->isBelowAny($nodes, $identifier, $uncoveredRoots))
            ) {
                continue;
            }
            $isUncoveredRoot = in_array($identifier, $uncoveredRoots, true);
            if (isset($newParents[$identifier]) || $isUncoveredRoot) {
                $node = new ItemTreeNode(
                    $node->identifier,
                    $newParents[$identifier] ?? $node->parentIdentifier,
                    $node->label,
                    $node->icon,
                    $node->overlayIcon,
                    $isUncoveredRoot ? false : $node->selectable,
                );
            }
            $result[] = $node;
        }
        return ItemTreeNodes::fromIterable($result);
    }

    /**
     * @param list<string> $roots
     */
    private function isBelowAny(ItemTreeNodes $nodes, string $identifier, array $roots): bool
    {
        return array_intersect($nodes->ancestorsOf($identifier), $roots) !== [];
    }

    private function getLanguageService(): ?LanguageService
    {
        return $GLOBALS['LANG'] ?? null;
    }
}
