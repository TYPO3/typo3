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
 * One node of the item tree of a field, as delivered by a tree provider.
 *
 * The identifier is the value stored in the field when the node is selected.
 * An empty parent identifier, or one no other node has, puts the node on the top level.
 */
final readonly class ItemTreeNode
{
    public function __construct(
        public string $identifier,
        public string $parentIdentifier = '',
        public string $label = '',
        public string $icon = '',
        public string $overlayIcon = '',
        public bool $selectable = true,
    ) {}
}
