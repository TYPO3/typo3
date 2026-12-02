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
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProcessorInterface;

final readonly class PrefixLabelsProcessor implements ItemTreeProcessorInterface
{
    public function processNodes(ItemTreeNodes $nodes, ItemTreeContext $context, array $parameters): ItemTreeNodes
    {
        return $nodes->map(
            static fn(ItemTreeNode $node): ItemTreeNode => new ItemTreeNode(
                $node->identifier,
                $node->parentIdentifier,
                ($parameters['prefix'] ?? '') . $node->label,
                $node->icon,
                $node->overlayIcon,
                $node->selectable,
            )
        );
    }
}
