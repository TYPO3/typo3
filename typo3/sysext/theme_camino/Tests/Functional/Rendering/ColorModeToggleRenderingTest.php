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

namespace TYPO3\ThemeCamino\Tests\Functional\Rendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ColorModeToggleRenderingTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['theme_camino'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCsvDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->setUpFrontendRootPage(
            1,
            [
                'EXT:theme_camino/Configuration/Sets/camino/setup.typoscript',
                'EXT:theme_camino/Tests/Functional/Fixtures/TypoScript/LanguageNavigationRendering.typoscript',
            ]
        );
    }

    #[Test]
    public function toggleIsNotRenderedByDefault(): void
    {
        $content = $this->renderPageWithSiteSettings([]);

        self::assertStringNotContainsString('color-mode-toggle', $content);
        self::assertStringNotContainsString('color-mode.js', $content);
    }

    #[Test]
    public function toggleIsNotRenderedForTypeNone(): void
    {
        $content = $this->renderPageWithSiteSettings(['camino' => ['darkLightToggle' => ['type' => 'none']]]);

        self::assertStringNotContainsString('color-mode-toggle', $content);
        self::assertStringNotContainsString('color-mode.js', $content);
    }

    public static function toggleIsRenderedForTypeDataProvider(): iterable
    {
        yield 'one button, two options' => [
            'type' => 'OneButtonTwoOptions',
            'expectedModes' => ['light', 'dark'],
            'expectedButtons' => 1,
            'buttonPerMode' => false,
        ];
        yield 'one button, three options' => [
            'type' => 'OneButtonThreeOptions',
            'expectedModes' => ['light', 'system', 'dark'],
            'expectedButtons' => 1,
            'buttonPerMode' => false,
        ];
        yield 'two buttons' => [
            'type' => 'TwoButtons',
            'expectedModes' => ['light', 'dark'],
            'expectedButtons' => 2,
            'buttonPerMode' => true,
        ];
        yield 'three buttons' => [
            'type' => 'ThreeButtons',
            'expectedModes' => ['light', 'system', 'dark'],
            'expectedButtons' => 3,
            'buttonPerMode' => true,
        ];
    }

    #[DataProvider('toggleIsRenderedForTypeDataProvider')]
    #[Test]
    public function toggleIsRenderedForType(string $type, array $expectedModes, int $expectedButtons, bool $buttonPerMode): void
    {
        $content = $this->renderPageWithSiteSettings(['camino' => ['darkLightToggle' => ['type' => $type]]]);

        [$head, $body] = explode('</head>', $content, 2);
        self::assertMatchesRegularExpression(
            '#<script(?=[^>]*src="[^"]*/JavaScript/color-mode\.js[^"]*")(?=[^>]*data-modes="' . implode(',', $expectedModes) . '")[^>]*>#',
            $head
        );
        self::assertMatchesRegularExpression(
            '#<div(?=[^>]*class="color-mode-toggle JS_color-mode-toggle")(?=[^>]*role="group")(?=[^>]*aria-label="Appearance")(?=[^>]*\bhidden\b)[^>]*>#',
            $body
        );
        self::assertSame($expectedButtons, substr_count($body, 'class="color-mode-toggle__button JS_color-mode-button"'));
        foreach (['light', 'system', 'dark'] as $mode) {
            $isExpected = in_array($mode, $expectedModes, true);
            self::assertSame(
                $isExpected && $buttonPerMode,
                str_contains($body, 'data-color-mode="' . $mode . '"'),
                'Button for mode "' . $mode . '"'
            );
            self::assertSame(
                $isExpected && !$buttonPerMode,
                str_contains($body, 'color-mode-toggle__state--' . $mode . '"'),
                'State of the single button for mode "' . $mode . '"'
            );
            self::assertSame($isExpected, str_contains($body, 'icon icon--' . ['light' => 'sun', 'system' => 'circle-half', 'dark' => 'moon'][$mode]));
        }
        self::assertSame($expectedModes === ['light', 'dark'] ? 0 : 1, substr_count($body, 'System mode</span>'));
        self::assertSame(1, substr_count($body, 'Light mode</span>'));
        self::assertSame(1, substr_count($body, 'Dark mode</span>'));
    }

    private function renderPageWithSiteSettings(array $settings): string
    {
        $this->writeSiteConfiguration(
            'camino',
            array_replace_recursive(
                $this->buildSiteConfiguration(1, 'https://camino.example/'),
                ['settings' => $settings]
            ),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
        $this->get(CacheManager::class)->flushCaches();
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://camino.example/')->withPageId(1)
        );
        return (string)$response->getBody();
    }
}
