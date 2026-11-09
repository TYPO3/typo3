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

namespace TYPO3\CMS\Backend\LinkHandler\Event;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Dispatched by the page tab of the link browser for every record link handler
 * configured with "displayIn = page", after the records of the selected page
 * have been fetched. Listeners can filter, sort and group the records.
 */
final class ModifyLinkableRecordsOfPageEvent
{
    /**
     * @param string $linkHandlerIdentifier Identifier of the link handler, TCEMAIN.linkHandler.<identifier>
     * @param string $table Table of the records
     * @param array<string, mixed> $page Record of the selected page
     * @param list<array{label: string, records: list<array<string, mixed>>}> $groups
     */
    public function __construct(
        public readonly string $linkHandlerIdentifier,
        public readonly string $table,
        public readonly array $page,
        private array $groups,
        public readonly ServerRequestInterface $request,
    ) {}

    /**
     * @return list<array{label: string, records: list<array<string, mixed>>}>
     */
    public function getGroups(): array
    {
        return $this->groups;
    }

    /**
     * Each group consists of a label, which may be empty, and its records.
     * A record is the workspace overlaid database row of the table.
     *
     * @param list<array{label: string, records: list<array<string, mixed>>}> $groups
     */
    public function setGroups(array $groups): void
    {
        $this->groups = $groups;
    }
}
