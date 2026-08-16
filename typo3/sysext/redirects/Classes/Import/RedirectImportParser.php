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

namespace TYPO3\CMS\Redirects\Import;

use TYPO3\CMS\Core\Utility\CsvUtility;

/**
 * Turns the raw input of an import into a list of items. Kept free of any knowledge about
 * where that string came from, so a file upload or a CLI command can reuse it as is.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectImportParser
{
    /**
     * The documented separator. Not configurable: the input is two columns of URLs, and a
     * semicolon is the one common separator that practically never occurs inside a URL.
     */
    private const DELIMITER = ';';

    /**
     * @return list<RedirectImportItem>
     */
    public function parse(string $input): array
    {
        $input = $this->normalizeLineEndings($input);
        if (trim($input) === '') {
            return [];
        }

        $items = [];
        // CsvUtility keeps empty lines as rows, so the array index maps 1:1 onto the line
        // number the editor sees in the textarea. Keep it that way when skipping lines.
        foreach (CsvUtility::csvToArray($input, $this->detectDelimiter($input)) as $index => $row) {
            $line = $index + 1;
            $source = trim((string)($row[0] ?? ''));
            $target = trim((string)($row[1] ?? ''));

            if ($source === '' && $target === '') {
                continue;
            }
            if ($line === 1 && $this->isHeaderRow($source, $target)) {
                continue;
            }

            $items[] = new RedirectImportItem(line: $line, source: $source, target: $target);
        }

        return $items;
    }

    /**
     * Copying two columns out of a spreadsheet yields tab separated text, which is the one
     * paste that realistically is not semicolon separated. Only assumed when there is no
     * semicolon at all, so the documented format always wins.
     */
    private function detectDelimiter(string $input): string
    {
        return !str_contains($input, self::DELIMITER) && str_contains($input, "\t")
            ? "\t"
            : self::DELIMITER;
    }

    /**
     * A header row is optional. Recognized so pasting an exported file just works.
     */
    private function isHeaderRow(string $source, string $target): bool
    {
        return strtolower($source) === 'source' && strtolower($target) === 'target';
    }

    private function normalizeLineEndings(string $input): string
    {
        // Strip a UTF-8 BOM, it would otherwise end up in the source of the very first line.
        if (str_starts_with($input, "\xEF\xBB\xBF")) {
            $input = substr($input, 3);
        }

        return str_replace(["\r\n", "\r"], "\n", $input);
    }
}
