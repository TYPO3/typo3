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
 * The content of a field in which soft reference parsers replaced the values they found
 * by tokens "{softref:<tokenId>}", together with these soft references.
 *
 * @internal
 */
final readonly class TokenizedContent
{
    private const TOKEN_PREFIX = '{softref:';

    /**
     * @param array<array-key, SoftReference|array> $softReferences The soft references, as objects or in the array representation
     */
    public function __construct(
        public string $content,
        private array $softReferences,
    ) {}

    /**
     * Replaces the tokens by the given values, and the tokens without a given value by their token value.
     *
     * @param array<string, string> $valuesByTokenId
     */
    public function substitute(array $valuesByTokenId = []): string
    {
        $content = $this->content;
        foreach ($this->softReferences as $softReference) {
            [$tokenId, $tokenValue] = $this->getToken($softReference);
            if ($tokenId === '') {
                continue;
            }
            $content = str_replace(self::TOKEN_PREFIX . $tokenId . '}', (string)($valuesByTokenId[$tokenId] ?? $tokenValue), $content);
        }
        return $content;
    }

    public static function containsTokens(string $content): bool
    {
        return str_contains($content, self::TOKEN_PREFIX);
    }

    /**
     * @return array{0: string, 1: string} Token ID and token value
     */
    private function getToken(SoftReference|array $softReference): array
    {
        if ($softReference instanceof SoftReference) {
            return [$softReference->substitution->tokenId ?? '', $softReference->substitution->tokenValue ?? ''];
        }
        return [(string)($softReference['subst']['tokenID'] ?? ''), (string)($softReference['subst']['tokenValue'] ?? '')];
    }
}
