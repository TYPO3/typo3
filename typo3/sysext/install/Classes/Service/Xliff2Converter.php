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

namespace TYPO3\CMS\Install\Service;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Rewrites a downloaded XLIFF 2.x translation file to XLIFF 1.2, the newest
 * format this TYPO3 version can read. Only ids, labels and the approval
 * state are kept.
 *
 * @internal This class is only meant to be used within EXT:install and is not part of the TYPO3 Core API.
 */
class Xliff2Converter
{
    public function convertFile(string $file): void
    {
        $source = new \DOMDocument();
        if (!$source->load($file, LIBXML_NOERROR | LIBXML_NOWARNING)
            || !str_starts_with($source->documentElement->getAttribute('version'), '2.')
        ) {
            return;
        }
        $xpath = new \DOMXPath($source);
        $xpath->registerNamespace('x', (string)$source->documentElement->namespaceURI);

        $target = new \DOMDocument('1.0', 'UTF-8');
        $target->formatOutput = true;
        $originalName = 'original.' . basename($file);
        // "--" is not allowed within XML comments
        $target->appendChild($target->createComment(' Automatically migrated, original file: ' . str_replace('--', '- -', $originalName) . ' '));
        $root = $target->appendChild($target->createElement('xliff'));
        $root->setAttribute('version', '1.2');
        $fileElement = $root->appendChild($target->createElement('file'));
        $fileElement->setAttribute('source-language', $source->documentElement->getAttribute('srcLang'));
        // Some packs carry the XLIFF 1.2 attribute on <file> instead of trgLang
        $fileElement->setAttribute(
            'target-language',
            $source->documentElement->getAttribute('trgLang') ?: (string)$xpath->evaluate('string(//x:file/@target-language)')
        );
        $fileElement->setAttribute('datatype', 'plaintext');
        $body = $fileElement->appendChild($target->createElement('body'));

        /** @var \DOMElement $unit */
        foreach ($xpath->query('//x:unit') as $unit) {
            // Only the first segment: this version never outputs further plural forms
            /** @var \DOMElement|null $segment */
            $segment = $xpath->query('x:segment', $unit)->item(0);
            if ($segment === null) {
                continue;
            }
            $sourceText = $xpath->query('x:source', $segment)->item(0)->textContent ?? '';
            // This version would output an empty label for a missing target
            $targetText = $xpath->query('x:target', $segment)->item(0)->textContent ?? $sourceText;
            $transUnit = $body->appendChild($target->createElement('trans-unit'));
            $transUnit->setAttribute('id', $unit->getAttribute('id'));
            if (in_array($segment->getAttribute('state'), ['initial', 'translated'], true)) {
                $transUnit->setAttribute('approved', 'no');
            }
            foreach (['source' => $sourceText, 'target' => $targetText] as $name => $text) {
                $element = $transUnit->appendChild($target->createElement($name));
                $element->appendChild($target->createTextNode($text));
            }
        }

        copy($file, dirname($file) . '/' . $originalName);
        GeneralUtility::writeFile($file, (string)$target->saveXML(), true);
    }
}
