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

namespace TYPO3\CMS\Frontend\Tests\Functional\SiteHandling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\PermutationUtility;
use TYPO3\CMS\Frontend\Page\PageAccessFailureReasons;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\ResponseContent;

final class SlugSiteRequestTest extends AbstractTestCase
{
    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'devIPmask' => '123.123.123.123',
            'encryptionKey' => '4408d27a916d51e624b69af3554f516dbab61037a9f7b9fd6f81b4d3bedeccb6',
        ],
        'FE' => [
            'cacheHash' => [
                'requireCacheHashPresenceParameters' => ['value', 'testing[value]', 'tx_testing_link[value]'],
                'excludedParameters' => ['L', 'tx_testing_link[excludedValue]'],
                'enforceValidation' => true,
            ],
            'debug' => false,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withDatabaseSnapshot(function () {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
            $backendUser = $this->setUpBackendUser(1);
            $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
            $scenarioFile = __DIR__ . '/Fixtures/SlugScenario.yaml';
            $factory = DataHandlerFactory::fromYamlFile($scenarioFile);
            $writer = DataHandlerWriter::withBackendUser($backendUser);
            $writer->invokeFactory($factory);
            static::failIfArrayIsNotEmpty($writer->getErrors());
            $this->setUpFrontendRootPage(
                1000,
                [
                    'EXT:core/Tests/Functional/Fixtures/Frontend/JsonRenderer.typoscript',
                    'EXT:frontend/Tests/Functional/SiteHandling/Fixtures/JsonRenderer.typoscript',
                ],
                [
                    'title' => 'ACME Root',
                ]
            );
        });
    }

    public static function requestsAreRedirectedWithoutHavingDefaultSiteLanguageDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/',
            'https://website.local/?',
            'https://website.local/?type=0',
            'https://website.local/index.php',
            'https://website.local/index.php?type=0',
            'https://website.local/index.php?id=1200',
            // @todo: See how core should act here and activate this or have an own test for this scenario
            // 'https://website.local//',
        ];
        return self::wrapInArray(
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('requestsAreRedirectedWithoutHavingDefaultSiteLanguageDataProvider')]
    #[Test]
    public function requestsAreRedirectedWithoutHavingDefaultSiteLanguage(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $expectedStatusCode = 307;
        $expectedHeaders = [
            'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
            'location' => ['https://website.local/welcome'],
        ];

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedHeaders, $response->getHeaders());
    }

    public static function shortcutsAreRedirectedDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/',
            'https://website.local/?',
            // @todo: See how core should act here and activate this or have an own test for this scenario
            // 'https://website.local//',
        ];
        return self::wrapInArray(
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('shortcutsAreRedirectedDataProvider')]
    #[Test]
    public function shortcutsAreRedirectedToDefaultSiteLanguage(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ]
        );

        $expectedStatusCode = 307;
        $expectedHeaders = [
            'location' => ['https://website.local/en-en/'],
        ];

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedHeaders, $response->getHeaders());
    }

    #[DataProvider('shortcutsAreRedirectedDataProvider')]
    #[Test]
    public function shortcutsAreRedirectedAndRenderFirstSubPage(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ]
        );

        $expectedStatusCode = 200;
        $expectedPageTitle = 'EN: Welcome';

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            null,
            true
        );
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            $expectedStatusCode,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    public static function shortcutsAreRedirectedDataProviderWithChineseCharacterInBase(): array
    {
        $domainPaths = [
            'https://website.local/简',
            'https://website.local/简?',
            'https://website.local/简/',
            'https://website.local/简/?',
        ];
        return self::wrapInArray(
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('shortcutsAreRedirectedDataProviderWithChineseCharacterInBase')]
    #[Test]
    public function shortcutsAreRedirectedToDefaultSiteLanguageWithChineseCharacterInBase(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/简/'),
            [
                $this->buildDefaultLanguageConfiguration('ZH-CN', '/'),
            ]
        );

        $expectedStatusCode = 307;
        $expectedHeaders = [
            'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
            // We cannot expect 简 here directly, as they are rawurlencoded() in the used Symfony UrlGenerator.
            'location' => ['https://website.local/%E7%AE%80/welcome'],
        ];

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedHeaders, $response->getHeaders());
    }

    #[DataProvider('shortcutsAreRedirectedDataProviderWithChineseCharacterInBase')]
    #[Test]
    public function shortcutsAreRedirectedAndRenderFirstSubPageWithChineseCharacterInBase(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/简/'),
            [
                $this->buildDefaultLanguageConfiguration('ZH-CN', '/'),
            ]
        );

        $expectedStatusCode = 200;
        $expectedPageTitle = 'EN: Welcome';

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            null,
            true
        );
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            $expectedStatusCode,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    #[Test]
    public function invalidSiteResultsInNotFoundResponse(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ],
            $this->buildErrorHandlingConfiguration('Fluid', [404])
        );

        $uri = 'https://website.other/any/invalid/slug';
        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame(404, $response->getStatusCode());
    }

    public static function idAndLanguageQueryParametersAreIgnoredDataProvider(): \Generator
    {
        yield 'id of another page' => ['https://website.local/welcome?id=1200'];
        yield 'id of a page outside of the site' => ['https://website.local/welcome?id=3000'];
        yield 'id of a page that does not exist' => ['https://website.local/welcome?id=999999'];
        yield 'id that is not a number' => ['https://website.local/welcome?id=foobar'];
        yield 'language' => ['https://website.local/welcome?L=1'];
        yield 'id and language' => ['https://website.local/welcome?id=1200&L=1'];
    }

    #[DataProvider('idAndLanguageQueryParametersAreIgnoredDataProvider')]
    #[Test]
    public function idAndLanguageQueryParametersAreIgnored(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Welcome', $responseStructure->getScopePath('page/title'));
    }

    #[Test]
    public function idAndLanguageInRequestBodyAreIgnored(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
            ]
        );

        $request = new InternalRequest('https://website.local/welcome')
            ->withMethod('POST')
            ->withParsedBody(['id' => '1200', 'L' => '1']);
        $response = $this->executeFrontendSubRequest($request);
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Welcome', $responseStructure->getScopePath('page/title'));
    }

    #[Test]
    public function requestWithIdOutsideOfSiteLanguageBaseIsRedirectedToDefaultLanguage(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ]
        );

        // @phpstan-ignore internalRequest.pageByUrl (verifies that the parameter has no effect)
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://website.local/?id=1100'));
        self::assertSame(307, $response->getStatusCode());
        self::assertSame('https://website.local/en-en/', $response->getHeaderLine('location'));
    }

    #[Test]
    public function invalidSlugOutsideSiteLanguageResultsInNotFoundResponse(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ],
            $this->buildErrorHandlingConfiguration('Fluid', [404])
        );

        $uri = 'https://website.local/any/invalid/slug';
        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertStringContainsString(
            'message: The requested page does not exist',
            (string)$response->getBody()
        );
    }

    #[Test]
    public function invalidSlugInsideSiteLanguageResultsInNotFoundResponse(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ],
            $this->buildErrorHandlingConfiguration('Fluid', [404])
        );

        $uri = 'https://website.local/en-en/any/invalid/slug';
        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertStringContainsString(
            'message: The requested page does not exist',
            (string)$response->getBody()
        );
    }

    public static function unconfiguredPageTypeReturnsExpectedStatusCodeDataProvider(): \Generator
    {
        yield 'missing mandatory default type' => ['type=0', 500, 'No page configured for type=0.'];
        yield 'unconfigured non-zero type' => ['type=13', 404, 'No page configured for type=13.'];
    }

    #[DataProvider('unconfiguredPageTypeReturnsExpectedStatusCodeDataProvider')]
    #[Test]
    public function unconfiguredPageTypeReturnsExpectedStatusCode(string $query, int $expectedStatus, string $expectedMessage): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
            ],
            $this->buildErrorHandlingConfiguration('Fluid', [404, 500])
        );
        // Replace the default template with one that defines no default PAGE (typeNum=0).
        $this->setUpFrontendRootPage(
            1000,
            ['EXT:frontend/Tests/Functional/SiteHandling/Fixtures/NoDefaultPage.typoscript']
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest('https://website.local/en-en/?' . $query));

        self::assertSame($expectedStatus, $response->getStatusCode());
        self::assertStringContainsString($expectedMessage, (string)$response->getBody());
    }

    public static function pageIsRenderedWithPathsDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/en-en/welcome',
            'https://website.local/fr-fr/bienvenue',
            'https://website.local/fr-ca/bienvenue',
            'https://website.local/简/简-bienvenue',
        ];
        return array_map(
            static function (string $uri) {
                if (str_contains($uri, '/fr-fr/')) {
                    $expectedPageTitle = 'FR: Welcome';
                } elseif (str_contains($uri, '/fr-ca/')) {
                    $expectedPageTitle = 'FR-CA: Welcome';
                } elseif (str_contains($uri, '/简/')) {
                    $expectedPageTitle = 'ZH-CN: Welcome';
                } else {
                    $expectedPageTitle = 'EN: Welcome';
                }
                return [$uri, $expectedPageTitle];
            },
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('pageIsRenderedWithPathsDataProvider')]
    #[Test]
    public function pageIsRenderedWithPaths(string $uri, string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
                $this->buildLanguageConfiguration('FR', '/fr-fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca/', ['FR', 'EN']),
                $this->buildLanguageConfiguration('ZH', '/简/', ['EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            200,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    public static function pageIsRenderedWithPathsAndChineseDefaultLanguageDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/简/简-bienvenue',
            'https://website.local/fr-fr/zh-bienvenue',
            'https://website.local/fr-ca/zh-bienvenue',
        ];
        return array_map(
            static function (string $uri) {
                if (str_contains($uri, '/fr-fr/')) {
                    $expectedPageTitle = 'FR: Welcome ZH Default';
                } elseif (str_contains($uri, '/fr-ca/')) {
                    $expectedPageTitle = 'FR-CA: Welcome ZH Default';
                } else {
                    $expectedPageTitle = 'ZH-CN: Welcome Default';
                }
                return [$uri, $expectedPageTitle];
            },
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('pageIsRenderedWithPathsAndChineseDefaultLanguageDataProvider')]
    #[Test]
    public function pageIsRenderedWithPathsAndChineseDefaultLanguage(string $uri, string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('ZH-CN', '/简/'),
                $this->buildLanguageConfiguration('FR', '/fr-fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca/', ['FR', 'EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            200,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    #[Test]
    public function pageIsRenderedWithPathsAndChineseBase(): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/简/'),
            [
                $this->buildDefaultLanguageConfiguration('ZH-CN', '/简/'),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest('https://website.local/简/简/简-bienvenue'));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ZH-CN: Welcome Default', $responseStructure->getScopePath('page/title'));
    }

    public static function pageIsRenderedWithDomainsDataProvider(): array
    {
        $domainPaths = [
            'https://website.us/welcome',
            'https://website.fr/bienvenue',
            // Explicitly testing umlaut domains
            'https://wäbsite.ca/bienvenue',
            // Explicitly testing chinese character domains
            'https://website.简/简-bienvenue',
        ];
        return array_map(
            static function (string $uri) {
                if (str_contains($uri, '.fr/')) {
                    $expectedPageTitle = 'FR: Welcome';
                } elseif (str_contains($uri, '.ca/')) {
                    $expectedPageTitle = 'FR-CA: Welcome';
                } elseif (str_contains($uri, '.简/')) {
                    $expectedPageTitle = 'ZH-CN: Welcome';
                } else {
                    $expectedPageTitle = 'EN: Welcome';
                }
                return [$uri, $expectedPageTitle];
            },
            self::keysFromValues($domainPaths)
        );
    }

    #[DataProvider('pageIsRenderedWithDomainsDataProvider')]
    #[Test]
    public function pageIsRenderedWithDomains(string $uri, string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://website.us/'),
                $this->buildLanguageConfiguration('FR', 'https://website.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://wäbsite.ca/', ['FR', 'EN']),
                $this->buildLanguageConfiguration('ZH', 'https://website.简/', ['EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            200,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    #[Test]
    public function pageWithTrailingSlashSlugIsRenderedIfRequestedWithSlash(): void
    {
        $uri = 'https://website.us/features/frontend-editing/';

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://website.us/'),
                $this->buildLanguageConfiguration('FR', 'https://website.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://website.ca/', ['FR', 'EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Frontend Editing', $responseStructure->getScopePath('page/title'));
    }

    #[Test]
    public function pageWithTrailingSlashSlugIsRenderedIfRequestedWithoutSlash(): void
    {
        $uri = 'https://website.us/features/frontend-editing';

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://website.us/'),
                $this->buildLanguageConfiguration('FR', 'https://website.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://website.ca/', ['FR', 'EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Frontend Editing', $responseStructure->getScopePath('page/title'));
    }

    #[Test]
    public function pageWithoutTrailingSlashSlugIsRenderedIfRequestedWithSlash(): void
    {
        $uri = 'https://website.us/features/';

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://website.us/'),
                $this->buildLanguageConfiguration('FR', 'https://website.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://website.ca/', ['FR', 'EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Features', $responseStructure->getScopePath('page/title'));
    }

    #[Test]
    public function pageWithoutTrailingSlashSlugIsRenderedIfRequestedWithoutSlash(): void
    {
        $uri = 'https://website.us/features';

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://website.us/'),
                $this->buildLanguageConfiguration('FR', 'https://website.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://website.ca/', ['FR', 'EN']),
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString((string)$response->getBody());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('EN: Features', $responseStructure->getScopePath('page/title'));
    }

    public static function restrictedPageIsRenderedDataProvider(): array
    {
        $instructions = [
            // frontend user 1
            ['https://website.local/my-acme/whitepapers', 1, 'Whitepapers'],
            ['https://website.local/my-acme/whitepapers/products', 1, 'Products'],
            ['https://website.local/my-acme/whitepapers/solutions', 1, 'Solutions'],
            // frontend user 2
            ['https://website.local/my-acme/whitepapers', 2, 'Whitepapers'],
            ['https://website.local/my-acme/whitepapers/products', 2, 'Products'],
            ['https://website.local/my-acme/whitepapers/research', 2, 'Research'],
            ['https://website.local/my-acme/forecasts', 2, 'Forecasts'],
            ['https://website.local/my-acme/forecasts/current-year', 2, 'Current Year'],
            // frontend user 3
            ['https://website.local/my-acme/whitepapers', 3, 'Whitepapers'],
            ['https://website.local/my-acme/whitepapers/products', 3, 'Products'],
            ['https://website.local/my-acme/whitepapers/solutions', 3, 'Solutions'],
            ['https://website.local/my-acme/whitepapers/research', 3, 'Research'],
            ['https://website.local/my-acme/forecasts', 3, 'Forecasts'],
            ['https://website.local/my-acme/forecasts/current-year', 3, 'Current Year'],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedPageIsRenderedDataProvider')]
    #[Test]
    public function restrictedPageIsRendered(string $uri, int $frontendUserId, string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            200,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    public static function restrictedSiteRootPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider(): array
    {
        $instructions = [
            // no frontend user given
            ['https://website.local/', 0],
            // frontend user 2
            ['https://website.local/', 2],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedSiteRootPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedSiteRootPageSendsForbiddenResponseWithUnauthorizedVisitorWithHavingPhpErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->restrictSiteRootPageToCustomers();
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('ID was not an accessible page', $json['message'] ?? null);
        self::assertSame(PageAccessFailureReasons::ACCESS_DENIED_PAGE_NOT_RESOLVED, $json['reasons']['code'] ?? null);
        self::assertSame(1000, $json['reasons']['direct_access'][0]['uid'] ?? null);
    }

    public static function restrictedSiteRootPageIsRenderedForAuthorizedVisitorDataProvider(): array
    {
        $instructions = [
            // frontend user 1
            ['https://website.local/', 1],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedSiteRootPageIsRenderedForAuthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedSiteRootPageIsRenderedForAuthorizedVisitor(string $uri, int $frontendUserId): void
    {
        $this->restrictSiteRootPageToCustomers();
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $responseStructure = ResponseContent::fromString((string)$response->getBody());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ACME Inc', $responseStructure->getScopePath('page/title'));
    }

    /**
     * Turns the shortcut root page 1000 into a standard page visible to fe_group 10 only.
     */
    private function restrictSiteRootPageToCustomers(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update(
            'pages',
            ['doktype' => PageRepository::DOKTYPE_DEFAULT, 'fe_group' => '10'],
            ['uid' => 1000]
        );
    }

    public static function restrictedPageWithParentSysFolderIsRenderedDataProvider(): array
    {
        $instructions = [
            // frontend user 4
            ['https://website.local/sysfolder-restricted', 4, 'FEGroups Restricted'],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedPageWithParentSysFolderIsRenderedDataProvider')]
    #[Test]
    public function restrictedPageWithParentSysFolderIsRendered(string $uri, int $frontendUserId, string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            200,
            $response->getStatusCode()
        );
        self::assertSame(
            $expectedPageTitle,
            $responseStructure->getScopePath('page/title')
        );
    }

    public static function restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider(): array
    {
        $instructions = [
            // no frontend user given
            ['https://website.local/my-acme/whitepapers', 0],
            ['https://website.local/my-acme/whitepapers/products', 0],
            ['https://website.local/my-acme/whitepapers/solutions', 0],
            ['https://website.local/my-acme/whitepapers/research', 0],
            ['https://website.local/my-acme/forecasts', 0],
            ['https://website.local/my-acme/forecasts/current-year', 0],
            // frontend user 1
            ['https://website.local/my-acme/whitepapers/research', 1],
            ['https://website.local/my-acme/forecasts', 1],
            ['https://website.local/my-acme/forecasts/current-year', 1],
            // frontend user 2
            ['https://website.local/my-acme/whitepapers/solutions', 2],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorWithoutHavingErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('Reason: ID was not an accessible page'),
                self::stringContains('Reason: Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorWithHavingFluidErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Fluid', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertStringContainsString(
            'reasons: code',
            (string)$response->getBody()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('message: ID was not an accessible page'),
                self::stringContains('message: Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorWithHavingPageErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Page', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('That page is forbidden to you'),
                self::stringContains('ID was not an accessible page'),
                self::stringContains('Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageSendsForbiddenResponseWithUnauthorizedVisitorWithHavingPhpErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            $json['message'] ?? null,
            self::logicalOr(
                self::identicalTo('ID was not an accessible page'),
                self::identicalTo('Subsection was found and not accessible')
            )
        );
    }

    public static function pageReferencingInaccessiblePageSendsErrorResponseDataProvider(): \Generator
    {
        yield 'shortcut to first subpage restricted to logged-in visitors' => [
            [],
            403,
            PageAccessFailureReasons::ACCESS_DENIED_PAGE_NOT_RESOLVED,
        ];
        yield 'shortcut to page restricted to a visitor group' => [
            ['shortcut' => 1520, 'shortcut_mode' => 0],
            403,
            PageAccessFailureReasons::ACCESS_DENIED_PAGE_NOT_RESOLVED,
        ];
        yield 'link to page restricted to a visitor group' => [
            ['doktype' => 3, 'link' => 't3://page?uid=1520', 'shortcut' => 0, 'shortcut_mode' => 0],
            403,
            PageAccessFailureReasons::ACCESS_DENIED_PAGE_NOT_RESOLVED,
        ];
        yield 'shortcut to hidden page' => [
            ['shortcut' => 1800, 'shortcut_mode' => 0],
            404,
            PageAccessFailureReasons::PAGE_NOT_FOUND,
        ];
        yield 'link to hidden page' => [
            ['doktype' => 3, 'link' => 't3://page?uid=1800', 'shortcut' => 0, 'shortcut_mode' => 0],
            404,
            PageAccessFailureReasons::PAGE_NOT_FOUND,
        ];
    }

    #[DataProvider('pageReferencingInaccessiblePageSendsErrorResponseDataProvider')]
    #[Test]
    public function pageReferencingInaccessiblePageSendsErrorResponse(array $pageUpdate, int $expectedStatusCode, string $expectedReasonCode): void
    {
        if ($pageUpdate !== []) {
            $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', $pageUpdate, ['uid' => 1530]);
        }
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [403, 404])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://website.local/my-acme/employees')
        );
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedReasonCode, $json['reasons']['code'] ?? null);
    }

    public static function restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorDataProvider(): array
    {
        $instructions = [
            // no frontend user given
            ['https://website.local/sysfolder-restricted', 0],
            // frontend user 1
            ['https://website.local/sysfolder-restricted', 1],
            // frontend user 2
            ['https://website.local/sysfolder-restricted', 2],
            // frontend user 3
            ['https://website.local/sysfolder-restricted', 3],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorWithoutHavingErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('Reason: ID was not an accessible page'),
                self::stringContains('Reason: Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorWithHavingFluidErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Fluid', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertStringContainsString(
            'reasons: code',
            (string)$response->getBody()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('message: ID was not an accessible page'),
                self::stringContains('message: Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorWithHavingPageErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Page', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('That page is forbidden to you'),
                self::stringContains('ID was not an accessible page'),
                self::stringContains('Subsection was found and not accessible')
            )
        );
    }

    #[DataProvider('restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorDataProvider')]
    #[Test]
    public function restrictedPageWithParentSysFolderSendsForbiddenResponseWithUnauthorizedVisitorWithHavingPhpErrorHandling(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [403])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame(
            403,
            $response->getStatusCode()
        );
        self::assertThat(
            $json['message'] ?? null,
            self::logicalOr(
                self::identicalTo('ID was not an accessible page'),
                self::identicalTo('Subsection was found and not accessible')
            )
        );
    }

    public static function hiddenPageSends404ResponseRegardlessOfVisitorGroupDataProvider(): array
    {
        $instructions = [
            // hidden page, always 404
            ['https://website.local/never-visible-working-on-it', 0],
            ['https://website.local/never-visible-working-on-it', 1],
            // hidden fe group restricted and fegroup generally okay
            ['https://website.local/sysfolder-restricted-hidden', 4],
            // visible page in section of hidden or expired page with extendToSubpages
            ['https://website.local/never-visible-working-on-it/hidden-section/child', 0],
            ['https://website.local/never-visible-working-on-it/hidden-section/child', 1],
            ['https://website.local/never-visible-working-on-it/expired-section/child', 0],
            ['https://website.local/never-visible-working-on-it/hidden-restricted-section/child', 0],
            ['https://website.local/never-visible-working-on-it/hidden-restricted-section/child', 2],
        ];
        return self::keysFromTemplate($instructions, '%1$s (user:%2$s)');
    }

    #[DataProvider('hiddenPageSends404ResponseRegardlessOfVisitorGroupDataProvider')]
    #[Test]
    public function hiddenPageSends404ResponseRegardlessOfVisitorGroup(string $uri, int $frontendUserId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [404])
        );

        $response = $this->executeFrontendSubRequest(
            new InternalRequest($uri),
            new InternalRequestContext()->withFrontendUserId($frontendUserId)
        );
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertThat(
            $json['message'] ?? null,
            self::identicalTo('The requested page does not exist!')
        );
    }

    public static function pageRenderingStopsWithInvalidCacheHashDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/',
        ];
        $queries = [
            '',
            'welcome',
        ];
        $customQueries = [
            '?testing[value]=1',
            '?testing[value]=1&cHash=',
            '?testing[value]=1&cHash=WRONG',
        ];
        return self::wrapInArray(
            self::keysFromValues(
                PermutationUtility::meltStringItems([$domainPaths, $queries, $customQueries])
            )
        );
    }

    #[DataProvider('pageRenderingStopsWithInvalidCacheHashDataProvider')]
    #[Test]
    public function pageRequestNotFoundInvalidCacheHashWithoutHavingErrorHandling(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame(404, $response->getStatusCode());
    }

    #[DataProvider('pageRenderingStopsWithInvalidCacheHashDataProvider')]
    #[Test]
    public function pageRequestSendsNotFoundResponseWithInvalidCacheHashWithHavingFluidErrorHandling(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Fluid', [404])
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::logicalOr(
                self::stringContains('message: Request parameters could not be validated (&amp;cHash empty)'),
                self::stringContains('message: Request parameters could not be validated (&amp;cHash comparison failed)')
            )
        );
    }

    #[DataProvider('pageRenderingStopsWithInvalidCacheHashDataProvider')]
    #[Test]
    public function pageRequestSendsNotFoundResponseWithInvalidCacheHashWithHavingPageErrorHandling(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('Page', [404, 500])
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertThat(
            (string)$response->getBody(),
            self::stringContains('That page was not found')
        );
    }

    #[DataProvider('pageRenderingStopsWithInvalidCacheHashDataProvider')]
    #[Test]
    public function pageRequestSendsNotFoundResponseWithInvalidCacheHashWithHavingPhpErrorHandling(string $uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [],
            $this->buildErrorHandlingConfiguration('PHP', [404])
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $json = json_decode((string)$response->getBody(), true);

        self::assertSame(
            404,
            $response->getStatusCode()
        );
        self::assertThat(
            $json['message'] ?? null,
            self::logicalOr(
                self::identicalTo('Request parameters could not be validated (&cHash empty)'),
                self::identicalTo('Request parameters could not be validated (&cHash comparison failed)')
            )
        );
    }

    public static function pageIsRenderedWithValidCacheHashDataProvider(): array
    {
        $domainPaths = [
            'https://website.local/',
        ];
        // cHash has been calculated with encryption key set to
        // '4408d27a916d51e624b69af3554f516dbab61037a9f7b9fd6f81b4d3bedeccb6'
        $queries = [
            // @todo Currently fails since cHash is verified after(!) redirect to page 1100
            // '?cHash=76796a848e61a31b6cf1f1ae696e12409189abfc7a06364e8a971c7a2eb40922',
            // '?cHash=76796a848e61a31b6cf1f1ae696e12409189abfc7a06364e8a971c7a2eb40922',
            'welcome?cHash=1a3af6ba153b6210cf8abb271ca8b360b9b06163a22790a43540df76ded1ba31',
        ];
        $customQueries = [
            '&testing[value]=1',
        ];
        return self::wrapInArray(
            self::keysFromValues(
                PermutationUtility::meltStringItems([$domainPaths, $queries, $customQueries])
            )
        );
    }

    #[DataProvider('pageIsRenderedWithValidCacheHashDataProvider')]
    #[Test]
    public function pageIsRenderedWithValidCacheHash($uri): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/')
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );
        self::assertSame(
            '1',
            $responseStructure->getScopePath('getpost/testing.value')
        );
    }

    public static function crossSiteShortcutsAreRedirectedDataProvider(): \Generator
    {
        yield 'shortcut is redirected' => [
            'https://website.local/cross-site-shortcut',
            307,
            [
                'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
                'location' => ['https://blog.local/authors'],
            ],
        ];
        yield 'shortcut is redirected with page type' => [
            'https://website.local/cross-site-shortcut?type=1',
            307,
            [
                'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
                'location' => ['https://blog.local/authors?type=1'],
            ],
        ];
        yield 'shortcut is redirected with page type, additional parameter and cHash of the target page' => [
            'https://website.local/cross-site-shortcut?type=1&additional=value&cHash=80d9407b0a89bc25ccb13939e6cb1e6973f70c38440f7991b2dc52aae03a065b',
            307,
            [
                'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
                'location' => ['https://blog.local/authors?additional=value&type=1&cHash=df7d1c0cb17b047ce35e079a81bdd62b54d7283208346958fba89eec4da91bd6'],
            ],
        ];
        yield 'shortcut of translated page is redirected to a different page than the original page' => [
            'https://website.local/fr/other-cross-site-shortcut',
            307,
            [
                'X-Redirect-By' => ['TYPO3 Shortcut/Mountpoint'],
                'location' => ['https://website.local/fr/acme-dans-votre-region'],
            ],
        ];
    }

    #[DataProvider('crossSiteShortcutsAreRedirectedDataProvider')]
    #[Test]
    public function crossSiteShortcutsAreRedirected(string $uri, int $expectedStatusCode, array $expectedHeaders): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
            ]
        );
        $this->writeSiteConfiguration(
            'blog-local',
            $this->buildSiteConfiguration(2000, 'https://blog.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
            ]
        );
        $this->setUpFrontendRootPage(
            2000,
            [
                'EXT:core/Tests/Functional/Fixtures/Frontend/JsonRenderer.typoscript',
                'EXT:frontend/Tests/Functional/SiteHandling/Fixtures/JsonRenderer.typoscript',
            ],
            [
                'title' => 'ACME Blog',
            ]
        );

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedHeaders, $response->getHeaders());
    }

    public static function pageIsRenderedForVersionedPageDataProvider(): \Generator
    {
        yield 'Live page with logged-in user' => [
            'url' => 'https://website.local/en-en/welcome',
            'expectedPageTitle' => 'EN: Welcome',
            'expectedPageId' => '1100',
            'workspaceId' => 0,
            'backendUserId' => 1,
            'expectedStatusCode' => 200,
        ];
        yield 'Live page with logged-in user accessed even though versioned page slug was changed' => [
            'url' => 'https://website.local/en-en/welcome',
            'expectedPageTitle' => 'EN: Welcome to ACME Inc',
            'expectedPageId' => '1100',
            'workspaceId' => 1,
            'backendUserId' => 1,
            'expectedStatusCode' => 200,
        ];
        yield 'Versioned page with logged-in user and modified slug' => [
            'url' => 'https://website.local/en-en/welcome-modified',
            'expectedPageTitle' => 'EN: Welcome to ACME Inc',
            'expectedPageId' => '1100',
            'workspaceId' => 1,
            'backendUserId' => 1,
            'expectedStatusCode' => 200,
        ];
        yield 'Versioned page without logged-in user renders 404' => [
            'url' => 'https://website.local/en-en/welcome-modified',
            'expectedPageTitle' => null,
            'expectedPageId' => null,
            'workspaceId' => 1,
            'backendUserId' => 0,
            'expectedStatusCode' => 404,
        ];
    }

    #[DataProvider('pageIsRenderedForVersionedPageDataProvider')]
    #[Test]
    public function pageIsRenderedForVersionedPage(string $url, ?string $expectedPageTitle, ?string $expectedPageId, int $workspaceId, int $backendUserId, int $expectedStatusCode): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en/'),
                $this->buildLanguageConfiguration('FR', '/fr-fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', '/fr-ca/', ['FR', 'EN']),
            ]
        );
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($url)),
            new InternalRequestContext()
                ->withWorkspaceId($backendUserId !== 0 ? $workspaceId : 0)
                ->withBackendUserId($backendUserId)
        );
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame($expectedPageId, $responseStructure->getScopePath('page/uid'));
        self::assertSame($expectedPageTitle, $responseStructure->getScopePath('page/title'));
    }

    public static function defaultLanguagePageNotResolvedForSiteLanguageBaseIfLanguagePageExistsDataProvider(): \Generator
    {
        // ----------------------------------------------------------------
        // #1 page slug without trailing slash, request with trailing slash
        // ----------------------------------------------------------------

        yield '#1 Default slug with default base resolves' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#1 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/fr-fr/bienvenue/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#1 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/fr-fr/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#1 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/fr-fr/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // -------------------------------------------------------------
        // #2 page slug with trailing slash, request with trailing slash
        // -------------------------------------------------------------

        yield '#2 Default slug with default base resolves' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#2 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/fr-fr/bienvenue/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#2 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/fr-fr/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#2 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/fr-fr/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // ----------------------------------------------------------------
        // #3 page slug with trailing slash, request without trailing slash
        // ----------------------------------------------------------------

        yield '#3 Default slug with default base resolves' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#3 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/fr-fr/bienvenue',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#3 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/fr-fr/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#3 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/fr-fr/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // -------------------------------------------------------------------
        // #4 page slug without trailing slash, request without trailing slash
        // -------------------------------------------------------------------

        yield '#4 Default slug with default base resolves' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#4 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/fr-fr/bienvenue',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#4 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/fr-fr/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#4 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/fr-fr/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];
    }

    /**
     * @link https://forge.typo3.org/issues/96010
     */
    #[DataProvider('defaultLanguagePageNotResolvedForSiteLanguageBaseIfLanguagePageExistsDataProvider')]
    #[Test]
    public function defaultLanguagePageNotResolvedForSiteLanguageBaseIfLanguagePageExists(string $uri, array $recordUpdates, array $fallbackIdentifiers, string $fallbackType, int $expectedStatusCode, ?string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', 'https://website.local/fr-fr/', ['EN']),
            ]
        );
        if ($recordUpdates !== []) {
            foreach ($recordUpdates as $table => $records) {
                foreach ($records as $record) {
                    $this->getConnectionPool()->getConnectionForTable($table)
                        ->update(
                            $table,
                            $record['data'] ?? [],
                            $record['identifiers'] ?? [],
                            $record['types'] ?? []
                        );
                }
            }
        }

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            $expectedStatusCode,
            $response->getStatusCode()
        );
        if ($expectedPageTitle !== null) {
            self::assertSame(
                $expectedPageTitle,
                $responseStructure->getScopePath('page/title')
            );
        }
    }

    public static function defaultLanguagePageNotResolvedForSiteLanguageBaseWithNonDefaultLanguageShorterUriIfLanguagePageExistsDataProvider(): \Generator
    {
        // ----------------------------------------------------------------
        // #1 page slug without trailing slash, request with trailing slash
        // ----------------------------------------------------------------

        yield '#1 Default slug with default base resolves' => [
            'uri' => 'https://website.local/en-en/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#1 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/bienvenue/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#1 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#1 Default slug with default base do not resolve strict without fallback' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#1 Default slug with default base do not resolve fallback' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#1 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // -------------------------------------------------------------
        // #2 page slug with trailing slash, request with trailing slash
        // -------------------------------------------------------------

        yield '#2 Default slug with default base resolves' => [
            'uri' => 'https://website.local/en-en/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#2 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/bienvenue/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#2 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#2 Default slug with default base do not resolve strict without fallback' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#2 Default slug with default base do not resolve fallback' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#2 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/welcome/',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // ----------------------------------------------------------------
        // #3 page slug with trailing slash, request without trailing slash
        // ----------------------------------------------------------------

        yield '#3 Default slug with default base resolves' => [
            'uri' => 'https://website.local/en-en/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#3 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/bienvenue',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#3 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#3 Default slug with default base do not resolve strict without fallback' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#3 Default slug with default base do not resolve fallback' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#3 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'slug' => '/welcome/',
                        ],
                        'identifiers' => [
                            'uid' => 1100,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1102,
                        ],
                        'types' => [],
                    ],
                    [
                        'data' => [
                            'slug' => '/简-bienvenue/',
                        ],
                        'identifiers' => [
                            'uid' => 1103,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        // -------------------------------------------------------------------
        // #4 page slug without trailing slash, request without trailing slash
        // -------------------------------------------------------------------

        yield '#4 Default slug with default base resolves' => [
            'uri' => 'https://website.local/en-en/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];

        yield '#4 FR slug with FR base resolves' => [
            'uri' => 'https://website.local/bienvenue',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'FR: Welcome',
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#4 Default slug with default base do not resolve' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#4 Default slug with default base do not resolve strict without fallback' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base should be page not found if language page is active.
        yield '#4 Default slug with default base do not resolve fallback' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'fallback',
            'expectedStatusCode' => 404,
            'expectedPageTitle' => null,
        ];

        // Using default language slug with language base resolves for inactive / hidden language page
        yield '#4 Default slug with default base but inactive language page resolves' => [
            'uri' => 'https://website.local/welcome',
            'recordUpdates' => [
                'pages' => [
                    [
                        'data' => [
                            'hidden' => 1,
                        ],
                        'identifiers' => [
                            'uid' => 1101,
                        ],
                        'types' => [],
                    ],
                ],
            ],
            'fallbackIdentifiers' => [
                'EN',
            ],
            'fallbackType' => 'strict',
            'expectedStatusCode' => 200,
            'expectedPageTitle' => 'EN: Welcome',
        ];
    }

    /**
     * @link https://forge.typo3.org/issues/88715
     */
    #[DataProvider('defaultLanguagePageNotResolvedForSiteLanguageBaseWithNonDefaultLanguageShorterUriIfLanguagePageExistsDataProvider')]
    #[Test]
    public function defaultLanguagePageNotResolvedForSiteLanguageBaseWithNonDefaultLanguageShorterUriIfLanguagePageExists(string $uri, array $recordUpdates, array $fallbackIdentifiers, string $fallbackType, int $expectedStatusCode, ?string $expectedPageTitle): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1000, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en-en'),
                $this->buildLanguageConfiguration('FR', 'https://website.local/', ['EN']),
            ]
        );
        if ($recordUpdates !== []) {
            foreach ($recordUpdates as $table => $records) {
                foreach ($records as $record) {
                    $this->getConnectionPool()->getConnectionForTable($table)
                        ->update(
                            $table,
                            $record['data'] ?? [],
                            $record['identifiers'] ?? [],
                            $record['types'] ?? []
                        );
                }
            }
        }

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));
        $responseStructure = ResponseContent::fromString(
            (string)$response->getBody()
        );

        self::assertSame(
            $expectedStatusCode,
            $response->getStatusCode()
        );
        if ($expectedPageTitle !== null) {
            self::assertSame(
                $expectedPageTitle,
                $responseStructure->getScopePath('page/title')
            );
        }
    }
}
