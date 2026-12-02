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

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adjusts the nodes of the item tree of a field, configured with the TCA option "treeProcessors"
 * of a field. Processors run in the order of their array keys, after the tree provider
 * and before starting points, levels and the selection are applied.
 *
 * Implementations are services: dependencies are injected, and the same instance
 * serves all fields and records, so it must not keep state between calls.
 */
#[AutoconfigureTag('item_tree.processor')]
interface ItemTreeProcessorInterface
{
    /**
     * @param array $parameters The "parameters" of the processor configuration
     */
    public function processNodes(ItemTreeNodes $nodes, ItemTreeContext $context, array $parameters): ItemTreeNodes;
}
