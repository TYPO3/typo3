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

namespace TYPO3\CMS\Reports\Tests\Unit\Report\Status;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Report\Status\SiteConfigurationStatus;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteConfigurationStatusTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceStub->method('sL')->willReturnArgument(0);
        $GLOBALS['LANG'] = $languageServiceStub;
    }

    #[Test]
    public function siteLanguagesWithLanguageModeOrWithoutFallbackTypeAreOk(): void
    {
        $status = $this->getFallbackTypeStatus([
            'main' => [
                ['languageId' => 0, 'title' => 'English', 'fallbackType' => 'strict', 'fallbacks' => '0'],
                ['languageId' => 1, 'title' => 'Deutsch', 'languageMode' => 'overlays', 'fallbackType' => 'strict', 'fallbacks' => '0'],
                ['languageId' => 2, 'title' => 'Dansk', 'languageMode' => 'free'],
                ['languageId' => 3, 'title' => 'Polski'],
            ],
        ]);

        self::assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity());
        self::assertSame('', $status->getMessage());
    }

    #[Test]
    public function siteLanguagesWithFormerFallbackTypesWithoutVisibleChangeAreReportedAsInfo(): void
    {
        $status = $this->getFallbackTypeStatus([
            'main' => [
                ['languageId' => 0, 'title' => 'English'],
                ['languageId' => 1, 'title' => 'Deutsch', 'fallbackType' => 'strict', 'fallbacks' => ''],
                ['languageId' => 2, 'title' => 'Dansk', 'fallbackType' => 'fallback', 'fallbacks' => '1,0'],
            ],
        ]);

        self::assertSame(ContextualFeedbackSeverity::INFO, $status->getSeverity());
        self::assertStringContainsString('main', $status->getMessage());
        self::assertStringContainsString('Deutsch', $status->getMessage());
        self::assertStringContainsString('Dansk', $status->getMessage());
        self::assertStringContainsString('status_siteLanguageFallbackType_unchanged', $status->getMessage());
    }

    #[Test]
    public function siteLanguagesWithFormerFallbackTypesWithVisibleChangeAreReportedAsWarning(): void
    {
        $status = $this->getFallbackTypeStatus([
            'main' => [
                ['languageId' => 0, 'title' => 'English'],
                ['languageId' => 1, 'title' => 'Deutsch', 'fallbackType' => 'fallback', 'fallbacks' => ''],
            ],
            'other' => [
                ['languageId' => 0, 'title' => 'English'],
                ['languageId' => 1, 'title' => 'Français', 'fallbackType' => 'strict', 'fallbacks' => [0]],
                ['languageId' => 2, 'title' => 'Polski', 'fallbackType' => 'free', 'fallbacks' => '1'],
            ],
        ]);

        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->getSeverity());
        self::assertStringContainsString('Deutsch', $status->getMessage());
        self::assertStringContainsString('status_siteLanguageFallbackType_pagesRendered', $status->getMessage());
        self::assertStringContainsString('Français', $status->getMessage());
        self::assertStringContainsString('status_siteLanguageFallbackType_pagesNotFound', $status->getMessage());
        self::assertStringContainsString('Polski (2): fallbackType "free", fallbacks "1" &rarr; languageMode "free", fallbacks ""', $status->getMessage());
    }

    #[Test]
    public function siteNamesAndLanguageTitlesAreEscaped(): void
    {
        $status = $this->getFallbackTypeStatus([
            'main' => [
                ['languageId' => 1, 'title' => '<b>Deutsch</b>', 'fallbackType' => 'strict', 'fallbacks' => ''],
            ],
        ]);

        self::assertStringContainsString('&lt;b&gt;Deutsch&lt;/b&gt;', $status->getMessage());
        self::assertStringNotContainsString('<b>Deutsch</b>', $status->getMessage());
    }

    #[Test]
    public function siteLanguagesInFreeModeWithoutFallbacksAreOk(): void
    {
        $status = $this->getStatus([
            'main' => [
                ['languageId' => 0, 'title' => 'English', 'languageMode' => 'free', 'fallbacks' => '1'],
                ['languageId' => 1, 'title' => 'Deutsch', 'languageMode' => 'free', 'fallbacks' => ''],
                ['languageId' => 2, 'title' => 'Dansk', 'languageMode' => 'overlays', 'fallbacks' => '1,0'],
                ['languageId' => 3, 'title' => 'Polski', 'fallbackType' => 'free', 'fallbacks' => '1'],
            ],
        ], 'siteLanguageFreeModeFallbacks');

        self::assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity());
        self::assertSame('', $status->getMessage());
    }

    #[Test]
    public function siteLanguagesInFreeModeWithFallbacksAreReportedAsInfo(): void
    {
        $status = $this->getStatus([
            'main' => [
                ['languageId' => 0, 'title' => 'English'],
                ['languageId' => 1, 'title' => '<b>Deutsch</b>', 'languageMode' => 'free', 'fallbacks' => '2,0'],
                ['languageId' => 2, 'title' => 'Dansk', 'languageMode' => 'free', 'fallbacks' => [0]],
            ],
        ], 'siteLanguageFreeModeFallbacks');

        self::assertSame(ContextualFeedbackSeverity::INFO, $status->getSeverity());
        self::assertStringContainsString('main</strong>, &lt;b&gt;Deutsch&lt;/b&gt; (1): fallbacks "2,0"', $status->getMessage());
        self::assertStringContainsString('main</strong>, Dansk (2): fallbacks "0"', $status->getMessage());
    }

    /**
     * @param array<string, list<array>> $languagesPerSite
     */
    private function getFallbackTypeStatus(array $languagesPerSite): \TYPO3\CMS\Reports\Status
    {
        return $this->getStatus($languagesPerSite, 'siteLanguageFallbackType');
    }

    /**
     * @param array<string, list<array>> $languagesPerSite
     */
    private function getStatus(array $languagesPerSite, string $statusKey): \TYPO3\CMS\Reports\Status
    {
        $siteConfigurationStub = self::createStub(SiteConfiguration::class);
        $siteConfigurationStub->method('getAllSiteConfigurationPaths')->willReturn(
            array_map(static fn(string $identifier): string => '/config/sites/' . $identifier, array_combine(array_keys($languagesPerSite), array_keys($languagesPerSite)))
        );
        $siteConfigurationStub->method('load')->willReturnCallback(
            static fn(string $identifier): array => ['rootPageId' => 1, 'languages' => $languagesPerSite[$identifier] ?? []]
        );
        $statuses = new SiteConfigurationStatus($siteConfigurationStub, new Locales())->getStatus();
        self::assertArrayHasKey($statusKey, $statuses);
        return $statuses[$statusKey];
    }
}
