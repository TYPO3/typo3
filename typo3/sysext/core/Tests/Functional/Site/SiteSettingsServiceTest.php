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

namespace TYPO3\CMS\Core\Tests\Functional\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\Exception\SiteConfigurationWriteException;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Covers the save cycle of the backend site settings editor
 * (SiteSettingsController::editAction() / saveAction()) with
 * respect to YAML placeholders in config/sites/<site>/settings.yaml.
 */
final class SiteSettingsServiceTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_site_settings',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SITE_SETTINGS_PLACEHOLDER_TEST=resolved-secret');
        $this->writeSiteConfiguration();
    }

    protected function tearDown(): void
    {
        putenv('SITE_SETTINGS_PLACEHOLDER_TEST');
        parent::tearDown();
    }

    #[Test]
    public function settingsEditorDoesNotRevealResolvedValueOfExistingPlaceholder(): void
    {
        $this->writeSettingsFile("placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n");
        $siteSettingsService = $this->get(SiteSettingsService::class);
        $site = $this->getSite();

        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $siteSettingsService->getUncachedSettings($site)->get('placeholder.string'));
        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $siteSettingsService->getLocalSettings($site)->get('placeholder.string'));
        self::assertSame([], $siteSettingsService->getReadonlyPlaceholderSettingKeys($site));
        // runtime settings are still resolved
        self::assertSame('resolved-secret', $site->getSettings()->get('placeholder.string'));
    }

    #[Test]
    public function settingsEditorDoesNotRevealResolvedValueOfPlaceholderInlinedInSiteConfiguration(): void
    {
        $this->writeSiteConfiguration(['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']);

        $editorValue = $this->get(SiteSettingsService::class)->getUncachedSettings($this->getSite())->get('placeholder.string');

        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $editorValue);
    }

    #[Test]
    public function placeholderInSettingsOfSetIsNeverResolved(): void
    {
        $siteSettingsService = $this->get(SiteSettingsService::class);
        $site = $this->getSite();

        // see YamlSetDefinitionProvider, sets must not depend on environment variables
        // Note: Do not confuse this with "Site Settings" -> "Site Set Settings" are the settings.yaml files inside a set, "Site Settings" is the one next to "config/sites/xxx/config.yaml".
        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $site->getSettings()->get('placeholder.fromSet'));
        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $siteSettingsService->getSetSettings($site)->get('placeholder.fromSet'));
        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $siteSettingsService->getUncachedSettings($site)->get('placeholder.fromSet'));
        self::assertSame([], $siteSettingsService->getReadonlyPlaceholderSettingKeys($site));

        // Resubmitting the default of the set is neither denied nor persisted
        self::assertTrue($this->saveFormData(['placeholder.fromSet' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']));
        self::assertFileDoesNotExist($this->getSettingsFileName());
    }

    #[Test]
    public function resubmittingUnchangedSettingsKeepsExistingPlaceholder(): void
    {
        $this->writeSettingsFile("placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n");

        // editAction(): the form is pre-filled with the value the editor receives
        $editorValue = $this->get(SiteSettingsService::class)->getUncachedSettings($this->getSite())->get('placeholder.string');
        // saveAction(): the user saves without touching the field
        self::assertTrue($this->saveFormData(['placeholder.string' => $editorValue]));

        self::assertStringContainsString('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $this->readSettingsFile());
        self::assertStringNotContainsString('resolved-secret', $this->readSettingsFile());
    }

    #[Test]
    public function savingAnotherSettingKeepsExistingPlaceholder(): void
    {
        $this->writeSettingsFile(
            "placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n"
            . "unrelated:\n  legacy: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n"
        );

        // A setting that is not rendered in the editor (no definition) is
        // carried over from settings.yaml by SettingsDiff::create()
        self::assertTrue($this->saveFormData(['placeholder.other' => 'changed']));

        self::assertSame(2, substr_count($this->readSettingsFile(), '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'));
        self::assertStringContainsString('changed', $this->readSettingsFile());
        self::assertStringNotContainsString('resolved-secret', $this->readSettingsFile());
    }

    #[Test]
    public function savingKeepsPlaceholderOfLegacySettingsTree(): void
    {
        $this->writeSettingsFile("placeholder:\n  string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n");
        $editorValue = $this->get(SiteSettingsService::class)->getUncachedSettings($this->getSite())->get('placeholder.string');

        // The tree is converted to a dotted key, which must not count as introducing a placeholder
        self::assertTrue($this->saveFormData(['placeholder.string' => $editorValue, 'placeholder.other' => 'changed']));

        self::assertStringContainsString("placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'", $this->readSettingsFile());
        self::assertStringNotContainsString('resolved-secret', $this->readSettingsFile());
    }

    #[Test]
    public function savingCreatesSettingsFileWithUnresolvedPlaceholderInlinedInSiteConfiguration(): void
    {
        $this->writeSiteConfiguration(['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']);

        self::assertTrue($this->saveFormData(['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', 'placeholder.other' => 'changed']));

        self::assertStringContainsString('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $this->readSettingsFile());
        self::assertStringNotContainsString('resolved-secret', $this->readSettingsFile());
    }

    #[Test]
    public function savingSettingsKeepsImportsOfSettingsFile(): void
    {
        file_put_contents(
            $this->instancePath . '/typo3conf/sites/settings-site/imported.yaml',
            "placeholder.other: 'from-import'\n"
        );
        $this->writeSettingsFile("imports:\n  - { resource: 'imported.yaml' }\nplaceholder.string: 'local'\n");

        self::assertTrue($this->saveFormData(['placeholder.string' => 'changed', 'placeholder.other' => 'from-import']));

        self::assertStringContainsString('imported.yaml', $this->readSettingsFile());
        self::assertStringContainsString('changed', $this->readSettingsFile());
        self::assertStringNotContainsString('from-import', $this->readSettingsFile());
    }

    public static function introducingPlaceholderViaSettingsEditorIsDeniedDataProvider(): \Generator
    {
        yield 'env placeholder' => [['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']];
        yield 'env placeholder within value' => [['placeholder.string' => 'prefix-%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']];
        yield 'reference placeholder' => [['placeholder.string' => '%placeholder.other%']];
        yield 'env placeholder in list' => [['placeholder.list' => ['a', '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']]];
        yield 'existing placeholder copied to other setting' => [['placeholder.other' => '%env(SITE_SETTINGS_PLACEHOLDER_ORIGINAL)%']];
        yield 'existing placeholder replaced' => [['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']];
    }

    #[Test]
    #[DataProvider('introducingPlaceholderViaSettingsEditorIsDeniedDataProvider')]
    public function introducingPlaceholderViaSettingsEditorIsDenied(array $formData): void
    {
        $settingsFileContents = "placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_ORIGINAL)%'\n";
        $this->writeSettingsFile($settingsFileContents);

        // Same protection as for config.yaml in SiteConfigurationController::saveAction(),
        // see SiteWriter::protectPlaceholders()
        self::assertFalse($this->saveFormData($formData));

        self::assertSame($settingsFileContents, $this->readSettingsFile());
    }

    #[Test]
    public function introducingPlaceholderWithoutSettingsFileIsDenied(): void
    {
        self::assertFalse($this->saveFormData(['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%']));

        self::assertFileDoesNotExist($this->getSettingsFileName());
    }

    #[Test]
    public function modifyingValueAroundExistingPlaceholderIsAllowed(): void
    {
        $this->writeSettingsFile("placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n");

        self::assertTrue($this->saveFormData(['placeholder.string' => 'https://%env(SITE_SETTINGS_PLACEHOLDER_TEST)%/']));

        self::assertStringContainsString("placeholder.string: 'https://%env(SITE_SETTINGS_PLACEHOLDER_TEST)%/'", $this->readSettingsFile());
    }

    #[Test]
    public function replacingExistingPlaceholderWithPlainValueIsAllowed(): void
    {
        $this->writeSettingsFile("placeholder.string: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n");

        self::assertTrue($this->saveFormData(['placeholder.string' => 'plain']));

        self::assertSame("placeholder.string: plain\n", $this->readSettingsFile());
    }

    #[Test]
    public function placeholderNotRepresentableBySettingsTypeIsReadonlyAndKept(): void
    {
        putenv('SITE_SETTINGS_PLACEHOLDER_TEST=42');
        $settingsFileContents = "placeholder.int: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n"
            . "placeholder.enum: '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'\n";
        $this->writeSettingsFile($settingsFileContents);
        $siteSettingsService = $this->get(SiteSettingsService::class);
        $site = $this->getSite();

        self::assertSame(['placeholder.int', 'placeholder.enum'], $siteSettingsService->getReadonlyPlaceholderSettingKeys($site));
        self::assertSame('%env(SITE_SETTINGS_PLACEHOLDER_TEST)%', $siteSettingsService->getUncachedSettings($site)->get('placeholder.int'));
        self::assertSame(42, $site->getSettings()->get('placeholder.int'));

        // Submitted values of read-only settings are ignored, otherwise the
        // invalid int value would be reset to its default and removed
        self::assertTrue($this->saveFormData([
            'placeholder.int' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%',
            'placeholder.enum' => 'b',
        ]));

        self::assertSame($settingsFileContents, $this->readSettingsFile());
    }

    /**
     * Mirrors SiteSettingsController::saveAction()
     */
    private function saveFormData(array $formData): bool
    {
        $siteSettingsService = $this->get(SiteSettingsService::class);
        $site = $this->getSite();
        $newSettings = $siteSettingsService->createSettingsFromFormData($site, $formData);
        $settingsDiff = $siteSettingsService->computeSettingsDiff($site, $newSettings);
        try {
            $siteSettingsService->writeSettings($site, $settingsDiff->asArray());
        } catch (SiteConfigurationWriteException) {
            return false;
        }
        return true;
    }

    private function writeSiteConfiguration(array $inlineSettings = []): void
    {
        $this->get(SiteWriter::class)->write('settings-site', array_filter([
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'dependencies' => ['typo3tests/site-settings-placeholders'],
            'settings' => $inlineSettings,
        ]));
    }

    private function getSite(): Site
    {
        return $this->get(SiteFinder::class)->getSiteByIdentifier('settings-site');
    }

    private function writeSettingsFile(string $contents): void
    {
        file_put_contents($this->getSettingsFileName(), $contents);
    }

    private function readSettingsFile(): string
    {
        return (string)file_get_contents($this->getSettingsFileName());
    }

    private function getSettingsFileName(): string
    {
        return $this->instancePath . '/typo3conf/sites/settings-site/settings.yaml';
    }
}
