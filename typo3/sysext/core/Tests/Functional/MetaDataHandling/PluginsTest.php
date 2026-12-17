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

namespace TYPO3\CMS\Core\Tests\Functional\MetaDataHandling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\AbstractTestCase;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Functional test for the DataHandler
 */
final class PluginsTest extends AbstractTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_meta',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenarios/pages_with_plugins_seo_meta.csv');

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
    }

    public static function ensurePageSetupIsOkDataProvider(): array
    {
        return [
            'page:uid:1' => ['http://localhost/', 1, false],
            'page:uid:2' => ['http://localhost/page-with-user-plugins', 2, true],
            'page:uid:3' => ['http://localhost/page-with-user-int-plugins', 3, true],
            'page:uid:4' => ['http://localhost/page-with-user-int-and-user-plugins', 4, true],
            'page:uid:5' => ['http://localhost/page-with-user-and-user-int-plugins', 5, true],
        ];
    }

    #[DataProvider('ensurePageSetupIsOkDataProvider')]
    #[Test]
    public function ensurePageSetupIsOk(string $url, int $pageId, bool $expectPluginOutput): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:core/Tests/Functional/Fixtures/Extensions/test_meta/Configuration/TypoScript/page' . $pageId . '.typoscript']);
        $response = $this->executeFrontendSubRequest(
            new InternalRequest($url)
        );
        $body = (string)$response->getBody();
        self::assertStringContainsString('<h1>MetaData-Test</h1>', $body);
        if ($expectPluginOutput) {
            self::assertStringContainsString('TYPO3Tests\TestMeta\Controller::setMetaData', $body);
        } else {
            self::assertStringNotContainsString('TYPO3Tests\TestMeta\Controller::setMetaData', $body);
        }
    }

    public static function ensureMetaDataAreCorrectDataProvider(): array
    {
        return [
            'page:uid:1' => ['http://localhost/', 1, 'Rootpage for Tests', ''],
            'page:uid:2' => ['http://localhost/page-with-user-plugins', 2, 'static title with pageId: 2 and pluginNumber: 20', 'OG title from a controller with pageId: 2 and pluginNumber: 20'],
            'page:uid:3' => ['http://localhost/page-with-user-int-plugins', 3, 'static title with pageId: 3 and pluginNumber: 20', 'OG title from a controller with pageId: 3 and pluginNumber: 20'],
            'page:uid:4' => ['http://localhost/page-with-user-int-and-user-plugins', 4, 'static title with pageId: 4 and pluginNumber: 20', 'OG title from a controller with pageId: 4 and pluginNumber: 20'],
            'page:uid:5' => ['http://localhost/page-with-user-and-user-int-plugins', 5, 'static title with pageId: 5 and pluginNumber: 10', 'OG title from a controller with pageId: 5 and pluginNumber: 10'],
            'page:uid:6' => ['http://localhost/page-with-user-and-user-int-plugins-1', 6, 'static title with pageId: 6 and pluginNumber: 10', 'OG title from a controller with pageId: 6 and pluginNumber: 20'],
        ];
    }

    /**
     * This test ensures that the meta data and title of the page are the same
     * even if the pages is delivered cached or uncached.
     */
    #[DataProvider('ensureMetaDataAreCorrectDataProvider')]
    #[Test]
    public function ensureMetaDataAreCorrect(string $url, int $pageId, string $expectedTitle, string $expectedMetaOgTitle): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:core/Tests/Functional/Fixtures/Extensions/test_meta/Configuration/TypoScript/page' . $pageId . '.typoscript']);

        // First hit to create a cached version
        $uncachedResponse = $this->executeFrontendSubRequest(
            new InternalRequest($url)
        );
        $body = (string)$uncachedResponse->getBody();
        self::assertStringContainsString('<title>' . $expectedTitle . '</title>', $body);
        if ($expectedMetaOgTitle !== '') {
            self::assertStringContainsString('<meta name="og:title" content="' . $expectedMetaOgTitle . '">', $body, 'first hit, not cached');
        }

        // Second hit to check the cached version
        $cachedResponse = $this->executeFrontendSubRequest(
            new InternalRequest($url)
        );
        $body = (string)$cachedResponse->getBody();
        self::assertStringContainsString('<title>' . $expectedTitle . '</title>', $body);
        if ($expectedMetaOgTitle !== '') {
            self::assertStringContainsString('<meta name="og:title" content="' . $expectedMetaOgTitle . '">', $body, 'second hit, cached');
        }
    }
}
