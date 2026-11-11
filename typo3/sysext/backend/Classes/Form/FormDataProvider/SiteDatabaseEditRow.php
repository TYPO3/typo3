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

namespace TYPO3\CMS\Backend\Form\FormDataProvider;

use TYPO3\CMS\Backend\Configuration\SiteTcaConfiguration;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Core\Configuration\Processor\Placeholder\EnvPlaceholderProcessor;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Special data provider for the sites configuration module.
 *
 * Fetch "row" data from yml file and set as 'databaseRow'
 */
readonly class SiteDatabaseEditRow implements FormDataProviderInterface
{
    public function __construct(
        private SiteFinder $siteFinder,
        private SiteTcaConfiguration $siteTcaConfiguration,
        private EnvPlaceholderProcessor $envPlaceholderProcessor,
    ) {}

    /**
     * First level of ['customData']['siteData'] to ['databaseRow']
     *
     * @throws \RuntimeException
     */
    public function addData(array $result): array
    {
        if ($result['command'] !== 'edit' || !empty($result['databaseRow'])) {
            return $result;
        }

        $tableName = $result['tableName'];
        if ($tableName === 'site') {
            $rootPageId = (int)$result['vanillaUid'];
            $rowData = $this->getRawConfigurationForSiteWithRootPageId($rootPageId);
            $result['databaseRow']['uid'] = $rowData['rootPageId'];
            $result['databaseRow']['identifier'] = $result['customData']['siteIdentifier'];
        } elseif (in_array($tableName, ['site_errorhandling', 'site_language', 'site_route', 'site_base_variant'], true)) {
            $unprocessedRootPageId = $result['inlineTopMostParentUid'] ?? $result['inlineParentUid'];

            $processedRootPageId = $this->envPlaceholderProcessor->canProcess($unprocessedRootPageId)
                ? (int)$this->envPlaceholderProcessor->process($unprocessedRootPageId)
                : (int)$unprocessedRootPageId;

            try {
                $rowData = $this->getRawConfigurationForSiteWithRootPageId($processedRootPageId);
                $parentFieldName = $result['inlineParentFieldName'];
                if (!isset($rowData[$parentFieldName])) {
                    throw new \RuntimeException('Field "' . $parentFieldName . '" not found', 1520886092);
                }
                $rowData = $rowData[$parentFieldName][$result['vanillaUid']];
                if ($tableName === 'site_language') {
                    $rowData = $this->convertFallbackType($rowData);
                }
                $result['databaseRow']['uid'] = $result['vanillaUid'];
            } catch (SiteNotFoundException $e) {
                $rowData = [];
            }
        } else {
            throw new \RuntimeException('Other tables not implemented', 1520886234);
        }

        foreach ($rowData as $fieldName => $value) {
            // Flat values only - databaseRow has no "tree"
            if (!is_array($value)) {
                $result['databaseRow'][$fieldName] = $value;
            }
        }
        // All "records" are always on pid 0
        $result['databaseRow']['pid'] = 0;
        return $result;
    }

    /**
     * Shows the language mode and the fallback chain the deprecated "fallbackType" is converted to,
     * so saving the form stores "languageMode" instead.
     */
    protected function convertFallbackType(array $languageConfiguration): array
    {
        if ((int)($languageConfiguration['languageId'] ?? 0) <= LanguageMarker::DEFAULT_LANGUAGE
            || (string)($languageConfiguration['languageMode'] ?? '') !== ''
        ) {
            unset($languageConfiguration['fallbackType']);
            return $languageConfiguration;
        }
        $fallbacks = $languageConfiguration['fallbacks'] ?? [];
        if (is_string($fallbacks)) {
            $fallbacks = $fallbacks === '' ? [] : explode(',', $fallbacks);
        } elseif (is_scalar($fallbacks)) {
            $fallbacks = [$fallbacks];
        }
        [$languageMode, $fallbackLanguageIds] = SiteLanguage::resolveLanguageMode(
            (string)($languageConfiguration['languageMode'] ?? ''),
            (string)($languageConfiguration['fallbackType'] ?? ''),
            array_map(intval(...), (array)$fallbacks)
        );
        unset($languageConfiguration['fallbackType']);
        $languageConfiguration['languageMode'] = $languageMode->value;
        $languageConfiguration['fallbacks'] = implode(',', $fallbackLanguageIds);
        return $languageConfiguration;
    }

    protected function getRawConfigurationForSiteWithRootPageId(int $rootPageId): array
    {
        $siteConfiguration = GeneralUtility::makeInstance(SiteConfiguration::class);
        try {
            $siteIdentifier = $this->siteFinder->getSiteByRootPageId($rootPageId)->getIdentifier();
        } catch (SiteNotFoundException $e) {
            // Invalid sites are not available as Site object, but can be edited to fix them
            $siteIdentifier = $siteConfiguration->getInvalidSiteByRootPageId($rootPageId)['identifier'] ?? throw $e;
        }
        // load config as it is stored on disk (without replacements)
        $siteTca = $this->siteTcaConfiguration->getTca();

        $configuration = $siteConfiguration->load($siteIdentifier);

        foreach ($configuration as $fieldName => $fieldValue) {
            if (is_array($fieldValue) && ($siteTca['site']['columns'][$fieldName]['config']['type'] ?? '') === 'select' && ($siteTca['site']['columns'][$fieldName]['config']['renderType'] ?? '') === 'selectMultipleSideBySide') {
                $configuration[$fieldName] = implode(',', $fieldValue);
            }
        }
        return $configuration;
    }
}
