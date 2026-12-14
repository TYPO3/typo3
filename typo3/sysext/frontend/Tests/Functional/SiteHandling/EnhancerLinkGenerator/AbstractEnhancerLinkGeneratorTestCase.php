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

namespace TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\EnhancerLinkGenerator;

use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\AbstractTestCase;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Fixtures\LinkHandlingController;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\Builder;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\LanguageContext;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\TestSet;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\Scenario\DataHandlerWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\Internal\ArrayValueInstruction;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

abstract class AbstractEnhancerLinkGeneratorTestCase extends AbstractTestCase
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
            $this->setUpFrontendRootPage(1000, ['EXT:frontend/Tests/Functional/SiteHandling/Fixtures/LinkGenerator.typoscript'], ['title' => 'ACME Root']);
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
            $configuration = ['Enhancer' => $builder->compileEnhancerConfiguration($testSet)];
            if ($withPageType) {
                $configuration['PageType'] = $builder->compilePageTypeConfiguration($testSet);
            }
            $key = serialize($configuration);
            $groups[$key] ??= [$configuration, []];
            $groups[$key][1][$name] = $testSet;
        }
        $result = [];
        foreach ($groups as [$configuration, $testSets]) {
            $result[array_key_first($testSets) . ' (' . count($testSets) . ' links)'] = [$configuration, $testSets];
        }
        return $result;
    }

    /**
     * @param array<string, TestSet> $testSets
     */
    protected function assertGeneratedUris(array $configuration, array $testSets, bool|callable $strict = true): void
    {
        $this->mergeSiteConfiguration('acme-com', ['routeEnhancers' => $configuration]);
        $this->mergeSiteConfiguration('archive-acme-com', ['routeEnhancers' => $configuration]);

        $builder = Builder::create();
        $links = [];
        foreach ($testSets as $name => $testSet) {
            /** @var LanguageContext $languageContext */
            $languageContext = $testSet->getSingleApplicable(LanguageContext::class);
            $links[$name] = $this->createTypoLinkUrlInstruction([
                'parameter' => $testSet->getTargetPageId(),
                'language' => $languageContext->getLanguageId(),
                'additionalParams' => $builder->compileGenerateParameters($testSet),
                'forceAbsoluteUrl' => 1,
            ])->getArray();
        }
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.us/')
                ->withPageId(1100)
                ->withInstructions([
                    new ArrayValueInstruction(LinkHandlingController::class)->withArray(['links' => $links]),
                ])
        );

        $actual = json_decode((string)$response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        foreach ($testSets as $name => $testSet) {
            $expectation = $builder->compileUrl($testSet);
            if (is_bool($strict) ? $strict : $strict($testSet)) {
                self::assertSame($expectation, $actual[$name], $name);
            } else {
                self::assertStringStartsWith($expectation, $actual[$name], $name);
            }
        }
    }
}
