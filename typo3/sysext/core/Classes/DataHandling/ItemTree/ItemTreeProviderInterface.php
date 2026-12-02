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
 * Delivers the nodes of the item tree of a field, configured with the TCA option
 * "treeProvider", for example of a select field with renderType "selectTree" or a
 * category field.
 *
 * Implementations are services: dependencies are injected, and the same instance
 * serves all fields and records, so it must not keep state between calls.
 * Starting points, levels, selectable levels and the selection are applied to the
 * returned nodes by TYPO3, a provider only returns which nodes exist.
 */
#[AutoconfigureTag('item_tree.provider')]
interface ItemTreeProviderInterface
{
    public function getNodes(ItemTreeContext $context): ItemTreeNodes;
}
