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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\SiteConfigurationController;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\RouteResult;
use TYPO3\CMS\Backend\View\SetupModuleViewMode;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SiteConfigurationControllerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SiteConfigurationControllerPages.csv');
    }

    #[Test]
    public function saveKeepsExistingSiteIfLanguageZeroIsRemoved(): void
    {
        $this->writeSiteWithLanguages([0, 1]);

        $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'main', [
            1 => ['languageId' => 1, 'title' => 'German', 'base' => '/de/', 'locale' => 'de_DE.UTF-8'],
        ]));

        self::assertSame([0, 1], $this->getStoredLanguageIds('main'));
        self::assertSame(['Site configuration not saved'], $this->getFlashMessageTitles());
    }

    #[Test]
    public function saveStoresExistingSiteWithLanguageZero(): void
    {
        $this->writeSiteWithLanguages([0, 1]);

        $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'main', [
            0 => ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
        ]));

        self::assertSame([0], $this->getStoredLanguageIds('main'));
        self::assertSame(['Configuration updated'], $this->getFlashMessageBodies());
    }

    #[Test]
    public function saveRefusedWithRenamedIdentifierShowsFormOfStoredSiteAgain(): void
    {
        $this->writeSiteWithLanguages([0, 1]);

        $response = $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'renamed', [
            1 => ['languageId' => 1, 'title' => 'German', 'base' => '/de/', 'locale' => 'de_DE.UTF-8'],
        ]));

        self::assertSame(['main'], array_keys($this->get(SiteConfiguration::class)->resolveAllExistingSitesRaw()));
        self::assertStringContainsString('site=main', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function saveDoesNotWriteUnchangedSite(): void
    {
        $this->writeSiteWithLanguages([0, 1], [
            'websiteTitle' => 'Main',
            'settings' => ['foo' => ['bar' => 'baz']],
        ]);
        $configFile = $this->appendCommentToSiteConfiguration('main');

        $response = $this->get(SiteConfigurationController::class)->saveAction(
            $this->createSaveRequest(1, 'main', $this->getUnchangedLanguagesFormData([0, 1]), ['websiteTitle' => 'Main', 'errorHandling' => ''])
        );

        self::assertStringEndsWith('# untouched', file_get_contents($configFile));
        self::assertSame(['No changes detected. Your configuration is already up to date.'], $this->getFlashMessageBodies());
        self::assertStringContainsString('/module/site/configuration/edit', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function saveAndCloseOfUnchangedSiteReturnsToReturnUrl(): void
    {
        $this->writeSiteWithLanguages([0]);
        $request = $this->createSaveRequest(1, 'main', $this->getUnchangedLanguagesFormData([0]))
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'example.com', 'HTTPS' => 'on']));
        $parsedBody = $request->getParsedBody();
        unset($parsedBody['_savedok']);
        $parsedBody['_saveandclosedok'] = '1';
        $parsedBody['returnUrl'] = 'https://example.com/typo3/module/web/layout?id=1';

        $response = $this->get(SiteConfigurationController::class)->saveAction($request->withParsedBody($parsedBody));

        self::assertSame(['No changes detected. Your configuration is already up to date.'], $this->getFlashMessageBodies());
        self::assertSame('https://example.com/typo3/module/web/layout?id=1', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function saveWithRenamedIdentifierOnlyReportsAnUpdate(): void
    {
        $this->writeSiteWithLanguages([0]);

        $response = $this->get(SiteConfigurationController::class)->saveAction(
            $this->createSaveRequest(1, 'renamed', $this->getUnchangedLanguagesFormData([0]))
        );

        self::assertSame(['renamed'], array_keys($this->get(SiteConfiguration::class)->resolveAllExistingSitesRaw()));
        self::assertSame(['Configuration updated'], $this->getFlashMessageBodies());
        self::assertStringContainsString('site=renamed', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function saveReplacesEmptyValueWithArray(): void
    {
        // An "errorHandling:" line without a value, as in a manually edited config.yaml
        $this->writeSiteWithLanguages([0], ['errorHandling' => null]);

        $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(
            1,
            'main',
            $this->getUnchangedLanguagesFormData([0]),
            ['errorHandling' => 'NEW1'],
            ['site_errorhandling' => ['NEW1' => ['errorCode' => '404', 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=1']]]
        ));

        self::assertSame(['Configuration updated'], $this->getFlashMessageBodies());
        self::assertSame(
            [['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=1']],
            $this->get(SiteConfiguration::class)->load('main')['errorHandling']
        );
    }

    public static function saveComparesUnresolvedPlaceholdersDataProvider(): array
    {
        return [
            'placeholder kept' => [
                'https://%env(TYPO3_TESTING_SITE_CONFIGURATION_HOST)%/',
                'No changes detected. Your configuration is already up to date.',
            ],
            'placeholder replaced by the value it resolves to' => [
                'https://example.org/',
                'Configuration updated',
            ],
        ];
    }

    #[DataProvider('saveComparesUnresolvedPlaceholdersDataProvider')]
    #[Test]
    public function saveComparesUnresolvedPlaceholders(string $submittedBase, string $expectedMessage): void
    {
        putenv('TYPO3_TESTING_SITE_CONFIGURATION_HOST=example.org');
        $this->writeSiteWithLanguages([0], ['base' => 'https://%env(TYPO3_TESTING_SITE_CONFIGURATION_HOST)%/']);

        $this->get(SiteConfigurationController::class)->saveAction(
            $this->createSaveRequest(1, 'main', $this->getUnchangedLanguagesFormData([0]), ['base' => $submittedBase])
        );
        putenv('TYPO3_TESTING_SITE_CONFIGURATION_HOST');

        self::assertSame([$expectedMessage], $this->getFlashMessageBodies());
        self::assertSame($submittedBase, $this->get(SiteConfiguration::class)->load('main')['base']);
    }

    #[Test]
    public function saveCreatesSiteWithSingleLanguageAsLanguageZero(): void
    {
        $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'new-site', [
            'NEW1' => ['languageId' => 1, 'title' => 'German', 'base' => '/', 'locale' => 'de_DE.UTF-8'],
        ]));

        self::assertSame([0], $this->getStoredLanguageIds('new-site'));
        self::assertSame(['Configuration created'], $this->getFlashMessageBodies());
    }

    #[Test]
    public function saveDoesNotCreateSiteWithoutLanguageZeroAndShowsCreationFormAgain(): void
    {
        $response = $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'new-site', [
            'NEW1' => ['languageId' => 1, 'title' => 'German', 'base' => '/de/', 'locale' => 'de_DE.UTF-8'],
            'NEW2' => ['languageId' => 2, 'title' => 'French', 'base' => '/fr/', 'locale' => 'fr_FR.UTF-8'],
        ]));

        self::assertArrayNotHasKey('new-site', $this->get(SiteConfiguration::class)->resolveAllExistingSitesRaw());
        self::assertSame(['Site configuration not saved'], $this->getFlashMessageTitles());
        $location = $response->getHeaderLine('Location');
        self::assertStringContainsString('pageUid=1', $location);
        self::assertStringNotContainsString('site=', $location);
    }

    public static function saveRefusesInvalidEntryPointsDataProvider(): \Generator
    {
        yield 'malformed site base' => [
            ['base' => '//https:example.com/'],
            [],
            '/',
            'base',
        ];
        yield 'unsupported scheme in site base' => [
            ['base' => 'htttp://example.com/'],
            [],
            '/',
            'base',
        ];
        yield 'malformed site base variant' => [
            ['baseVariants' => 'NEW1'],
            ['site_base_variant' => ['NEW1' => ['base' => '//https:example.ddev.site/', 'condition' => 'applicationContext == "Development"']]],
            '/',
            'baseVariants.0.base',
        ];
        yield 'invalid port in language base' => [
            [],
            [],
            'https://example.com:99999/',
            'languages.0.base',
        ];
    }

    /**
     * @param array<string, string> $siteData
     * @param array<string, array<string, array<string, string>>> $additionalData
     */
    #[DataProvider('saveRefusesInvalidEntryPointsDataProvider')]
    #[Test]
    public function saveRefusesInvalidEntryPoints(array $siteData, array $additionalData, string $languageBase, string $expectedField): void
    {
        $this->writeSiteWithLanguages([0]);

        $response = $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'renamed', [
            0 => ['languageId' => 0, 'title' => 'English', 'base' => $languageBase, 'locale' => 'en_US.UTF-8'],
        ], $siteData, $additionalData));

        self::assertSame(['main'], array_keys($this->get(SiteConfiguration::class)->resolveAllExistingSitesRaw()));
        $configuration = $this->get(SiteConfiguration::class)->load('main');
        self::assertSame('https://example.com/', $configuration['base']);
        self::assertSame('/0/', $configuration['languages'][0]['base']);
        self::assertStringContainsString('site=main', $response->getHeaderLine('Location'));
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame('Site configuration not saved', $messages[0]->getTitle());
        self::assertStringContainsString('"' . $expectedField . '"', $messages[0]->getMessage());
    }

    #[Test]
    public function saveStoresEntryPointsWithEnvironmentPlaceholders(): void
    {
        putenv('TYPO3_TESTING_SITE_CONFIGURATION_HOST=example.org');
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => 'https://%env(TYPO3_TESTING_SITE_CONFIGURATION_HOST)%/',
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ],
        ]);

        $this->get(SiteConfigurationController::class)->saveAction($this->createSaveRequest(1, 'main', [
            0 => ['languageId' => 0, 'title' => 'English', 'base' => '/en/', 'locale' => 'en_US.UTF-8'],
        ], ['base' => 'https://%env(TYPO3_TESTING_SITE_CONFIGURATION_HOST)%/']));
        putenv('TYPO3_TESTING_SITE_CONFIGURATION_HOST');

        self::assertSame(['Configuration updated'], $this->getFlashMessageBodies());
        $configuration = $this->get(SiteConfiguration::class)->load('main');
        self::assertSame('https://%env(TYPO3_TESTING_SITE_CONFIGURATION_HOST)%/', $configuration['base']);
        self::assertSame('/en/', $configuration['languages'][0]['base']);
    }

    #[Test]
    public function detailShowsErrorIfLanguageZeroIsNotConfigured(): void
    {
        $this->writeSiteWithLanguages([1, 2]);

        $response = $this->get(SiteConfigurationController::class)->detailAction($this->createModuleRequest('detail', ['site' => 'main']));

        self::assertStringContainsString('Default language missing', (string)$response->getBody());
    }

    #[Test]
    public function detailShowsNoErrorIfLanguageZeroIsConfigured(): void
    {
        $this->writeSiteWithLanguages([1, 0]);

        $response = $this->get(SiteConfigurationController::class)->detailAction($this->createModuleRequest('detail', ['site' => 'main']));

        self::assertStringNotContainsString('Default language missing', (string)$response->getBody());
    }

    #[Test]
    public function detailDocHeaderContainsReloadButton(): void
    {
        $this->writeSiteWithLanguages([0]);

        $response = $this->get(SiteConfigurationController::class)->detailAction($this->createModuleRequest('detail', ['site' => 'main']));

        self::assertStringContainsString('title="Reload"', (string)$response->getBody());
    }

    #[Test]
    public function editDocHeaderDoesNotContainReloadButton(): void
    {
        $this->writeSiteWithLanguages([0]);

        $response = $this->get(SiteConfigurationController::class)->editAction($this->createModuleRequest('edit', ['site' => 'main']));

        $body = (string)$response->getBody();
        self::assertStringContainsString('name="_savedok"', $body);
        self::assertStringNotContainsString('title="Reload"', $body);
    }

    public static function overviewTilesDataProvider(): array
    {
        return [
            'language 0 not configured first' => [[1, 0], 'Language 0', 'Language 1'],
            'language 0 not configured' => [[1, 2], 'Language 1', 'Language 2'],
        ];
    }

    /**
     * @param list<int> $languageIds
     */
    #[DataProvider('overviewTilesDataProvider')]
    #[Test]
    public function overviewTilesShowDefaultLanguage(array $languageIds, string $expectedLanguageTitle, string $otherLanguageTitle): void
    {
        $this->writeSiteWithLanguages($languageIds);
        $request = $this->createModuleRequest('', []);
        $request = $request->withAttribute(
            'moduleData',
            ModuleData::createFromModule($request->getAttribute('module'), ['viewMode' => SetupModuleViewMode::TILES->value])
        );

        $body = (string)$this->get(SiteConfigurationController::class)->overviewAction($request)->getBody();

        self::assertStringContainsString($expectedLanguageTitle, $body);
        self::assertStringNotContainsString($otherLanguageTitle, $body);
    }

    public static function overviewDataProvider(): array
    {
        return [
            'list without language 0' => [SetupModuleViewMode::LIST, [1, 2], true],
            'list with language 0' => [SetupModuleViewMode::LIST, [1, 0], false],
            'tiles without language 0' => [SetupModuleViewMode::TILES, [1, 2], true],
            'tiles with language 0' => [SetupModuleViewMode::TILES, [1, 0], false],
        ];
    }

    /**
     * @param list<int> $languageIds
     */
    #[DataProvider('overviewDataProvider')]
    #[Test]
    public function overviewShowsErrorOnlyIfLanguageZeroIsNotConfigured(SetupModuleViewMode $viewMode, array $languageIds, bool $expectError): void
    {
        $this->writeSiteWithLanguages($languageIds);
        $request = $this->createModuleRequest('', []);
        $request = $request->withAttribute(
            'moduleData',
            ModuleData::createFromModule($request->getAttribute('module'), ['viewMode' => $viewMode->value])
        );

        $body = (string)$this->get(SiteConfigurationController::class)->overviewAction($request)->getBody();

        self::assertStringContainsString('https://example.com/', $body);
        self::assertSame($expectError, str_contains($body, 'Default language missing'));
    }

    /**
     * @param list<int> $languageIds
     * @param array<string, mixed> $additionalConfiguration
     */
    private function writeSiteWithLanguages(array $languageIds, array $additionalConfiguration = []): void
    {
        $languages = [];
        foreach ($languageIds as $languageId) {
            $languages[] = [
                'languageId' => $languageId,
                'title' => 'Language ' . $languageId,
                'base' => '/' . $languageId . '/',
                'locale' => 'en_US.UTF-8',
                'flag' => 'us',
            ];
        }
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'languages' => $languages,
            ...$additionalConfiguration,
        ]);
    }

    /**
     * Form data matching writeSiteWithLanguages(), submitted as strings like in the browser.
     *
     * @param list<int> $languageIds
     * @return array<int, array<string, string>>
     */
    private function getUnchangedLanguagesFormData(array $languageIds): array
    {
        $languages = [];
        foreach ($languageIds as $index => $languageId) {
            $languages[$index] = [
                'languageId' => (string)$languageId,
                'title' => 'Language ' . $languageId,
                'base' => '/' . $languageId . '/',
                'locale' => 'en_US.UTF-8',
                'flag' => 'us',
            ];
        }
        return $languages;
    }

    /**
     * Writing the site configuration drops comments, so the comment shows whether the file was written.
     */
    private function appendCommentToSiteConfiguration(string $siteIdentifier): string
    {
        $configFile = $this->instancePath . '/typo3conf/sites/' . $siteIdentifier . '/config.yaml';
        file_put_contents($configFile, '# untouched', FILE_APPEND);
        return $configFile;
    }

    /**
     * @return list<int>
     */
    private function getStoredLanguageIds(string $siteIdentifier): array
    {
        $configuration = $this->get(SiteConfiguration::class)->load($siteIdentifier);
        return array_map(static fn(array $language): int => (int)$language['languageId'], $configuration['languages']);
    }

    /**
     * @return list<string>
     */
    private function getFlashMessageTitles(): array
    {
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        return array_map(static fn(FlashMessage $message): string => $message->getTitle(), $messages);
    }

    /**
     * @return list<string>
     */
    private function getFlashMessageBodies(): array
    {
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessages();
        return array_map(static fn(FlashMessage $message): string => $message->getMessage(), $messages);
    }

    /**
     * @param array<int|string, array<string, int|string>> $siteLanguages
     * @param array<string, string> $siteData
     * @param array<string, array<string, array<string, string>>> $additionalData
     */
    private function createSaveRequest(int $rootPageId, string $siteIdentifier, array $siteLanguages, array $siteData = [], array $additionalData = []): ServerRequestInterface
    {
        return $this->createModuleRequest('save', [])
            ->withMethod('POST')
            ->withParsedBody([
                '_savedok' => '1',
                'rootPageId' => (string)$rootPageId,
                'data' => [
                    'site' => [
                        $rootPageId => [
                            'identifier' => $siteIdentifier,
                            'base' => 'https://example.com/',
                            'languages' => implode(',', array_keys($siteLanguages)),
                            ...$siteData,
                        ],
                    ],
                    'site_language' => $siteLanguages,
                    ...$additionalData,
                ],
            ]);
    }

    /**
     * @param array<string, string> $queryParams
     */
    private function createModuleRequest(string $action, array $queryParams): ServerRequestInterface
    {
        $module = $this->get(ModuleProvider::class)->getModule('site_configuration', $GLOBALS['BE_USER']);
        $path = '/module/site/configuration' . ($action !== '' ? '/' . $action : '');
        $route = new Route($path, [
            '_identifier' => 'site_configuration' . ($action !== '' ? '.' . $action : ''),
            'module' => $module,
        ]);
        $request = new ServerRequest('https://example.com/typo3' . $path)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $route)
            ->withAttribute('routing', new RouteResult($route))
            ->withAttribute('module', $module)
            ->withQueryParams($queryParams);

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
