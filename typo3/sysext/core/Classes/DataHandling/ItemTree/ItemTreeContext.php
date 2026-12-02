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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Everything a tree provider or processor may need to know about the field, the record
 * and the current request.
 */
final readonly class ItemTreeContext
{
    /**
     * @param array $fieldConfiguration The processed "config" of the field, including page TSconfig overrides
     * @param array $row The record the field belongs to
     * @param list<string> $selectedValues Values currently stored in the field
     * @param array<int, array> $availableRows Records of the "foreign_table" of the field, indexed by uid,
     *        if the caller already fetched them, e.g. FormEngine: overlaid for the workspace and filtered by
     *        "foreign_table_where", page TSconfig and permissions. Empty if the records were not fetched
     */
    public function __construct(
        public string $table,
        public string $field,
        public array $fieldConfiguration,
        public ItemTreeConfiguration $tree,
        public array $row,
        public array $selectedValues,
        public array $availableRows = [],
        public int $effectivePid = 0,
        public int $workspaceId = 0,
        public ?SiteInterface $site = null,
        public ?ServerRequestInterface $request = null,
    ) {}
}
