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

namespace TYPO3\CMS\Core\Domain;

use TYPO3\CMS\Core\Domain\Record\PagePermissions;

/**
 * The ancestry of a page: the page itself and its parent pages up to the root level,
 * ordered from the page to the root level, as PageAncestryResolver::resolve() returns it.
 * It is the API to work with the parent pages of a page in the backend, PagePath the
 * smaller API to show the path of a page.
 *
 * Pick the representation by what is needed of the pages:
 *
 * - getPageIds() for the uids only, no page objects are created
 * - iterating, getPage() or getPagesFromRootLevel() for Page objects, to evaluate the
 *   system properties - hidden, deleted, sorting, start and end time, user groups - and
 *   the page type independent of the field names, or to hand pages on to templates
 * - getRawPages() for the database rows, to hand them on to APIs expecting a rootline
 *   array - TypoScript, TSconfig, the site lookup, FormEngine, page previews - or to
 *   read fields that are not available for every page type
 *
 * Page objects are only created when they are accessed, once per page.
 *
 * @implements \IteratorAggregate<int, Page>
 */
final class PageAncestry implements \IteratorAggregate, \Countable
{
    /** @var array<int, Page> */
    private array $pages = [];

    /**
     * @param list<array<string, mixed>> $records Page records, ordered from the page to the root level
     * @param array<int, PagePermissions|null> $permissions Permission settings by page uid
     * @param \Closure(array<string, mixed>): Page $pageFactory
     * @internal Use PageAncestryResolver to create a page ancestry
     */
    public function __construct(
        private readonly int $pageId,
        private readonly array $records,
        private readonly array $permissions,
        private readonly \Closure $pageFactory,
    ) {}

    /**
     * @return \Generator<int, Page>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->records as $index => $record) {
            yield $this->getPageAt($index);
        }
    }

    public function count(): int
    {
        return count($this->records);
    }

    /**
     * Returns the page the ancestry was resolved for, null if it does not exist.
     */
    public function getPage(): ?Page
    {
        return $this->records === [] ? null : $this->getPageAt(0);
    }

    /**
     * Whether the ancestry reaches the root level. It does not, if a page in between
     * is deleted or does not exist, or if the page tree contains a cycle.
     */
    public function isComplete(): bool
    {
        if ($this->pageId === 0) {
            return true;
        }
        if ($this->records === []) {
            return false;
        }
        return (int)$this->records[array_key_last($this->records)]['pid'] === 0;
    }

    /**
     * @return list<Page> Pages, ordered from the root level to the page
     */
    public function getPagesFromRootLevel(): array
    {
        return array_reverse(iterator_to_array($this, false));
    }

    /**
     * @return list<int> Page uids, ordered from the page to the root level
     */
    public function getPageIds(): array
    {
        return array_map(static fn(array $record): int => (int)$record['uid'], $this->records);
    }

    /**
     * Returns the permission settings of a page in the ancestry. For pages with a workspace
     * version, these are the settings of the live page.
     *
     * @internal Use PagePermissionEvaluator to evaluate the permissions of a user
     */
    public function getPermissions(int $pageId): ?PagePermissions
    {
        return $this->permissions[$pageId] ?? null;
    }

    /**
     * Returns the database rows of the pages as rootline array: keys count from the root
     * level, ordered from the page to the root level, and a complete ancestry ends with a
     * row for the virtual tree root with uid 0, as BackendUtility::BEgetRootLine() did.
     *
     * Without the virtual tree root, this is the structure of RootlineUtility::get() as
     * expected by TypoScript: the page on the root level has the key 0.
     *
     * Use getPageIds() or the Page objects instead, if the rows are not handed on.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRawPages(bool $includeVirtualRoot = true): array
    {
        $includeVirtualRoot = $includeVirtualRoot && $this->isComplete();
        $key = count($this->records) + ($includeVirtualRoot ? 1 : 0);
        $rootLine = [];
        foreach ($this->records as $record) {
            $rootLine[--$key] = $record;
        }
        if ($includeVirtualRoot) {
            $fieldNames = array_filter(
                array_keys($this->records[0] ?? ['pid' => null]),
                static fn(string $fieldName): bool => !str_starts_with($fieldName, '_')
            );
            $rootLine[0] = ['uid' => 0] + array_fill_keys($fieldNames, null);
        }
        return $rootLine;
    }

    /**
     * Returns the ancestry limited to its first pages, starting with the page itself.
     *
     * @internal Used to end an ancestry at the first page the user must not see.
     */
    public function slice(int $length): self
    {
        if ($length >= count($this->records)) {
            return $this;
        }
        return new self($this->pageId, array_slice($this->records, 0, max($length, 0)), $this->permissions, $this->pageFactory);
    }

    private function getPageAt(int $index): Page
    {
        return $this->pages[$index] ??= ($this->pageFactory)($this->records[$index]);
    }
}
