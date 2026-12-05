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
 * The replaceable part of a soft reference: The tokenized content of a parser result
 * contains "{softref:<tokenId>}" in place of the token value.
 *
 * The link type tells which kind of link the value has been found in, for links the
 * type of LinkService ("page", "file", "url", "email", "telephone", "record") or the
 * identifier of a custom link handler. It is empty for values not found in links.
 * The array representation does not contain it.
 */
final readonly class SoftReferenceSubstitution
{
    private function __construct(
        public SoftReferenceTargetType $type,
        public string $tokenId,
        public string $tokenValue,
        public string $recordTable = '',
        public int $recordUid = 0,
        public string $title = '',
        public string $description = '',
        public string $linkType = '',
    ) {}

    public static function forRecord(string $tokenId, string $tokenValue, string $recordTable, int $recordUid, string $linkType = '', string $title = '', string $description = ''): self
    {
        return new self(SoftReferenceTargetType::Record, $tokenId, $tokenValue, $recordTable, $recordUid, $title, $description, $linkType);
    }

    public static function forValue(string $tokenId, string $tokenValue, string $linkType = '', string $title = '', string $description = ''): self
    {
        return new self(SoftReferenceTargetType::Value, $tokenId, $tokenValue, '', 0, $title, $description, $linkType);
    }

    /**
     * Creates the substitution from the "subst" array of a matched element. Returns null
     * if the array does not describe a substitution of a known type: Such elements are
     * not added to the reference index.
     *
     * The type "external" was used by the typolink soft reference parsers for URLs in
     * earlier versions and is still found in export files of ext:impexp, it is a value.
     *
     * @internal Only for the array representation of the matches
     */
    public static function fromArray(array $substitution): ?self
    {
        $type = (string)($substitution['type'] ?? '');
        $tokenId = (string)($substitution['tokenID'] ?? '');
        $tokenValue = (string)($substitution['tokenValue'] ?? '');
        $title = (string)($substitution['title'] ?? '');
        $description = (string)($substitution['description'] ?? '');
        if ($type === 'string' || $type === 'external') {
            return self::forValue($tokenId, $tokenValue, '', $title, $description);
        }
        if ($type !== 'db') {
            return null;
        }
        $recordReference = explode(':', (string)($substitution['recordRef'] ?? ''), 2);
        if (count($recordReference) !== 2 || $recordReference[0] === '') {
            return null;
        }
        return self::forRecord($tokenId, $tokenValue, $recordReference[0], (int)$recordReference[1], '', $title, $description);
    }

    public function isRecord(): bool
    {
        return $this->type === SoftReferenceTargetType::Record;
    }

    /**
     * @return string The referenced record in the form "<table>:<uid>", empty for values
     */
    public function getRecordReference(): string
    {
        return $this->isRecord() ? $this->recordTable . ':' . $this->recordUid : '';
    }

    /**
     * @internal Only for the array representation of the matches
     */
    public function toArray(): array
    {
        $substitution = ['type' => $this->type->value];
        if ($this->isRecord()) {
            $substitution['recordRef'] = $this->getRecordReference();
        }
        $substitution['tokenID'] = $this->tokenId;
        $substitution['tokenValue'] = $this->tokenValue;
        if ($this->title !== '') {
            $substitution['title'] = $this->title;
        }
        if ($this->description !== '') {
            $substitution['description'] = $this->description;
        }
        return $substitution;
    }
}
