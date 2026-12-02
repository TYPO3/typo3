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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\TcaSelectTreeItems;

use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface;

final readonly class RegionTreeProvider implements ItemTreeProviderInterface
{
    public function getNodes(ItemTreeContext $context): ItemTreeNodes
    {
        $nodes = [
            new ItemTreeNode('europe', '', 'Europe', 'icon-europe'),
            new ItemTreeNode('de', 'europe', 'Germany'),
            new ItemTreeNode('fr', 'europe', 'France'),
            new ItemTreeNode('asia', '', 'Asia'),
            new ItemTreeNode('jp', 'asia', 'Japan'),
        ];
        foreach ($context->availableRows as $uid => $row) {
            $nodes[] = new ItemTreeNode((string)$uid, 'europe', $row['title']);
        }
        return ItemTreeNodes::fromIterable($nodes);
    }
}
