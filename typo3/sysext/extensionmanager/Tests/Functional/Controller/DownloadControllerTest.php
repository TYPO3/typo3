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

namespace TYPO3\CMS\Extensionmanager\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extensionmanager\Controller\DownloadController;
use TYPO3\CMS\Extensionmanager\Tests\Functional\Fixtures\TerApiFake;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DownloadControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'extensionmanager',
        'impexp',
    ];

    /**
     * Packages are resolved from TER live unless the Extension Manager is
     * offline; a test must not depend on the network being there.
     */
    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'extensionmanager' => [
                'offlineMode' => '1',
            ],
        ],
    ];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = TerApiFake::cacheConfiguration();
        parent::setUp();
        TerApiFake::register([]);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function checkDependenciesActionRendersVersionOfDependencyToBeDownloadedFromRemote(): void
    {
        TerApiFake::register([
            'ext_with_dependency' => [
                ['number' => '2.0.0', 'dependencies' => ['ext_dependency' => '>=1.0.0 <=1.99.99']],
            ],
            'ext_dependency' => [
                ['number' => '1.0.0'],
            ],
        ]);

        $request = $this->createCheckDependenciesRequest(
            ['packageKey' => 'ext_with_dependency', 'version' => '2.0.0', 'remote' => 'ter']
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($result['hasDependencies']);
        self::assertFalse($result['hasErrors']);
        self::assertStringContainsString('ext_dependency (new version 1.0.0)', $result['message']);
        self::assertSame('1.0.0', $result['dependencies']['download']['ext_dependency']['version']);
        // The follow-up action is addressed by the full package identity.
        parse_str((string)parse_url($result['url'], PHP_URL_QUERY), $queryParameters);
        self::assertSame(
            ['packageKey' => 'ext_with_dependency', 'version' => '2.0.0', 'remote' => 'ter'],
            $queryParameters['identifier']
        );
    }

    public static function incompleteIdentifierProvider(): array
    {
        return [
            'empty packageKey' => [['packageKey' => '', 'version' => '1.0.0', 'remote' => 'ter']],
            'empty version' => [['packageKey' => 'ext_dependency', 'version' => '', 'remote' => 'ter']],
            'empty remote' => [['packageKey' => 'ext_dependency', 'version' => '1.0.0', 'remote' => '']],
            'missing packageKey' => [['version' => '1.0.0', 'remote' => 'ter']],
            'missing version' => [['packageKey' => 'ext_dependency', 'remote' => 'ter']],
            'missing remote' => [['packageKey' => 'ext_dependency', 'version' => '1.0.0']],
        ];
    }

    #[Test]
    #[DataProvider('incompleteIdentifierProvider')]
    public function checkDependenciesActionRejectsIncompleteIdentifier(array $identifier): void
    {
        TerApiFake::register(['ext_dependency' => [['number' => '1.0.0']]]);

        $request = $this->createCheckDependenciesRequest($identifier);
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        self::assertSame(400, $response->getStatusCode());
    }

    /**
     * A version shown in the list may be gone from TER by the time it is
     * installed. The answer has to tell the user.
     */
    #[Test]
    public function checkDependenciesActionReportsAPackageUnknownToTer(): void
    {
        TerApiFake::register([]);

        $request = $this->createCheckDependenciesRequest(
            ['packageKey' => 'ext_dependency', 'version' => '1.0.0', 'remote' => 'ter']
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        self::assertSame(200, $response->getStatusCode());
        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($result['hasErrors']);
        self::assertFalse($result['hasDependencies']);
        self::assertNotSame('', $result['title']);
        self::assertStringContainsString('"ext_dependency" in version "1.0.0"', $result['message']);
    }

    #[Test]
    public function checkDependenciesActionReportsAnUnreachableTer(): void
    {
        TerApiFake::register([], true);

        $request = $this->createCheckDependenciesRequest(
            ['packageKey' => 'ext_dependency', 'version' => '1.0.0', 'remote' => 'ter']
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        self::assertSame(200, $response->getStatusCode());
        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($result['hasErrors']);
        self::assertStringContainsString('answered with status 503', $result['message']);
    }

    #[Test]
    public function checkDependenciesActionAnswersAFailedDependencyCheckWithATitledError(): void
    {
        // TER answers for the package, but fails when asked about its dependency
        TerApiFake::register(
            [
                'ext_with_dependency' => [
                    ['number' => '2.0.0', 'dependencies' => ['ext_dependency' => '>=1.0.0 <=1.99.99']],
                ],
            ],
            false,
            ['ext_dependency']
        );

        $request = $this->createCheckDependenciesRequest(
            ['packageKey' => 'ext_with_dependency', 'version' => '2.0.0', 'remote' => 'ter']
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($result['hasErrors']);
        self::assertStringContainsString('answered with status 503', $result['message']);
        self::assertSame('Dependencies could not be resolved', $result['title']);
    }

    #[Test]
    public function checkDistributionDependenciesActionReportsAPackageUnknownToTer(): void
    {
        TerApiFake::register([]);

        $request = $this->createDownloadRequest(
            'checkDistributionDependencies',
            ['packageKey' => 'ext_distribution', 'version' => '1.0.0', 'remote' => 'ter'],
            'POST'
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        self::assertSame(200, $response->getStatusCode());
        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($result['installed']);
        self::assertFalse($result['hasDependencyErrors']);
        self::assertStringContainsString('"ext_distribution" in version "1.0.0"', $result['error']);
    }

    #[Test]
    public function installDistributionActionReportsAPackageUnknownToTer(): void
    {
        TerApiFake::register([]);

        $request = $this->createDownloadRequest(
            'installDistribution',
            ['packageKey' => 'ext_distribution', 'version' => '1.0.0', 'remote' => 'ter'],
            'POST'
        );
        $response = $this->get(DownloadController::class)->processRequest(new Request($request));

        self::assertSame(200, $response->getStatusCode());
        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($result['success']);
        self::assertStringContainsString('"ext_distribution" in version "1.0.0"', $result['error']);
    }

    /**
     * @param array{packageKey?: string, version?: string, remote?: string} $identifier
     */
    private function createCheckDependenciesRequest(array $identifier): ServerRequest
    {
        return $this->createDownloadRequest('checkDependencies', $identifier);
    }

    /**
     * @param array{packageKey?: string, version?: string, remote?: string} $identifier
     */
    private function createDownloadRequest(string $actionName, array $identifier, string $method = 'GET'): ServerRequest
    {
        $extbaseRequestParameters = new ExtbaseRequestParameters();
        $extbaseRequestParameters->setPluginName('extensionmanager');
        $extbaseRequestParameters->setControllerExtensionName('Extensionmanager');
        $extbaseRequestParameters->setControllerName('Download');
        $extbaseRequestParameters->setControllerActionName($actionName);
        $extbaseRequestParameters->setFormat('json');
        $extbaseRequestParameters->setArgument('identifier', $identifier);
        $request = new ServerRequest('https://example.com/typo3/module/extensions', $method)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('extbase', $extbaseRequestParameters)
            ->withAttribute('moduleData', new ModuleData('extensionmanager', []))
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute(
                'route',
                new Route(
                    '/module/extensions',
                    [
                        'packageName' => 'typo3/cms-extensionmanager',
                        '_identifier' => 'extensionmanager',
                    ]
                )
            );
        // ConfigurationManager is injected into the controller (DI) but needs a request.
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $request;
    }
}
