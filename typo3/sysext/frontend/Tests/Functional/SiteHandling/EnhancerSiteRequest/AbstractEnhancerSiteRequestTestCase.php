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

namespace TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\EnhancerSiteRequest;

use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\AbstractTestCase;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\Builder;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\ExceptionExpectation;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\LanguageContext;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\TestSet;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

abstract class AbstractEnhancerSiteRequestTestCase extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1000, 'https://acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://acme.us/'),
                $this->buildLanguageConfiguration('FR', 'https://acme.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://acme.ca/', ['FR', 'EN']),
            ]
        );

        $this->writeSiteConfiguration(
            'archive-acme-com',
            $this->buildSiteConfiguration(3000, 'https://archive.acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('FR', 'https://archive.acme.com/fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://archive.acme.com/ca/', ['FR', 'EN']),
            ]
        );

        $this->withDatabaseSnapshot(function () {
            $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
            $backendUser = $this->setUpBackendUser(1);
            $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
            $scenarioFile = __DIR__ . '/../Fixtures/SlugScenario.yaml';
            $factory = DataHandlerFactory::fromYamlFile($scenarioFile);
            $writer = DataHandlerWriter::withBackendUser($backendUser);
            $writer->invokeFactory($factory);
            static::failIfArrayIsNotEmpty($writer->getErrors());
            $this->setUpFrontendRootPage(1000, ['EXT:frontend/Tests/Functional/SiteHandling/Fixtures/LinkRequest.typoscript'], ['title' => 'ACME Root']);
            $this->setUpFrontendRootPage(3000, ['EXT:frontend/Tests/Functional/SiteHandling/Fixtures/LinkRequest.typoscript'], ['title' => 'ACME Archive']);
        });
    }

    /**
     * @param array<string, array{TestSet}> $cases
     * @return array<string, array{array, array<string, TestSet>}>
     */
    protected static function groupByRouteEnhancers(array $cases, bool $withPageType = false): array
    {
        $builder = Builder::create();
        $groups = [];
        foreach ($cases as $name => [$testSet]) {
            $configuration = [];
            if ($withPageType) {
                $configuration['PageType'] = $builder->compilePageTypeConfiguration($testSet);
            }
            $enhancer = $builder->compileEnhancerConfiguration($testSet);
            if (!$withPageType || $enhancer) {
                $configuration['Enhancer'] = $enhancer;
            }
            $key = serialize($configuration);
            $groups[$key] ??= [$configuration, []];
            $groups[$key][1][$name] = $testSet;
        }
        $result = [];
        foreach ($groups as [$configuration, $testSets]) {
            $result[array_key_first($testSets) . ' (' . count($testSets) . ' requests)'] = [$configuration, $testSets];
        }
        return $result;
    }

    /**
     * @param array<string, TestSet> $testSets
     */
    protected function assertPageArgumentsEquals(array $configuration, array $testSets): void
    {
        $this->mergeSiteConfiguration('acme-com', ['routeEnhancers' => $configuration]);
        $this->mergeSiteConfiguration('archive-acme-com', ['routeEnhancers' => $configuration]);

        $builder = Builder::create();
        foreach ($testSets as $name => $testSet) {
            $targetUri = $builder->compileUrl($testSet);
            $response = $this->executeFrontendSubRequest(new InternalRequest($targetUri), null, true);
            /** @var ExceptionExpectation|null $exceptionDeclaration */
            $exceptionDeclaration = $testSet->getSingleApplicable(ExceptionExpectation::class);
            if ($exceptionDeclaration !== null) {
                self::assertSame(404, $response->getStatusCode(), $name);
                self::assertStringContainsString(htmlspecialchars($exceptionDeclaration->getMessage()), (string)$response->getBody(), $name);
                continue;
            }

            /** @var LanguageContext $languageContext */
            $languageContext = $testSet->getSingleApplicable(LanguageContext::class);
            $expectation = $builder->compileResolveArguments($testSet);
            $expectation['pageId'] = $testSet->getTargetPageId();
            if (!isset($configuration['PageType'])) {
                self::assertSame(200, $response->getStatusCode(), $name);
                $expectation['pageType'] = '0';
            }
            $expectation['languageId'] = $languageContext->getLanguageId();
            $expectation['requestQueryParams'] = array_replace_recursive(
                $expectation['dynamicArguments'],
                $expectation['staticArguments']
            );
            self::assertEquals($expectation, json_decode((string)$response->getBody(), true), $name);
        }
    }
}
