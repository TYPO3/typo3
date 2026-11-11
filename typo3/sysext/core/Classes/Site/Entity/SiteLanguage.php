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

namespace TYPO3\CMS\Core\Site\Entity;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Site\LanguageMode;

/**
 * Entity representing a site_language configuration of a site object.
 */
class SiteLanguage
{
    /**
     * The language id.
     *
     * @var int
     */
    protected $languageId;

    /**
     * Locale, like 'de-CH' or 'en-GB'
     */
    protected Locale $locale;

    /**
     * The Base URL for this language
     *
     * @var UriInterface
     */
    protected $base;

    /**
     * Label to be used within TYPO3 to identify the language
     * @var string
     */
    protected $title = 'Default';

    /**
     * Label to be used within language menus
     * @var string
     */
    protected $navigationTitle = '';

    /**
     * Localized title of the site to be used in title tag.
     * @var string
     */
    protected $websiteTitle = '';

    /**
     * The flag key (like "gb" or "fr") used to be used in TYPO3's Backend.
     * @var string
     */
    protected $flagIdentifier = '';

    /**
     * Language tag for this language defined by RFC 1766 / 3066 for "hreflang" attribute
     *
     * @var string
     */
    protected $hreflang = '';

    /**
     * Prefix for TYPO3's language files. If empty, this
     * is fetched from $locale
     *
     * @var string
     */
    protected $typo3Language = '';

    protected LanguageMode $languageMode = LanguageMode::Overlays;

    /**
     * @var int[]
     */
    protected $fallbackLanguageIds = [];

    /**
     * @var bool
     */
    protected $enabled = true;

    /**
     * Additional parameters configured for this site language
     * @var array
     */
    protected $configuration = [];

    /**
     * SiteLanguage constructor.
     */
    public function __construct(int $languageId, string $locale, UriInterface $base, array $configuration)
    {
        $this->languageId = $languageId;
        $this->locale = new Locale($locale);
        $this->base = $base;
        $this->configuration = $configuration;

        if (!empty($configuration['title'])) {
            $this->title = $configuration['title'];
        }
        if (!empty($configuration['navigationTitle'])) {
            $this->navigationTitle = $configuration['navigationTitle'];
        }
        if (!empty($configuration['websiteTitle'])) {
            $this->websiteTitle = $configuration['websiteTitle'];
        }
        if (!empty($configuration['flag'])) {
            $this->flagIdentifier = $configuration['flag'];
        }
        if (!empty($configuration['typo3Language'])) {
            $this->typo3Language = $configuration['typo3Language'];
        }
        if (!empty($configuration['hreflang'])) {
            $this->hreflang = $configuration['hreflang'];
        }
        if (isset($configuration['fallbacks'])) {
            $fallbackLanguageIds = $configuration['fallbacks'];

            // It is important to distinct between "0" and "" so, empty() should not be used here
            if (is_string($fallbackLanguageIds)) {
                if ($fallbackLanguageIds !== '') {
                    $fallbackLanguageIds = explode(',', $fallbackLanguageIds);
                } else {
                    $fallbackLanguageIds = [];
                }
            } elseif (is_scalar($fallbackLanguageIds)) {
                $fallbackLanguageIds = [$fallbackLanguageIds];
            }
            $this->fallbackLanguageIds = array_map(intval(...), $fallbackLanguageIds);
        }
        $languageMode = (string)($configuration['languageMode'] ?? '');
        $fallbackType = (string)($configuration['fallbackType'] ?? '');
        if ($languageMode === '' && $fallbackType !== '' && $languageId > LanguageMarker::DEFAULT_LANGUAGE) {
            trigger_error(
                'The site language option "fallbackType" of language ' . $languageId . ' is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use "languageMode" instead.',
                E_USER_DEPRECATED
            );
        }
        [$this->languageMode, $this->fallbackLanguageIds] = self::resolveLanguageMode($languageMode, $fallbackType, $this->fallbackLanguageIds);
        if (isset($configuration['enabled'])) {
            $this->enabled = (bool)$configuration['enabled'];
        }
    }

    /**
     * Resolves the language mode and the fallback chain of a site language. If "languageMode" is
     * configured, the fallback chain is used as configured, but only in "overlays" mode. Otherwise,
     * the deprecated "fallbackType" is converted, and the fallback chain is adapted so that translated
     * pages are rendered as before: "strict" never fell back to records of the default language,
     * "fallback" always did.
     *
     * @param int[] $fallbackLanguageIds
     * @return array{0: LanguageMode, 1: int[]}
     * @internal
     */
    public static function resolveLanguageMode(string $languageMode, string $fallbackType, array $fallbackLanguageIds): array
    {
        $fallbackLanguageIds = array_values($fallbackLanguageIds);
        if ($languageMode !== '') {
            $resolvedLanguageMode = LanguageMode::tryFrom($languageMode) ?? LanguageMode::Overlays;
            return [$resolvedLanguageMode, $resolvedLanguageMode === LanguageMode::Overlays ? $fallbackLanguageIds : []];
        }
        return match ($fallbackType) {
            'strict' => [LanguageMode::Overlays, array_values(array_filter($fallbackLanguageIds, static fn(int $languageId): bool => $languageId !== LanguageMarker::DEFAULT_LANGUAGE))],
            'fallback' => [LanguageMode::Overlays, in_array(LanguageMarker::DEFAULT_LANGUAGE, $fallbackLanguageIds, true) ? $fallbackLanguageIds : [...$fallbackLanguageIds, LanguageMarker::DEFAULT_LANGUAGE]],
            'free' => [LanguageMode::Free, []],
            default => [LanguageMode::Overlays, $fallbackLanguageIds],
        };
    }

    /**
     * Returns the SiteLanguage in an array representation for e.g. the usage
     * in TypoScript.
     */
    public function toArray(): array
    {
        return array_merge($this->configuration, [
            'languageId' => $this->getLanguageId(),
            // kept for backwards-compat for the time being, might change to BGP-47 format
            'locale' => $this->getLocale()->posixFormatted(),
            'base' => (string)$this->getBase(),
            'title' => $this->getTitle(),
            'websiteTitle' => $this->getWebsiteTitle(),
            'navigationTitle' => $this->getNavigationTitle(),
            'hreflang' => $this->hreflang ?: $this->locale->getName(),
            'typo3Language' => $this->getTypo3Language(),
            'flagIdentifier' => $this->getFlagIdentifier(),
            'languageMode' => $this->languageMode->value,
            // @deprecated since v15, will be removed in v16
            'fallbackType' => $this->getLegacyFallbackType(),
            'enabled' => $this->enabled(),
            'fallbackLanguageIds' => $this->getFallbackLanguageIds(),
        ]);
    }

    public function getConfiguration(): array
    {
        return $this->toArray();
    }

    public function getLanguageId(): int
    {
        return $this->languageId;
    }

    public function getLocale(): Locale
    {
        return $this->locale;
    }

    public function getBase(): UriInterface
    {
        return $this->base;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getNavigationTitle(): string
    {
        return $this->navigationTitle ?: $this->title;
    }

    public function getWebsiteTitle(): string
    {
        return $this->websiteTitle;
    }

    public function getFlagIdentifier(): string
    {
        return $this->flagIdentifier;
    }

    /**
     * Returns the XLF label language key.
     * For locales like "en-US", this method returns "en_US" which can then be used
     * for XLF file prefixes properly.
     */
    public function getTypo3Language(): string
    {
        if ($this->typo3Language !== '') {
            return $this->typo3Language;
        }
        $typo3Language = $this->locale->getLanguageCode();
        if ($this->locale->getCountryCode()) {
            $typo3Language .= '_' . $this->locale->getCountryCode();
        }
        return $typo3Language;
    }

    /**
     * @internal
     */
    public function hasCustomTypo3Language(): bool
    {
        return $this->typo3Language !== '';
    }

    /**
     * Returns the RFC 1766 / 3066 language tag for hreflang tags
     */
    public function getHreflang(bool $fetchCustomSetting = false): string
    {
        // Ensure to check if a custom attribute is set
        if ($fetchCustomSetting) {
            return $this->hreflang;
        }
        return $this->hreflang ?: $this->locale->getName();
    }

    /**
     * Returns true if the language is available in frontend usage
     */
    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Helper so fluid can work with this as well.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getLanguageMode(): LanguageMode
    {
        return $this->languageMode;
    }

    /**
     * @deprecated since v15, will be removed in v16. Use getLanguageMode() and getFallbackLanguageIds() instead.
     */
    public function getFallbackType(): string
    {
        trigger_error(
            'SiteLanguage->getFallbackType() is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use getLanguageMode() and getFallbackLanguageIds() instead.',
            E_USER_DEPRECATED
        );
        return $this->getLegacyFallbackType();
    }

    /**
     * The former fallback type that matches the language mode and the fallback chain best
     */
    private function getLegacyFallbackType(): string
    {
        if ($this->languageMode === LanguageMode::Free) {
            return 'free';
        }
        return in_array(LanguageMarker::DEFAULT_LANGUAGE, $this->fallbackLanguageIds, true) ? 'fallback' : 'strict';
    }

    /**
     * @return int[]
     */
    public function getFallbackLanguageIds(): array
    {
        return $this->fallbackLanguageIds;
    }
}
