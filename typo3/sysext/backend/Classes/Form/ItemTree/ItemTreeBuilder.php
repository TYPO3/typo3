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

use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;

/**
 * Turns the nodes of a tree provider into the items of a select tree: the roots
 * are determined by the starting points, nodes are ordered depth-first and get
 * their level, and levels, selectability and the selection of the field are applied.
 * With several starting points, the roots are on level 1 of "nonSelectableLevels", as
 * in the legacy tree, where they were attached to a virtual root node.
 *
 * @internal
 */
final readonly class ItemTreeBuilder
{
    /**
     * @return list<array{identifier: string, name: string, icon: string, overlayIcon: string, depth: int, hasChildren: bool, selectable: bool, checked: bool}>
     */
    public function build(ItemTreeNodes $nodes, ItemTreeContext $context): array
    {
        $tree = $context->tree;
        $roots = $tree->startingPoints !== []
            ? array_values(array_filter($tree->startingPoints, $nodes->has(...)))
            : $nodes->topLevelIdentifiers();
        $childrenByParent = $nodes->childrenByParent();
        $selectedValues = array_flip(array_map(strval(...), $context->selectedValues));
        $nonSelectableLevels = array_flip($tree->nonSelectableLevels);
        $levelOffset = count($tree->startingPoints) > 1 ? 1 : 0;
        $items = [];
        $visited = [];
        $stack = array_map(static fn(string $identifier): array => [$identifier, 0], array_reverse($roots));
        while ($stack !== []) {
            [$identifier, $depth] = array_pop($stack);
            if (isset($visited[$identifier])) {
                continue;
            }
            $visited[$identifier] = true;
            $node = $nodes->get($identifier);
            $children = $depth < $tree->maxLevels
                ? array_values(array_filter($childrenByParent[$identifier] ?? [], static fn(string $child): bool => !isset($visited[$child])))
                : [];
            $selectable = $node->selectable && !isset($nonSelectableLevels[$depth + $levelOffset]);
            $items[] = [
                'identifier' => $node->identifier,
                'name' => $node->label,
                'icon' => $node->icon,
                'overlayIcon' => $node->overlayIcon,
                'depth' => $depth,
                'hasChildren' => $children !== [],
                'selectable' => $selectable,
                'checked' => $selectable && isset($selectedValues[$node->identifier]),
            ];
            foreach (array_reverse($children) as $child) {
                $stack[] = [$child, $depth + 1];
            }
        }
        return $items;
    }
}
