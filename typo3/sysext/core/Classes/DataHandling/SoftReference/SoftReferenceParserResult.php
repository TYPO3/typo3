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

namespace TYPO3\CMS\Core\DataHandling\SoftReference;

/**
 * The result of a soft reference parser: the content with tokens and the matches.
 *
 * content:
 * Is a string containing the input content but possibly with tokens inside.
 * Tokens are strings like {softref:[tokenID]}, which is a placeholder for a value extracted by a softref parser.
 * For each token there MUST be a SoftReference with a SoftReferenceSubstitution defining the tokenID and the tokenValue.
 *
 * matches:
 * SoftReference objects, the keys identify the match within the content. Parsers create the result
 * with fromSoftReferences(), consumers read the matches with getSoftReferences(). The reference index
 * stores the keys as "softref_id".
 *
 * Matches in their array representation, with the keys "matchString", "error" and "subst" ("tokenID",
 * "tokenValue", "type", "recordRef", "title", "description"), are deprecated since v15 and will be
 * removed in v16. Until then, they are kept as they are for consumers of the array representation.
 */
final class SoftReferenceParserResult
{
    private string $content = '';
    private bool $hasMatched = false;

    /**
     * @var array<array-key, SoftReference|array>
     */
    private array $matches = [];

    /**
     * @param string $content The content with tokens in place of the substituted values
     * @param array<array-key, SoftReference|array> $elements The matches, as objects or in the array representation,
     *        which is deprecated since v15 and will be removed in v16
     */
    public static function create(string $content, array $elements): self
    {
        if ($elements === []) {
            return self::createWithoutMatches();
        }
        foreach ($elements as $element) {
            if (!$element instanceof SoftReference) {
                trigger_error(
                    'Passing matches in their array representation to ' . __METHOD__ . '() is deprecated since TYPO3 v15 and will stop working in TYPO3 v16. Pass ' . SoftReference::class . ' objects instead.',
                    E_USER_DEPRECATED
                );
                break;
            }
        }

        $obj = new self();
        $obj->content = $content;
        $obj->matches = $elements;
        $obj->hasMatched = true;

        return $obj;
    }

    /**
     * @param string $content The content with tokens in place of the substituted values
     * @param array<array-key, SoftReference> $softReferences
     */
    public static function fromSoftReferences(string $content, array $softReferences): self
    {
        return self::create($content, $softReferences);
    }

    public static function createWithoutMatches(): self
    {
        // @todo: set protected, use create() with empty elements instead.
        return new self();
    }

    public function hasMatched(): bool
    {
        return $this->hasMatched;
    }

    public function hasContent(): bool
    {
        return $this->content !== '';
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * @return array<array-key, SoftReference>
     */
    public function getSoftReferences(): array
    {
        return array_map(
            static fn(mixed $match): SoftReference => $match instanceof SoftReference
                ? $match
                : SoftReference::fromArray(is_array($match) ? $match : []),
            $this->matches
        );
    }

    /**
     * @deprecated since v15, will be removed in v16. Use getSoftReferences() instead.
     */
    public function getMatchedElements(): array
    {
        trigger_error(
            __METHOD__ . '() is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use getSoftReferences() instead.',
            E_USER_DEPRECATED
        );
        return $this->toArray();
    }

    /**
     * The matches in their array representation, matches given as arrays as they are.
     *
     * @internal Only for the array based data structures of the reference index and its consumers
     */
    public function toArray(): array
    {
        return array_map(
            static fn(mixed $match): mixed => $match instanceof SoftReference ? $match->toArray() : $match,
            $this->matches
        );
    }
}
