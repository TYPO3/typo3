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
 * One match of a soft reference parser in the content of a field.
 */
final readonly class SoftReference
{
    /**
     * @param string $matchString The matched part of the content, for information only
     * @param SoftReferenceSubstitution|null $substitution Null if the match is not replaced by a token in the content
     * @param string $error Why the match could not be resolved, if it could not
     */
    public function __construct(
        public string $matchString,
        public ?SoftReferenceSubstitution $substitution = null,
        public string $error = '',
    ) {}

    /**
     * Creates the soft reference from a matched element in the array representation
     * soft reference parsers returned before this object existed.
     *
     * @see SoftReferenceParserResult
     * @internal Only for the array representation of the matches
     */
    public static function fromArray(array $element): self
    {
        return new self(
            (string)($element['matchString'] ?? ''),
            is_array($element['subst'] ?? null) ? SoftReferenceSubstitution::fromArray($element['subst']) : null,
            (string)($element['error'] ?? ''),
        );
    }

    public function hasSubstitution(): bool
    {
        return $this->substitution !== null;
    }

    /**
     * @internal Only for the array representation of the matches
     */
    public function toArray(): array
    {
        $element = ['matchString' => $this->matchString];
        if ($this->substitution !== null) {
            $element['subst'] = $this->substitution->toArray();
        }
        if ($this->error !== '') {
            $element['error'] = $this->error;
        }
        return $element;
    }
}
