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

namespace TYPO3\CMS\Core\Tests\Unit\DataHandling\ItemTree;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ItemTreeNodesTest extends UnitTestCase
{
    /**
     * europe
     *   at
     *   de
     *     10 (numeric identifier)
     *     11
     *   ch
     * asia
     *   jp
     */
    private function createNodes(): ItemTreeNodes
    {
        return ItemTreeNodes::fromIterable([
            new ItemTreeNode('europe', '', 'Europe'),
            new ItemTreeNode('at', 'europe', 'Austria'),
            new ItemTreeNode('de', 'europe', 'Germany'),
            new ItemTreeNode('10', 'de', 'Bavaria'),
            new ItemTreeNode('11', 'de', 'Berlin'),
            new ItemTreeNode('ch', 'europe', 'Switzerland'),
            new ItemTreeNode('asia', '', 'Asia'),
            new ItemTreeNode('jp', 'asia', 'Japan'),
        ]);
    }

    /**
     * @return list<string>
     */
    private function identifiers(ItemTreeNodes $nodes): array
    {
        return array_values(array_map(static fn(ItemTreeNode $node): string => $node->identifier, iterator_to_array($nodes)));
    }

    #[Test]
    public function firstNodeWithAnIdentifierWins(): void
    {
        $nodes = ItemTreeNodes::fromIterable([
            new ItemTreeNode('a', '', 'First'),
            new ItemTreeNode('a', '', 'Second'),
        ]);

        self::assertCount(1, $nodes);
        self::assertSame('First', $nodes->get('a')?->label);
    }

    #[Test]
    public function filterRemovesDescendantsOfRemovedNodes(): void
    {
        $nodes = $this->createNodes()->filter(static fn(ItemTreeNode $node): bool => $node->identifier !== 'de');

        self::assertSame(['europe', 'at', 'ch', 'asia', 'jp'], $this->identifiers($nodes));
    }

    #[Test]
    public function mapReplacesNodes(): void
    {
        $nodes = $this->createNodes()->map(
            static fn(ItemTreeNode $node): ItemTreeNode => new ItemTreeNode($node->identifier, $node->parentIdentifier, strtoupper($node->label))
        );

        self::assertSame('GERMANY', $nodes->get('de')?->label);
        self::assertSame('de', $nodes->get('10')?->parentIdentifier);
    }

    #[Test]
    public function withRootsKeepsSubtreesInGivenOrderAsTopLevelNodes(): void
    {
        $nodes = $this->createNodes()->withRoots(['asia', 'de', 'unknown']);

        self::assertSame(['asia', 'jp', 'de', '10', '11'], $this->identifiers($nodes));
        self::assertSame(['asia', 'de'], $nodes->topLevelIdentifiers());
    }

    #[Test]
    public function descendantsOfReturnsAllLevelsDepthFirst(): void
    {
        self::assertSame(['at', 'de', '10', '11', 'ch'], $this->createNodes()->descendantsOf('europe'));
        self::assertSame([], $this->createNodes()->descendantsOf('jp'));
    }

    #[Test]
    public function ancestorsOfReturnsParentFirst(): void
    {
        self::assertSame(['de', 'europe'], $this->createNodes()->ancestorsOf('11'));
        self::assertSame([], $this->createNodes()->ancestorsOf('europe'));
    }

    #[Test]
    public function parentCyclesAreCut(): void
    {
        $nodes = ItemTreeNodes::fromIterable([
            new ItemTreeNode('a', 'b'),
            new ItemTreeNode('b', 'a'),
        ]);

        self::assertSame(['b'], $nodes->ancestorsOf('a'));
        self::assertSame(['b'], $nodes->descendantsOf('a'));
        self::assertSame([], $nodes->filter(static fn(ItemTreeNode $node): bool => $node->identifier !== 'a')->topLevelIdentifiers());
    }

    #[Test]
    public function nodesWithUnknownParentAreTopLevelNodes(): void
    {
        $nodes = ItemTreeNodes::fromIterable([
            new ItemTreeNode('a', 'missing'),
            new ItemTreeNode('b', 'a'),
        ]);

        self::assertSame(['a'], $nodes->topLevelIdentifiers());
    }
}
