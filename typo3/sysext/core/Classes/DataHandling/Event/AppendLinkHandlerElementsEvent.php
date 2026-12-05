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

namespace TYPO3\CMS\Core\DataHandling\Event;

use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;

/**
 * Event fired by the typolink soft reference parsers for links of a type they do not know,
 * for example of a custom link handler. Listeners add the soft reference of such a link with
 * addSoftReference(), which marks the event as resolved.
 */
final class AppendLinkHandlerElementsEvent
{
    private bool $isResolved = false;

    /**
     * @param array<array-key, SoftReference|array> $elements The soft references found so far
     * @param string|int|null $key The key of the link in the soft references, defaults to "<tokenId>:<idx>"
     */
    public function __construct(
        private array $linkParts,
        private string $content,
        private array $elements,
        private readonly int $idx,
        private readonly string $tokenId,
        private readonly string|int|null $key = null,
    ) {}

    public function getLinkParts(): array
    {
        return $this->linkParts;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * @return array The soft references found so far in their array representation
     * @deprecated since v15, will be removed in v16. Use getSoftReferences() instead.
     */
    public function getElements(): array
    {
        trigger_error(
            __METHOD__ . '() is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use getSoftReferences() instead.',
            E_USER_DEPRECATED
        );
        return array_map(
            static fn(mixed $element): mixed => $element instanceof SoftReference ? $element->toArray() : $element,
            $this->elements
        );
    }

    /**
     * @return array<array-key, SoftReference> The soft references found so far
     */
    public function getSoftReferences(): array
    {
        return array_map(
            static fn(mixed $element): SoftReference => $element instanceof SoftReference
                ? $element
                : SoftReference::fromArray(is_array($element) ? $element : []),
            $this->elements
        );
    }

    /**
     * @internal The soft references as objects or arrays, as they have been added, for the parsers
     * @return array<array-key, SoftReference|array>
     */
    public function getMatches(): array
    {
        return $this->elements;
    }

    public function getIdx(): int
    {
        return $this->idx;
    }

    public function getTokenId(): string
    {
        return $this->tokenId;
    }

    /**
     * The key of the link in the soft references, as the soft reference parser uses it
     */
    public function getKey(): string|int
    {
        return $this->key ?? $this->tokenId . ':' . $this->idx;
    }

    public function setLinkParts(array $linkParts): void
    {
        $this->linkParts = $linkParts;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    /**
     * @deprecated since v15, will be removed in v16. Use setSoftReferences() instead.
     */
    public function setElements(array $elements): void
    {
        trigger_error(
            __METHOD__ . '() is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use setSoftReferences() instead.',
            E_USER_DEPRECATED
        );
        $this->elements = $elements;
    }

    /**
     * Replaces the soft references found so far
     *
     * @param array<array-key, SoftReference> $softReferences
     */
    public function setSoftReferences(array $softReferences): void
    {
        $this->elements = $softReferences;
    }

    /**
     * Adds the soft reference of the link and marks the event as resolved. The key defaults to
     * the one the soft reference parser uses for the link, see getKey().
     */
    public function addSoftReference(SoftReference $softReference, string|int|null $key = null): void
    {
        $this->elements[$key ?? $this->getKey()] = $softReference;
        $this->isResolved = true;
    }

    /**
     * @deprecated since v15, will be removed in v16. Use addSoftReference() instead.
     */
    public function addElements(array $elements)
    {
        trigger_error(
            __METHOD__ . '() is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use addSoftReference() instead.',
            E_USER_DEPRECATED
        );
        foreach ($elements as $key => $element) {
            $existingElement = $this->elements[$key] ?? null;
            if ($existingElement instanceof SoftReference) {
                $existingElement = $existingElement->toArray();
            }
            $this->elements[$key] = is_array($existingElement) && is_array($element)
                ? array_replace_recursive($existingElement, $element)
                : $element;
        }
        $this->isResolved = true;
    }

    public function isResolved(): bool
    {
        return $this->isResolved;
    }
}
