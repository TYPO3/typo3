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

namespace TYPO3\CMS\Core\DataHandling\ItemTree;

/**
 * The nodes of the item tree of a field, in the order they were added, which is the order
 * of nodes with the same parent in the rendered tree.
 *
 * The collection is immutable, every modifying method returns a new collection.
 * A node whose identifier is already part of the collection is ignored.
 *
 * @implements \IteratorAggregate<string, ItemTreeNode>
 */
final readonly class ItemTreeNodes implements \IteratorAggregate, \Countable
{
    /**
     * @param array<string, ItemTreeNode> $nodes
     */
    private function __construct(
        private array $nodes,
    ) {}

    /**
     * @param iterable<ItemTreeNode> $nodes
     */
    public static function fromIterable(iterable $nodes): self
    {
        $indexed = [];
        foreach ($nodes as $node) {
            $indexed[$node->identifier] ??= $node;
        }
        return new self($indexed);
    }

    public function has(string $identifier): bool
    {
        return isset($this->nodes[$identifier]);
    }

    public function get(string $identifier): ?ItemTreeNode
    {
        return $this->nodes[$identifier] ?? null;
    }

    /**
     * Keeps the nodes the callback returns true for. A removed node takes its descendants along.
     *
     * @param callable(ItemTreeNode): bool $keep
     */
    public function filter(callable $keep): self
    {
        $removed = [];
        foreach ($this->nodes as $identifier => $node) {
            if (!$keep($node)) {
                $removed[$identifier] = true;
            }
        }
        if ($removed === []) {
            return $this;
        }
        $kept = [];
        foreach ($this->nodes as $identifier => $node) {
            if (isset($removed[$identifier])) {
                continue;
            }
            foreach ($this->ancestorsOf((string)$identifier) as $ancestor) {
                if (isset($removed[$ancestor])) {
                    continue 2;
                }
            }
            $kept[$identifier] = $node;
        }
        return new self($kept);
    }

    /**
     * @param callable(ItemTreeNode): ItemTreeNode $change
     */
    public function map(callable $change): self
    {
        return self::fromIterable(array_map($change, array_values($this->nodes)));
    }

    /**
     * Keeps the given nodes and their descendants only. The given nodes become top-level
     * nodes, in the given order. Identifiers of unknown nodes are ignored.
     *
     * @param list<string> $identifiers
     */
    public function withRoots(array $identifiers): self
    {
        $nodes = [];
        foreach ($identifiers as $identifier) {
            $root = $this->nodes[$identifier] ?? null;
            if ($root === null || isset($nodes[$identifier])) {
                continue;
            }
            $nodes[$identifier] = new ItemTreeNode(
                $root->identifier,
                '',
                $root->label,
                $root->icon,
                $root->overlayIcon,
                $root->selectable,
            );
            foreach ($this->descendantsOf($identifier) as $descendant) {
                $nodes[$descendant] ??= $this->nodes[$descendant];
            }
        }
        return new self($nodes);
    }

    /**
     * @return list<string> Identifiers of all descendants, depth-first
     */
    public function descendantsOf(string $identifier): array
    {
        $childrenByParent = $this->childrenByParent();
        $descendants = [];
        $visited = [$identifier => true];
        $stack = array_reverse($childrenByParent[$identifier] ?? []);
        while ($stack !== []) {
            $child = array_pop($stack);
            if (isset($visited[$child])) {
                continue;
            }
            $visited[$child] = true;
            $descendants[] = $child;
            foreach (array_reverse($childrenByParent[$child] ?? []) as $grandChild) {
                $stack[] = $grandChild;
            }
        }
        return $descendants;
    }

    /**
     * @return list<string> Identifiers of all ancestors, the parent first
     */
    public function ancestorsOf(string $identifier): array
    {
        $ancestors = [];
        $visited = [$identifier => true];
        $parent = $this->nodes[$identifier]->parentIdentifier ?? '';
        while ($parent !== '' && isset($this->nodes[$parent]) && !isset($visited[$parent])) {
            $visited[$parent] = true;
            $ancestors[] = $parent;
            $parent = $this->nodes[$parent]->parentIdentifier;
        }
        return $ancestors;
    }

    /**
     * @return array<string, list<string>> Identifiers of child nodes, indexed by the parent identifier
     */
    public function childrenByParent(): array
    {
        $children = [];
        foreach ($this->nodes as $identifier => $node) {
            if ($node->parentIdentifier !== '' && $node->parentIdentifier !== $identifier && isset($this->nodes[$node->parentIdentifier])) {
                $children[$node->parentIdentifier][] = (string)$identifier;
            }
        }
        return $children;
    }

    /**
     * @return list<string> Identifiers of nodes without a known parent, in collection order
     */
    public function topLevelIdentifiers(): array
    {
        $identifiers = [];
        foreach ($this->nodes as $identifier => $node) {
            if ($node->parentIdentifier === '' || $node->parentIdentifier === (string)$identifier || !isset($this->nodes[$node->parentIdentifier])) {
                $identifiers[] = (string)$identifier;
            }
        }
        return $identifiers;
    }

    /**
     * @return \ArrayIterator<string, ItemTreeNode>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->nodes);
    }

    public function count(): int
    {
        return count($this->nodes);
    }
}
