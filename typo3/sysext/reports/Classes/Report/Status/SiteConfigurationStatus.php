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

namespace TYPO3\CMS\Reports\Report\Status;

use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\LanguageMode;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Reports site languages that still use the deprecated option "fallbackType",
 * which is converted to "languageMode" when the site configuration is read, and
 * site languages in language mode "free" with fallbacks, which are not used,
 * and site languages whose labels are rendered in English because TYPO3 does
 * not list their locale.
 */
readonly class SiteConfigurationStatus implements StatusProviderInterface
{
    private const LABELS = 'reports.reports:';

    public function __construct(
        private SiteConfiguration $siteConfiguration,
        private Locales $locales,
    ) {}

    /**
     * @return Status[]
     */
    public function getStatus(): array
    {
        return [
            'siteLanguageFallbackType' => $this->getFallbackTypeStatus(),
            'siteLanguageFreeModeFallbacks' => $this->getFreeModeFallbacksStatus(),
            'siteLanguageLocale' => $this->getLocaleStatus(),
        ];
    }

    public function getLabel(): string
    {
        return 'configuration';
    }

    protected function getFallbackTypeStatus(): Status
    {
        $languageService = $this->getLanguageService();
        $items = [];
        $severity = ContextualFeedbackSeverity::OK;
        foreach ($this->getSiteLanguageConfigurations() as [$siteIdentifier, $languageConfiguration]) {
            $fallbackType = (string)($languageConfiguration['fallbackType'] ?? '');
            if ($fallbackType === '' || (string)($languageConfiguration['languageMode'] ?? '') !== '') {
                continue;
            }
            $fallbackLanguageIds = $this->getFallbackLanguageIds($languageConfiguration['fallbacks'] ?? []);
            [$languageMode, $convertedFallbackLanguageIds] = SiteLanguage::resolveLanguageMode('', $fallbackType, $fallbackLanguageIds);
            if ($convertedFallbackLanguageIds === $fallbackLanguageIds) {
                $change = $languageService->sL(self::LABELS . 'status_siteLanguageFallbackType_unchanged');
                if ($severity === ContextualFeedbackSeverity::OK) {
                    $severity = ContextualFeedbackSeverity::INFO;
                }
            } else {
                $change = $languageService->sL(self::LABELS . (in_array(LanguageMarker::DEFAULT_LANGUAGE, $convertedFallbackLanguageIds, true)
                    ? 'status_siteLanguageFallbackType_pagesRendered'
                    : 'status_siteLanguageFallbackType_pagesNotFound'));
                $severity = ContextualFeedbackSeverity::WARNING;
            }
            $items[] = sprintf(
                '<li><strong>%s</strong>, %s (%d): fallbackType "%s", fallbacks "%s" &rarr; languageMode "%s", fallbacks "%s". %s</li>',
                htmlspecialchars($siteIdentifier),
                htmlspecialchars((string)($languageConfiguration['title'] ?? '')),
                (int)($languageConfiguration['languageId'] ?? 0),
                htmlspecialchars($fallbackType),
                htmlspecialchars(implode(',', $fallbackLanguageIds)),
                htmlspecialchars($languageMode->value),
                htmlspecialchars(implode(',', $convertedFallbackLanguageIds)),
                htmlspecialchars($change)
            );
        }
        $title = $languageService->sL(self::LABELS . 'status_siteLanguageFallbackType');
        if ($items === []) {
            return new Status($title, $languageService->sL(self::LABELS . 'status_ok'));
        }
        return new Status(
            $title,
            sprintf($languageService->sL(self::LABELS . 'status_siteLanguageFallbackType_count'), count($items)),
            '<p>' . htmlspecialchars($languageService->sL(self::LABELS . 'status_siteLanguageFallbackType_message')) . '</p><ul>' . implode('', $items) . '</ul>',
            $severity
        );
    }

    protected function getFreeModeFallbacksStatus(): Status
    {
        $languageService = $this->getLanguageService();
        $items = [];
        foreach ($this->getSiteLanguageConfigurations() as [$siteIdentifier, $languageConfiguration]) {
            $fallbackLanguageIds = $this->getFallbackLanguageIds($languageConfiguration['fallbacks'] ?? []);
            if ((string)($languageConfiguration['languageMode'] ?? '') !== LanguageMode::Free->value || $fallbackLanguageIds === []) {
                continue;
            }
            $items[] = sprintf(
                '<li><strong>%s</strong>, %s (%d): fallbacks "%s"</li>',
                htmlspecialchars($siteIdentifier),
                htmlspecialchars((string)($languageConfiguration['title'] ?? '')),
                (int)($languageConfiguration['languageId'] ?? 0),
                htmlspecialchars(implode(',', $fallbackLanguageIds))
            );
        }
        $title = $languageService->sL(self::LABELS . 'status_siteLanguageFreeModeFallbacks');
        if ($items === []) {
            return new Status($title, $languageService->sL(self::LABELS . 'status_ok'));
        }
        return new Status(
            $title,
            sprintf($languageService->sL(self::LABELS . 'status_siteLanguageFreeModeFallbacks_count'), count($items)),
            '<p>' . htmlspecialchars($languageService->sL(self::LABELS . 'status_siteLanguageFreeModeFallbacks_message')) . '</p><ul>' . implode('', $items) . '</ul>',
            ContextualFeedbackSeverity::INFO
        );
    }

    /**
     * Resolves the locale of each site language the way the frontend does when
     * it sets up the labels of a page, and reports the ones that fall back to English.
     */
    protected function getLocaleStatus(): Status
    {
        $languageService = $this->getLanguageService();
        $items = [];
        foreach ($this->getSiteLanguageConfigurations(true) as [$siteIdentifier, $languageConfiguration]) {
            $localeKey = (string)($languageConfiguration['typo3Language'] ?? '');
            if ($localeKey === '') {
                $localeKey = (string)new Locale((string)($languageConfiguration['locale'] ?? ''));
            }
            if ($this->locales->isValidLanguageKey($localeKey)) {
                continue;
            }
            $items[] = sprintf(
                '<li><strong>%s</strong>, %s (%d): locale "%s"</li>',
                htmlspecialchars($siteIdentifier),
                htmlspecialchars((string)($languageConfiguration['title'] ?? '')),
                (int)($languageConfiguration['languageId'] ?? 0),
                htmlspecialchars((string)($languageConfiguration['locale'] ?? ''))
            );
        }
        $title = $languageService->sL(self::LABELS . 'status_siteLanguageLocale');
        if ($items === []) {
            return new Status($title, $languageService->sL(self::LABELS . 'status_ok'));
        }
        return new Status(
            $title,
            sprintf($languageService->sL(self::LABELS . 'status_siteLanguageLocale_count'), count($items)),
            '<p>' . htmlspecialchars($languageService->sL(self::LABELS . 'status_siteLanguageLocale_message')) . '</p><ul>' . implode('', $items) . '</ul>',
            ContextualFeedbackSeverity::WARNING
        );
    }

    /**
     * Returns the configurations of all site languages, by default without the default language.
     *
     * @return iterable<array{0: string, 1: array}>
     */
    protected function getSiteLanguageConfigurations(bool $includeDefaultLanguage = false): iterable
    {
        foreach (array_keys($this->siteConfiguration->getAllSiteConfigurationPaths()) as $siteIdentifier) {
            $siteIdentifier = (string)$siteIdentifier;
            try {
                $configuration = $this->siteConfiguration->load($siteIdentifier);
            } catch (\Throwable) {
                // Invalid site configurations are reported elsewhere
                continue;
            }
            foreach ($configuration['languages'] ?? [] as $languageConfiguration) {
                if ($includeDefaultLanguage || (int)($languageConfiguration['languageId'] ?? 0) > LanguageMarker::DEFAULT_LANGUAGE) {
                    yield [$siteIdentifier, $languageConfiguration];
                }
            }
        }
    }

    /**
     * @return int[]
     */
    protected function getFallbackLanguageIds(mixed $fallbacks): array
    {
        if (is_string($fallbacks)) {
            $fallbacks = $fallbacks === '' ? [] : explode(',', $fallbacks);
        } elseif (is_scalar($fallbacks)) {
            $fallbacks = [$fallbacks];
        }
        return array_values(array_map(intval(...), (array)$fallbacks));
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
