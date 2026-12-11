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

/**
 * The path of a page in the page tree, ordered from the root level down to the page
 * itself, as editors see it in the backend. It is the small API to show the path of a
 * page, for example with the ViewHelper <be:pagePath>. To work with the parent pages of
 * a page, use the PageAncestry from PageAncestryResolver::resolve().
 *
 * A path is incomplete if it does not reach the root level: a page in between is
 * deleted or missing, or the path was resolved for a user and ends below the first
 * page the user must not see. The path of a page the user must not see is empty.
 *
 * Page objects are only created when they are accessed.
 *
 * @implements \IteratorAggregate<int, Page>
 */
final readonly class PagePath implements \IteratorAggregate, \Countable
{
    /**
     * @internal Use PageAncestryResolver::resolvePath() or resolveShownPath() to create a page path
     */
    public function __construct(
        private PageAncestry $ancestry,
    ) {}

    /**
     * @return \Generator<int, Page>
     */
    public function getIterator(): \Generator
    {
        yield from $this->ancestry->getPagesFromRootLevel();
    }

    public function count(): int
    {
        return count($this->ancestry);
    }

    /**
     * @return list<Page> Pages, ordered from the root level to the page
     */
    public function getPages(): array
    {
        return $this->ancestry->getPagesFromRootLevel();
    }

    /**
     * Ends the path below the lowest of the given pages, for example pages hidden from the user.
     *
     * @param list<int> $pageIds
     */
    public function endBelow(array $pageIds): self
    {
        $length = 0;
        foreach ($this->ancestry->getPageIds() as $pageId) {
            if (in_array($pageId, $pageIds, true)) {
                return new self($this->ancestry->slice($length));
            }
            $length++;
        }
        return $this;
    }

    /**
     * Whether the path starts on the root level of the page tree.
     */
    public function isComplete(): bool
    {
        return $this->ancestry->isComplete();
    }
}
