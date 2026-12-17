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

namespace TYPO3\CMS\Linkvalidator\Linktype;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Linkvalidator\LinkAnalyzer;

/**
 * This class provides Check File Links plugin implementation
 */
class FileLinktype extends AbstractLinktype
{
    protected string $identifier = 'file';

    /**
     * Type fetching method, based on the type that softRefParserObj returns
     *
     * @param array $value Reference properties
     * @param string $type Current type
     * @param string $key Validator hook name
     * @return string fetched type
     */
    public function fetchType(array $value, string $type, string $key): string
    {
        $tokenValue = strtolower((string)$value['tokenValue']);
        if (str_starts_with($tokenValue, 'file:') || str_starts_with($tokenValue, 't3://file?')) {
            $type = 'file';
        }
        return $type;
    }

    /**
     * Checks a given URL + /path/filename.ext for validity
     *
     * @param string $url Url to check
     * @param array $softRefEntry The soft reference entry which builds the context of the url
     * @param \TYPO3\CMS\Linkvalidator\LinkAnalyzer $reference Parent instance
     * @return bool TRUE on success or FALSE on error
     */
    public function checkLink(string $url, array $softRefEntry, LinkAnalyzer $reference): bool
    {
        $url = $this->resolveFileIdentifier($url);
        if ($url === null) {
            return false;
        }
        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        try {
            $file = $resourceFactory->retrieveFileOrFolderObject($url);
        } catch (FileDoesNotExistException|FolderDoesNotExistException $e) {
            return false;
        }

        return ($file !== null) ? !$file->isMissing() : false;
    }

    /**
     * Generate the localized error message from the error params saved from the parsing
     *
     * @param array $errorParams All parameters needed for the rendering of the error message
     * @return string Validation error message
     */
    public function getErrorMessage(array $errorParams): string
    {
        return $this->getLanguageService()->sL('LLL:EXT:linkvalidator/Resources/Private/Language/Module/locallang.xlf:list.report.filenotexisting');
    }

    /**
     * Names the linked file by its combined identifier and id, as the file might
     * not be reachable at all, e.g. if it is missing or its record does not exist.
     *
     * @param array $row Broken link record
     */
    public function getBrokenUrl(array $row): string
    {
        $identifier = preg_replace('/^file:/i', '', $this->resolveFileIdentifier((string)$row['url']) ?? (string)$row['url']);
        if (!MathUtility::canBeInterpretedAsInteger($identifier)) {
            return $identifier;
        }
        $file = BackendUtility::getRecord('sys_file', (int)$identifier, ['storage', 'identifier']);
        $combinedIdentifier = $file !== null ? $file['storage'] . ':' . $file['identifier'] : '';
        return ltrim($combinedIdentifier . ' (id=' . (int)$identifier . ')');
    }

    /**
     * Returns the uid of rich text links like "t3://file?uid=42", or the link itself,
     * e.g. "file:42" of link fields. Null if a rich text link has no uid.
     */
    private function resolveFileIdentifier(string $url): ?string
    {
        if (!str_starts_with(strtolower($url), 't3://file?')) {
            return $url;
        }
        if (!preg_match('/[?&](?:amp;)?uid=(\d+)/', $url, $uidMatch)) {
            return null;
        }
        return $uidMatch[1];
    }
}
