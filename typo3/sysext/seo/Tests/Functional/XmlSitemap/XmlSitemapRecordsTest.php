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

namespace TYPO3\CMS\Seo\Tests\Functional\XmlSitemap;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\AbstractTestCase;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Contains functional tests for the XmlSitemap Index
 */
final class XmlSitemapRecordsTest extends AbstractTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'workspaces'];

    protected array $configurationToUseInTestInstance = [
        'FE' => [
            'cacheHash' => [
                'enforceValidation' => false,
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages-sitemap.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_news.csv');
        $this->setUpFrontendRootPage(
            1,
            [
                'constants' => ['EXT:seo/Configuration/TypoScript/XmlSitemap/constants.typoscript'],
                'setup' => [
                    'EXT:seo/Configuration/TypoScript/XmlSitemap/setup.typoscript',
                    'EXT:seo/Tests/Functional/Fixtures/records.typoscript',
                    'EXT:seo/Tests/Functional/Fixtures/content.typoscript',
                ],
            ]
        );

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr'),
            ]
        );
    }

    #[DataProvider('sitemapEntriesToCheck')]
    #[Test]
    public function checkIfSiteMapIndexContainsSysCategoryLinks(string $sitemap, string $host, array $expectedEntries, array $notExpectedEntries): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($host))->withQueryParameters(
                [
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => $sitemap,
                ]
            )
        );

        self::assertEquals(200, $response->getStatusCode());
        self::assertArrayHasKey('Content-Type', $response->getHeaders());
        self::assertEquals('application/xml;charset=utf-8', $response->getHeader('Content-Type')[0]);
        self::assertArrayHasKey('X-Robots-Tag', $response->getHeaders());
        self::assertEquals('noindex', $response->getHeader('X-Robots-Tag')[0]);
        self::assertArrayHasKey('Content-Length', $response->getHeaders());
        $stream = $response->getBody();
        $stream->rewind();
        $content = $stream->getContents();

        foreach ($expectedEntries as $expectedEntry) {
            self::assertStringContainsString($expectedEntry, $content);
        }

        foreach ($notExpectedEntries as $notExpectedEntry) {
            self::assertStringNotContainsString($notExpectedEntry, $content);
        }

        self::assertGreaterThan(0, $response->getHeader('Content-Length')[0]);
    }

    /**
     * @return array[]
     */
    public static function sitemapEntriesToCheck(): array
    {
        return [
            'default-language' => [
                'records',
                'http://localhost/',
                [
                    'http://localhost/?tx_example_category%5Bid%5D=1&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=2&amp;',
                    '<priority>0.5</priority>',
                ],
                [
                    'http://localhost/?tx_example_category%5Bid%5D=3&amp;',
                    'http://localhost/fr/?tx_example_category%5Bid%5D=3&amp;',
                ],
            ],
            'french-language' => [
                'records',
                'http://localhost/fr',
                [
                    'http://localhost/fr/?tx_example_category%5Bid%5D=3&amp;',
                    '<priority>0.5</priority>',
                ],
                [
                    'http://localhost/fr/?tx_example_category%5Bid%5D=1&amp;',
                    'http://localhost/fr/?tx_example_category%5Bid%5D=2&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=1&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=2&amp;',
                ],
            ],
            'only-records-in-live-workspace-should-be-shown-when-not-in-workspace-mode' => [
                'records',
                'http://localhost/',
                [
                    'http://localhost/?tx_example_category%5Bid%5D=1&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=2&amp;',
                ],
                [
                    'http://localhost/?tx_example_category%5Bid%5D=4&amp;',
                ],
            ],
            'non-workspace-tables-should-work-fine' => [
                'records_without_workspace_settings',
                'http://localhost/',
                [
                    'http://localhost/?tx_example_news%5Bid%5D=1&amp;',
                    'http://localhost/?tx_example_news%5Bid%5D=2&amp;',
                ],
                [],
            ],
        ];
    }

    #[Test]
    public function checkIfSiteMapIndexContainsCustomChangeFreqAndPriorityValues(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => 'content',
                ]
            )
        );

        self::assertEquals(200, $response->getStatusCode());
        self::assertArrayHasKey('Content-Length', $response->getHeaders());
        $stream = $response->getBody();
        $stream->rewind();
        $content = $stream->getContents();

        self::assertStringContainsString('<changefreq>hourly</changefreq>', $content);
        self::assertStringContainsString('<priority>0.7</priority>', $content);

        self::assertGreaterThan(0, $response->getHeader('Content-Length')[0]);
    }

    #[DataProvider('selectFieldsTypoScriptConfigurationsToCheck')]
    #[Test]
    public function checkSiteMapWithSelectFieldsConfiguration(string $sitemap): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => $sitemap,
                ]
            )
        );

        self::assertEquals(200, $response->getStatusCode());
        $stream = $response->getBody();
        $stream->rewind();
        $content = $stream->getContents();

        self::assertStringContainsString('tx_example_category%5Bid%5D=1&amp;tx_example_category%5Btitle%5D=Examples', $content);
        self::assertStringContainsString('tx_example_category%5Bid%5D=2&amp;tx_example_category%5Btitle%5D=News', $content);
        self::assertStringNotContainsString('tx_example_category%5Bid%5D=3', $content);
        self::assertStringNotContainsString('tx_example_category%5Bid%5D=4', $content);
        self::assertStringContainsString('<lastmod>' . date('c', 1537545656) . '</lastmod>', $content);
    }

    #[Test]
    public function defaultLastModifiedFieldIsSelectedWithSelectFields(): void
    {
        $tca = $GLOBALS['TCA'];
        unset($tca['sys_category']['ctrl']['tstamp']);
        $this->get(TcaSchemaFactory::class)->load($tca, true);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => 'records_with_select_fields_default_last_modified',
                ]
            )
        );

        $stream = $response->getBody();
        $stream->rewind();
        self::assertStringContainsString('<lastmod>' . date('c', 1537545656) . '</lastmod>', $stream->getContents());
    }

    #[Test]
    public function recordsAreOverlaidInWorkspaceWithSelectFields(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_workspace.csv');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => 'records_with_select_fields',
                ]
            ),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(1)
        );

        $stream = $response->getBody();
        $stream->rewind();
        $content = $stream->getContents();
        self::assertStringContainsString('tx_example_category%5Bid%5D=1&amp;tx_example_category%5Btitle%5D=Examples%20WS', $content);
        self::assertStringNotContainsString('tx_example_category%5Bid%5D=5', $content);
        self::assertStringNotContainsString('tx_example_category%5Btitle%5D=Examples&', $content);
    }

    public static function selectedFieldsDataProvider(): array
    {
        return [
            'only mandatory fields' => ['selected_fields_mandatory_only', ['uid', 'pid', 'tstamp', 't3ver_oid'], ['title', 'description']],
            'additional field' => ['selected_fields_additional', ['uid', 'pid', 'tstamp', 't3ver_oid', 'title'], ['description']],
            'wildcard' => ['selected_fields_wildcard', ['uid', 'title', 'description'], []],
            'wildcard within a list' => ['selected_fields_wildcard_in_list', ['uid', 'title', 'description'], []],
            'not configured' => ['selected_fields_not_configured', ['uid', 'title', 'description'], []],
        ];
    }

    #[DataProvider('selectedFieldsDataProvider')]
    #[Test]
    public function itemDataContainsSelectedFields(string $sitemap, array $expectedFields, array $notExpectedFields): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => $sitemap,
                ]
            )
        );

        $content = (string)$response->getBody();
        foreach ($expectedFields as $field) {
            self::assertStringContainsString('[' . $field . ']', $content);
        }
        foreach ($notExpectedFields as $field) {
            self::assertStringNotContainsString('[' . $field . ']', $content);
        }
    }

    public static function movedRecordsDataProvider(): array
    {
        return [
            'with select fields' => ['records_with_select_fields'],
            'without select fields' => ['records_without_select_fields'],
        ];
    }

    #[DataProvider('movedRecordsDataProvider')]
    #[Test]
    public function recordsMovedInWorkspaceAreListedOnceAndOnlyWithinConfiguredPages(string $sitemap): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_workspace_moved.csv');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => $sitemap,
                ]
            ),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(1)
        );

        $content = (string)$response->getBody();
        self::assertSame(1, substr_count($content, '<loc>'));
        self::assertStringContainsString('tx_example_category%5Bid%5D=1&amp;', $content);
    }

    /**
     * @return array[]
     */
    public static function selectFieldsTypoScriptConfigurationsToCheck(): array
    {
        return [
            'explicit select fields are used' => ['records_with_select_fields'],
            'whitespace and empty segments in select fields are ignored' => ['records_with_select_fields_containing_whitespace'],
            'all fields are selected without select fields configuration' => ['records_without_select_fields'],
            'mandatory fields are added to incomplete select fields' => ['records_with_incomplete_select_fields'],
        ];
    }

    #[DataProvider('additionalWhereTypoScriptConfigurationsToCheck')]
    #[Test]
    public function checkSiteMapWithDifferentTypoScriptConfigs(string $sitemap, array $expectedEntries, array $notExpectedEntries): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameters(
                [
                    'id' => 1,
                    'type' => 1533906435,
                    'tx_seo[sitemap]' => $sitemap,
                ]
            )
        );

        self::assertEquals(200, $response->getStatusCode());
        self::assertArrayHasKey('Content-Length', $response->getHeaders());
        $stream = $response->getBody();
        $stream->rewind();
        $content = $stream->getContents();

        foreach ($expectedEntries as $expectedEntry) {
            self::assertStringContainsString($expectedEntry, $content);
        }

        foreach ($notExpectedEntries as $notExpectedEntry) {
            self::assertStringNotContainsString($notExpectedEntry, $content);
        }

        self::assertGreaterThan(0, $response->getHeader('Content-Length')[0]);
    }

    /**
     * @return array[]
     */
    public static function additionalWhereTypoScriptConfigurationsToCheck(): array
    {
        return [
            [
                'records_with_additional_where',
                [
                    'http://localhost/?tx_example_category%5Bid%5D=1&amp;',
                ],
                [
                    'http://localhost/?tx_example_category%5Bid%5D=2&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=3&amp;',
                ],
            ],
            [
                'records_with_additional_where_starting_with_logical_operator',
                [
                    'http://localhost/?tx_example_category%5Bid%5D=2&amp;',
                ],
                [
                    'http://localhost/?tx_example_category%5Bid%5D=1&amp;',
                    'http://localhost/?tx_example_category%5Bid%5D=3&amp;',
                ],
            ],
        ];
    }
}
