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

namespace TYPO3\CMS\Backend\Tests\Unit\Form\ItemTree;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\ItemTree\ItemTreeBuilder;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeConfiguration;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ItemTreeBuilderTest extends UnitTestCase
{
    /**
     * europe
     *   at
     *   de (not selectable)
     *     de-by
     *       de-by-m
     *   ch
     * asia
     *   jp
     */
    private function createNodes(): ItemTreeNodes
    {
        return ItemTreeNodes::fromIterable([
            new ItemTreeNode('europe', '', 'Europe', 'icon-europe'),
            new ItemTreeNode('at', 'europe', 'Austria'),
            new ItemTreeNode('de', 'europe', 'Germany', '', '', false),
            new ItemTreeNode('de-by', 'de', 'Bavaria'),
            new ItemTreeNode('de-by-m', 'de-by', 'Munich'),
            new ItemTreeNode('ch', 'europe', 'Switzerland'),
            new ItemTreeNode('asia', '', 'Asia'),
            new ItemTreeNode('jp', 'asia', 'Japan'),
        ]);
    }

    private function build(ItemTreeConfiguration $tree, array $selectedValues = [], ?ItemTreeNodes $nodes = null): array
    {
        $context = new ItemTreeContext('tx_table', 'field', [], $tree, ['uid' => 1], $selectedValues);
        return new ItemTreeBuilder()->build($nodes ?? $this->createNodes(), $context);
    }

    /**
     * @return list<string> "identifier:depth" per item
     */
    private function shape(array $items): array
    {
        return array_map(static fn(array $item): string => $item['identifier'] . ':' . $item['depth'], $items);
    }

    #[Test]
    public function buildReturnsItemsDepthFirstWithAllProperties(): void
    {
        $items = $this->build(new ItemTreeConfiguration(), ['at']);

        self::assertSame(['europe:0', 'at:1', 'de:1', 'de-by:2', 'de-by-m:3', 'ch:1', 'asia:0', 'jp:1'], $this->shape($items));
        self::assertSame(
            [
                'identifier' => 'europe',
                'name' => 'Europe',
                'icon' => 'icon-europe',
                'overlayIcon' => '',
                'depth' => 0,
                'hasChildren' => true,
                'selectable' => true,
                'checked' => false,
            ],
            $items[0]
        );
        self::assertTrue($items[1]['checked']);
    }

    public static function startingPointsDataProvider(): \Generator
    {
        yield 'one starting point' => [['de'], ['de:0', 'de-by:1', 'de-by-m:2']];
        yield 'several starting points in configured order' => [['asia', 'at'], ['asia:0', 'jp:1', 'at:0']];
        yield 'unknown starting points are ignored' => [['missing', 'jp'], ['jp:0']];
    }

    #[DataProvider('startingPointsDataProvider')]
    #[Test]
    public function startingPointsBecomeTheRoots(array $startingPoints, array $expected): void
    {
        self::assertSame($expected, $this->shape($this->build(new ItemTreeConfiguration(startingPoints: $startingPoints))));
    }

    #[Test]
    public function maxLevelsLimitsTheLevelsBelowTheRoots(): void
    {
        $items = $this->build(new ItemTreeConfiguration(maxLevels: 1));

        self::assertSame(['europe:0', 'at:1', 'de:1', 'ch:1', 'asia:0', 'jp:1'], $this->shape($items));
        self::assertFalse($items[2]['hasChildren']);
    }

    #[Test]
    public function nodesOnNonSelectableLevelsAndNonSelectableNodesCannotBeChecked(): void
    {
        $items = $this->build(new ItemTreeConfiguration(nonSelectableLevels: [0]), ['europe', 'de', 'de-by']);

        $selectable = array_column($items, 'selectable', 'identifier');
        $checked = array_column($items, 'checked', 'identifier');
        self::assertFalse($selectable['europe']);
        self::assertFalse($selectable['de']);
        self::assertTrue($selectable['de-by']);
        self::assertSame(['europe' => false, 'de' => false, 'de-by' => true], array_intersect_key($checked, ['europe' => 0, 'de' => 0, 'de-by' => 0]));
    }

    public static function nonSelectableLevelsWithStartingPointsDataProvider(): \Generator
    {
        yield 'one starting point is level 0' => [['de'], [0], ['de' => false, 'de-by' => true, 'de-by-m' => true]];
        yield 'several starting points are level 1' => [['de', 'asia'], [1], ['de' => false, 'de-by' => true, 'de-by-m' => true, 'asia' => false, 'jp' => true]];
        yield 'level 0 does not affect several starting points' => [['de', 'asia'], [0], ['de' => false, 'de-by' => true, 'de-by-m' => true, 'asia' => true, 'jp' => true]];
        yield 'children of several starting points are level 2' => [['de', 'asia'], [2], ['de' => false, 'de-by' => false, 'de-by-m' => true, 'asia' => true, 'jp' => false]];
    }

    /**
     * Several starting points used to be attached to a virtual root node on level 0, so they are on level 1.
     */
    #[DataProvider('nonSelectableLevelsWithStartingPointsDataProvider')]
    #[Test]
    public function nonSelectableLevelsAreCountedLikeTheLegacyTreeForStartingPoints(array $startingPoints, array $nonSelectableLevels, array $expected): void
    {
        $items = $this->build(new ItemTreeConfiguration(startingPoints: $startingPoints, nonSelectableLevels: $nonSelectableLevels));

        self::assertSame($expected, array_column($items, 'selectable', 'identifier'));
    }

    #[Test]
    public function numericIdentifiersAreSupported(): void
    {
        $nodes = ItemTreeNodes::fromIterable([
            new ItemTreeNode('1', '', 'One'),
            new ItemTreeNode('2', '1', 'Two'),
        ]);

        $items = $this->build(new ItemTreeConfiguration(), [2], $nodes);

        self::assertSame(['1:0', '2:1'], $this->shape($items));
        self::assertTrue($items[1]['checked']);
    }

    #[Test]
    public function nodesInAParentCycleWithoutRootAreLeftOut(): void
    {
        $nodes = ItemTreeNodes::fromIterable([
            new ItemTreeNode('a', 'b'),
            new ItemTreeNode('b', 'a'),
            new ItemTreeNode('c'),
        ]);

        self::assertSame(['c:0'], $this->shape($this->build(new ItemTreeConfiguration(), [], $nodes)));
    }
}
