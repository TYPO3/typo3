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

namespace TYPO3\CMS\Core\Site;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Configuration\Exception\SiteConfigurationWriteException;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Settings\SettingsDiff;
use TYPO3\CMS\Core\Settings\SettingsFactory;
use TYPO3\CMS\Core\Settings\SettingsInterface;
use TYPO3\CMS\Core\Settings\SettingsTypeRegistry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\Set\SetRegistry;

/**
 * @internal
 */
readonly class SiteSettingsService
{
    public function __construct(
        protected SiteWriter $siteWriter,
        #[Autowire(service: 'cache.core')]
        protected PhpFrontend $codeCache,
        protected SetRegistry $setRegistry,
        protected SiteSettingsFactory $siteSettingsFactory,
        protected SettingsFactory $settingsFactory,
        protected SettingsTypeRegistry $settingsTypeRegistry,
        protected SiteConfiguration $siteConfiguration,
    ) {}

    public function hasSettingsDefinitions(Site $site): bool
    {
        return count($this->getDefinitions($site)) > 0;
    }

    /**
     * Settings as shown in the backend. Placeholders like %env(...)% are not resolved,
     * use $site->getSettings() for the resolved settings at runtime.
     */
    public function getUncachedSettings(Site $site): SiteSettings
    {
        // create a fresh Settings instance instead of using
        // $site->getSettings() which may have been loaded from cache
        $localSettings = $this->loadUnresolvedLocalSettings($site);
        $settings = $this->siteSettingsFactory->composeSettings($localSettings, $site->getSets());
        $placeholderSettings = $this->getPlaceholderSettings($site, $localSettings);
        if ($placeholderSettings === []) {
            return $settings;
        }
        // Placeholders are not necessarily valid for their settings type (e.g. "%env(PORT)%" for an int
        // setting) and are dropped by composeSettings(), they are shown as written in settings.yaml instead
        return SiteSettings::create(new Settings([...$settings->getMap(), ...$placeholderSettings]));
    }

    public function getSetSettings(Site $site): SettingsInterface
    {
        return $this->siteSettingsFactory->createSettings($site->getSets());
    }

    public function getLocalSettings(Site $site): SiteSettings
    {
        $settings = $this->getUncachedSettings($site);
        $setSettings = $this->getSetSettings($site);
        $localSettings = [];
        foreach ($settings->getIdentifiers() as $key) {
            $value = $settings->get($key);
            if ($setSettings->has($key) && $value === $setSettings->get($key)) {
                continue;
            }
            $localSettings[$key] = $value;
        }
        return SiteSettings::create(new Settings($localSettings));
    }

    public function computeSettingsDiff(Site $site, SettingsInterface $newSettings, bool $minify = true): SettingsDiff
    {
        // Settings from sets only – setting values without site-local config/sites/*/settings.yaml applied
        $defaultSettings = $minify ? $this->siteSettingsFactory->createSettings($site->getSets(), null) : null;

        // Settings from config/sites/*/settings.yaml only (our persistence target)
        $localSettings = $this->loadUnresolvedLocalSettings($site);

        return SettingsDiff::create(
            $localSettings,
            $newSettings,
            $defaultSettings,
        );
    }

    /**
     * @throws SiteConfigurationWriteException when the settings file cannot be written
     *         or new placeholders would be introduced
     */
    public function writeSettings(Site $site, array $settings): void
    {
        $this->siteWriter->writeSettings($site->getIdentifier(), $settings, true);
        // SiteWriter currently does not invalidate the code cache, see #103804
        $this->codeCache->flush();
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function getDefinitions(Site $site): array
    {
        $sets = $this->setRegistry->getSets(...$site->getSets());
        $definitions = [];
        foreach ($sets as $set) {
            foreach ($set->settingsDefinitions as $settingDefinition) {
                $definitions[$settingDefinition->key] = $settingDefinition;
            }
        }
        return $definitions;
    }

    /**
     * Settings with a placeholder that can not be represented by their settings type, e.g.
     * "%env(PORT)%" for an int setting or for a setting with predefined options (enum).
     * They are read-only in the settings editor and stay untouched in settings.yaml.
     *
     * @return list<string>
     */
    public function getReadonlyPlaceholderSettingKeys(Site $site): array
    {
        $localSettings = $this->loadUnresolvedLocalSettings($site);
        $settings = $this->siteSettingsFactory->composeSettings($localSettings, $site->getSets());
        $definitions = $this->getDefinitions($site);
        $keys = [];
        foreach ($this->getPlaceholderSettings($site, $localSettings) as $key => $value) {
            if ($definitions[$key]->enum !== [] || $settings->get($key) !== $value) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    public function createSettingsFromFormData(Site $site, array $settingsMap): SettingsInterface
    {
        $definitions = $this->getDefinitions($site);
        foreach ($this->getReadonlyPlaceholderSettingKeys($site) as $key) {
            $definitions[$key] = new SettingDefinition(...[
                ...get_object_vars($definitions[$key]),
                'readonly' => true,
            ]);
        }
        return $this->settingsFactory->createSettingsFromFormData($settingsMap, $definitions);
    }

    /**
     * Settings from config/sites/<identifier>/settings.yaml, or inlined in config.yaml
     * as fallback, with imports processed but placeholders unresolved.
     */
    private function loadUnresolvedLocalSettings(Site $site): array
    {
        return $this->siteSettingsFactory->loadLocalSettings($site->getIdentifier(), false)
            ?? $this->siteConfiguration->load($site->getIdentifier())['settings']
            ?? [];
    }

    /**
     * @return array<string, mixed> unresolved values of defined settings that contain a placeholder
     */
    private function getPlaceholderSettings(Site $site, array $localSettings): array
    {
        $placeholderSettings = [];
        $settingsProvider = new SiteSettingsProvider($localSettings);
        foreach ($settingsProvider->getProvidedSettings($this->getDefinitions($site)) as $setting) {
            if ($setting->definition !== null && $this->containsPlaceholder($setting->value)) {
                $placeholderSettings[$setting->key] = $setting->value;
            }
        }
        return $placeholderSettings;
    }

    private function containsPlaceholder(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, $this->containsPlaceholder(...)) !== [];
        }
        return is_string($value) && preg_match('/' . YamlFileLoader::PATTERN_PARTS . '/', $value) === 1;
    }
}
