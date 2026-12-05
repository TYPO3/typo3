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
 * Finding URLs in content
 */
class UrlSoftReferenceParser extends AbstractSoftReferenceParser
{
    /**
     * We do not use a-z for letters, so we can also allow unicode characters. For this purpose we use \p{L}, for example.
     * And we must use the modifier "u" in the regex.
     * Domains may contain umlauts (ä,ö,ü).
     *
     * PHP regex with unicode character properties:
     * \p{L}: letter
     * \p{Ll}: lower case letter
     * @see https://www.php.net/manual/en/regexp.reference.unicode.php
     */
    protected const REGEXP = '/([^[:alnum:]\'"=]+|\\s+)((https?|ftp):\\/\\/[!#$&-;=?-\[\]_\\p{L}~](?:[!#$&-;=?-\[\]_\\p{L}~]+|%[0-9\\p{L}]{2})*)/u';

    /**
     * Characters which are valid within an URL, but are punctuation of the surrounding
     * text if they show up at the very end of a detected URL.
     */
    protected const TRAILING_PUNCTUATION = '.,;:!?"\'';

    /**
     * Closing brackets are only part of an URL if they have been opened within the URL itself,
     * as in https://example.org/TYPO3_(CMS)
     */
    protected const TRAILING_BRACKETS = [
        ')' => '(',
        ']' => '[',
    ];

    public function parse(string $table, string $field, int $uid, string $content, string $structurePath = ''): SoftReferenceParserResult
    {
        $this->setTokenIdBasePrefix($table, (string)$uid, $field, $structurePath);
        $elements = [];
        $modifiedContent = ' ' . $content . ' ';

        // Find all URLs using preg_match_all
        $matches = [];
        if (preg_match_all(self::REGEXP, $modifiedContent, $matches, PREG_SET_ORDER)) {
            $idx = 0;
            // Process each match
            foreach ($matches as $match) {
                $prefix = $match[1];
                $url = $this->trimTrailingCharacters($match[2]);
                // Nothing but the scheme is left, which happens for content like "(http://.)"
                if (str_ends_with($url, '://')) {
                    continue;
                }

                $tokenID = $this->makeTokenID((string)$idx);
                $elements[$idx] = [];
                $elements[$idx]['matchString'] = $url;

                if (in_array('subst', $this->parameters, true)) {
                    // Replace the URL with a token in the content
                    $modifiedContent = str_replace($prefix . $url, $prefix . '{softref:' . $tokenID . '}', $modifiedContent);
                    $elements[$idx]['subst'] = [
                        'type' => 'string',
                        'tokenID' => $tokenID,
                        'tokenValue' => $url,
                    ];
                }
                $idx++;
            }
        }

        return SoftReferenceParserResult::create(
            substr($modifiedContent, 1, -1),
            $elements
        );
    }

    /**
     * URLs in text are usually surrounded by punctuation, which the regex cannot tell apart from
     * an URL that legitimately ends with such a character. Strip those trailing characters, so
     * "(https://example.org/foo)." is detected as "https://example.org/foo". HTML entities such
     * as &nbsp; are stripped as a whole, before their semicolon is taken for punctuation.
     */
    protected function trimTrailingCharacters(string $url): string
    {
        while ($url !== '') {
            $withoutEntity = preg_replace('/&[a-zA-Z0-9#]{2,8};$/', '', $url);
            if ($withoutEntity !== $url) {
                $url = $withoutEntity;
                continue;
            }
            $lastCharacter = substr($url, -1);
            if (str_contains(self::TRAILING_PUNCTUATION, $lastCharacter)) {
                $url = substr($url, 0, -1);
                continue;
            }
            $openingBracket = self::TRAILING_BRACKETS[$lastCharacter] ?? null;
            if ($openingBracket !== null && substr_count($url, $lastCharacter) > substr_count($url, $openingBracket)) {
                $url = substr($url, 0, -1);
                continue;
            }
            break;
        }

        return $url;
    }
}
