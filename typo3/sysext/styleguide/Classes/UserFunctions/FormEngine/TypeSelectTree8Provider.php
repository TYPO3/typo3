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

namespace TYPO3\CMS\Styleguide\UserFunctions\FormEngine;

use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeContext;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNode;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeNodes;
use TYPO3\CMS\Core\DataHandling\ItemTree\ItemTreeProviderInterface;

/**
 * A tree provider for select_tree_8 that does not read records from the
 * database, e.g. like a provider fetching its data from a remote service.
 *
 * @internal
 */
final readonly class TypeSelectTree8Provider implements ItemTreeProviderInterface
{
    public function getNodes(ItemTreeContext $context): ItemTreeNodes
    {
        return ItemTreeNodes::fromIterable([
            new ItemTreeNode('europe', '', 'Europe', selectable: false),
            new ItemTreeNode('at', 'europe', 'Austria'),
            new ItemTreeNode('de', 'europe', 'Germany'),
            new ItemTreeNode('de-by', 'de', 'Bavaria'),
            new ItemTreeNode('de-be', 'de', 'Berlin'),
            new ItemTreeNode('ch', 'europe', 'Switzerland'),
        ]);
    }
}
