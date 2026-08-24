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

namespace TYPO3\CMS\Core\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Package\Cache\PackageDependentCacheIdentifier;
use TYPO3\CMS\Core\Settings\SettingsFactory;
use TYPO3\CMS\Core\Settings\SettingsTypeRegistry;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteSettingsFactory;
use TYPO3\CMS\Core\TypoScript\SiteTypoScriptHashCalculator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteConfigurationTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private SiteConfiguration $siteConfiguration;

    /**
     * store temporarily used files here
     * will be removed after each test
     */
    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();
        // The unique sub directory keeps the files of other test cases, which use
        // the same root, out of the cleanup below.
        $basePath = Environment::getVarPath() . '/tests/unit/' . StringUtility::getUniqueId('siteConfiguration_');
        $this->fixturePath = $basePath . '/fixture/config/sites';
        if (!file_exists($this->fixturePath)) {
            GeneralUtility::mkdir_deep($this->fixturePath);
        }
        $this->testFilesToDelete[] = $basePath;
        $this->siteConfiguration = $this->createSiteConfiguration();
    }

    private function createSiteConfiguration(
        LoggerInterface $logger = new NullLogger(),
        EventDispatcherInterface $eventDispatcher = new NoopEventDispatcher(),
    ): SiteConfiguration {
        $setRegistry = self::createStub(SetRegistry::class);
        $packageDependentCacheIdentifier = self::createStub(PackageDependentCacheIdentifier::class);
        $settingsTypeRegistry = new SettingsTypeRegistry(self::createStub(ServiceLocator::class));
        $settingsFactory = new SettingsFactory($settingsTypeRegistry);
        return new SiteConfiguration(
            $this->fixturePath,
            new SiteSettingsFactory($this->fixturePath, $setRegistry, $settingsTypeRegistry, $settingsFactory, $this->createMock(YamlFileLoader::class), new NullFrontend('test'), $packageDependentCacheIdentifier),
            $setRegistry,
            $eventDispatcher,
            new NullFrontend('test'),
            new YamlFileLoader(self::createStub(LoggerInterface::class)),
            new NullFrontend('test'),
            $logger,
            new SiteTypoScriptHashCalculator(),
        );
    }

    private function writeSiteConfigurationFile(string $identifier, string $contents): void
    {
        GeneralUtility::mkdir($this->fixturePath . '/' . $identifier);
        GeneralUtility::writeFile($this->fixturePath . '/' . $identifier . '/config.yaml', $contents, true);
    }

    #[Test]
    public function resolveAllExistingSitesReturnsEmptyArrayForNoSiteConfigsFound(): void
    {
        self::assertEmpty($this->siteConfiguration->resolveAllExistingSites());
    }

    #[Test]
    public function resolveAllExistingSitesReadsConfiguration(): void
    {
        $configuration = [
            'rootPageId' => 42,
            'base' => 'https://example.com',
        ];
        $yamlFileContents = Yaml::dump($configuration, 99, 2);
        GeneralUtility::mkdir($this->fixturePath . '/home');
        GeneralUtility::writeFile($this->fixturePath . '/home/config.yaml', $yamlFileContents, true);
        $sites = $this->siteConfiguration->resolveAllExistingSites();
        self::assertCount(1, $sites);
        $currentSite = current($sites);
        self::assertSame(42, $currentSite->getRootPageId());
        self::assertEquals(new Uri('https://example.com'), $currentSite->getBase());
    }

    #[Test]
    public function resolveAllExistingSitesReadsConfigurationWithNumericIdentifier(): void
    {
        $configuration = [
            'rootPageId' => 42,
            'base' => 'https://example.com',
        ];
        $yamlFileContents = Yaml::dump($configuration, 99, 2);
        GeneralUtility::mkdir($this->fixturePath . '/123');
        GeneralUtility::writeFile($this->fixturePath . '/123/config.yaml', $yamlFileContents, true);
        $sites = $this->siteConfiguration->resolveAllExistingSites();
        self::assertCount(1, $sites);
        $currentSite = current($sites);
        self::assertSame('123', $currentSite->getIdentifier());
    }

    #[Test]
    public function resolveAllExistingSitesRawReadsConfigurationWithNumericIdentifier(): void
    {
        $configuration = [
            'rootPageId' => 42,
            'base' => 'https://example.com',
        ];
        $yamlFileContents = Yaml::dump($configuration, 99, 2);
        GeneralUtility::mkdir($this->fixturePath . '/123');
        GeneralUtility::writeFile($this->fixturePath . '/123/config.yaml', $yamlFileContents, true);
        $sites = $this->siteConfiguration->resolveAllExistingSitesRaw();
        self::assertCount(1, $sites);
        $currentSite = current($sites);
        self::assertSame('123', $currentSite->getIdentifier());
    }

    #[Test]
    public function invalidSitesAreLoggedWhenResolvedForTheCache(): void
    {
        $logger = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'identifier' => $context['identifier'] ?? null];
            }
        };
        $this->writeSiteConfigurationFile('malformed-base', Yaml::dump(['rootPageId' => 42, 'base' => 'https:///'], 99, 2));
        $this->writeSiteConfigurationFile('broken-yaml', "rootPageId: [\n");

        $this->createSiteConfiguration($logger)->resolveAllExistingSites();

        self::assertEqualsCanonicalizing(
            [
                ['level' => 'warning', 'identifier' => 'malformed-base'],
                ['level' => 'warning', 'identifier' => 'broken-yaml'],
            ],
            $logger->records
        );
    }

    #[Test]
    public function exceptionOfSiteConfigurationLoadedEventListenerIsNotCollectedAsInvalidSite(): void
    {
        $this->writeSiteConfigurationFile('home', Yaml::dump(['rootPageId' => 42, 'base' => 'https://example.com/'], 99, 2));
        $eventDispatcher = new class implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                throw new \RuntimeException('Listener failed', 1792566677);
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1792566677);
        $this->createSiteConfiguration(eventDispatcher: $eventDispatcher)->resolveAllExistingSites();
    }
}
