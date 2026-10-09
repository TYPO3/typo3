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

namespace TYPO3\CMS\Extbase\Tests\Functional\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\StreamFactoryInterface;
use TYPO3\CMS\Core\Cache\Backend\TaggableBackendInterface;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BootstrapTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/action_controller_test',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/CacheClearing.csv');
        $this->setUpFrontendRootPage(1, ['EXT:extbase/Tests/Functional/Core/Fixtures/CacheClearing.typoscript']);
        $this->writeSiteConfiguration(
            'acme',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
    }

    public static function validationErrorKeepsPageCacheOfOtherVariantsDataProvider(): array
    {
        return [
            'cached plugin' => [1, 'https://acme.com/', 'tx_actioncontrollertest_cached'],
            'uncached plugin' => [2, 'https://acme.com/uncached', 'tx_actioncontrollertest_uncached'],
        ];
    }

    #[DataProvider('validationErrorKeepsPageCacheOfOtherVariantsDataProvider')]
    #[Test]
    public function successfulRequestKeepsPageCacheOfOtherVariants(int $pageId, string $uri, string $pluginNamespace): void
    {
        $pageCache = $this->get(CacheManager::class)->getCache('pages');
        $otherVariantIdentifier = $pageId . '_other-variant';
        $pageCache->set($otherVariantIdentifier, ['page_id' => $pageId], ['pageId_' . $pageId]);

        $response = $this->executeFrontendSubRequest($this->buildPostRequest($uri, [$pluginNamespace => ['value' => 'valid']]));

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($pageCache->has($otherVariantIdentifier));
    }

    #[DataProvider('validationErrorKeepsPageCacheOfOtherVariantsDataProvider')]
    #[Test]
    public function validationErrorKeepsPageCacheOfOtherVariants(int $pageId, string $uri, string $pluginNamespace): void
    {
        $pageCache = $this->get(CacheManager::class)->getCache('pages');
        $otherVariantIdentifier = $pageId . '_other-variant';
        $pageCache->set($otherVariantIdentifier, ['page_id' => $pageId], ['pageId_' . $pageId]);

        $response = $this->executeFrontendSubRequest($this->buildPostRequest($uri, [$pluginNamespace => ['value' => '']]));

        self::assertSame(400, $response->getStatusCode());
        self::assertTrue($pageCache->has($otherVariantIdentifier));
    }

    public static function validationErrorOfCachedPluginIsNotWrittenToPageCacheDataProvider(): array
    {
        return [
            'automatic cache clearing enabled' => ['1'],
            'automatic cache clearing disabled' => ['0'],
        ];
    }

    #[DataProvider('validationErrorOfCachedPluginIsNotWrittenToPageCacheDataProvider')]
    #[Test]
    public function validationErrorOfCachedPluginIsNotWrittenToPageCache(string $enableAutomaticCacheClearing): void
    {
        $this->addTypoScriptToTemplateRecord(1, 'config.tx_extbase.persistence.enableAutomaticCacheClearing = ' . $enableAutomaticCacheClearing);

        $response = $this->executeFrontendSubRequest($this->buildPostRequest('https://acme.com/', ['tx_actioncontrollertest_cached' => ['value' => '']]));

        self::assertSame(400, $response->getStatusCode());
        $pageCacheBackend = $this->get(CacheManager::class)->getCache('pages')->getBackend();
        self::assertInstanceOf(TaggableBackendInterface::class, $pageCacheBackend);
        self::assertSame([], $pageCacheBackend->findIdentifiersByTag('pageId_1'));
    }

    private function buildPostRequest(string $uri, array $postPayload): InternalRequest
    {
        return new InternalRequest($uri)
            ->withMethod('POST')
            ->withParsedBody($postPayload)
            ->withBody($this->get(StreamFactoryInterface::class)->createStream(HttpUtility::buildQueryString($postPayload)))
            ->withAddedHeader('Content-Type', 'application/x-www-form-urlencoded');
    }
}
