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

namespace TYPO3\CMS\Core\Tests\Functional\TypoScript;

use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScriptFactory;
use TYPO3\CMS\Core\TypoScript\IncludeTree\SysTemplateTreeBuilder;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\ConditionVerdictAwareIncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\IncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\Tokenizer\LossyTokenizer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FrontendTypoScriptFactorySiteTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/TypoScript/Fixtures/Extensions/test_site_set',
    ];

    protected array $configurationToUseInTestInstance = [
        'FE' => [
            'cacheHash' => [
                'excludedParameters' => ['variant'],
            ],
        ],
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    // Pages are served from the page cache as in production, testing-framework sets it to NullBackend by default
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
        // The typoscript cache is file based and survives between the tests of this class
        $this->get(CacheManager::class)->flushCaches();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendTypoScriptFactorySite/pages.csv');
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, '/') + ['settings' => ['testSettings' => ['value' => 'first']]],
        );
    }

    /**
     * The site is the TypoScript root: its constants come from the
     * site template node, which carries the site settings.
     */
    #[Test]
    public function changedSiteSettingsAreRenderedForSiteTypoScript(): void
    {
        copy(
            __DIR__ . '/Fixtures/FrontendTypoScriptFactorySite/setup.typoscript',
            Environment::getConfigPath() . '/sites/website-local/setup.typoscript'
        );
        $this->assertSettingsChangeIsRendered();
    }

    /**
     * A sys_template record with the clear flag set is the TypoScript root:
     * the site settings are added to the constants of that record's node.
     */
    #[Test]
    public function changedSiteSettingsAreRenderedForSysTemplate(): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:core/Tests/Functional/TypoScript/Fixtures/FrontendTypoScriptFactorySite/setup.typoscript']);
        $this->assertSettingsChangeIsRendered();
    }

    /**
     * The constants.typoscript and setup.typoscript files of the site are part of the
     * site configuration and reach the frontend the same way the settings do.
     */
    #[Test]
    public function changedSiteTypoScriptIsRendered(): void
    {
        $siteDirectory = Environment::getConfigPath() . '/sites/website-local/';
        file_put_contents($siteDirectory . 'constants.typoscript', 'siteConstant = first');
        file_put_contents($siteDirectory . 'setup.typoscript', "page = PAGE\npage.10 = TEXT\npage.10.value = Site constant: {\$siteConstant}\n");
        self::assertStringContainsString('Site constant: first', $this->renderPage());

        file_put_contents($siteDirectory . 'constants.typoscript', 'siteConstant = second');
        $this->flushSystemCaches();
        self::assertStringContainsString('Site constant: second', $this->renderPage());

        file_put_contents(
            $siteDirectory . 'setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = Changed setup: {\$siteConstant}\n"
            . "[\"{\$siteConstant}\" == \"second\"]\npage.20 = TEXT\npage.20.value = , condition met\n[END]\n"
        );
        $this->flushSystemCaches();
        self::assertStringContainsString('Changed setup: second, condition met', $this->renderPage());
    }

    /**
     * The settings editor writes settings.yaml and flushes the code cache only.
     */
    #[Test]
    public function settingsSavedInTheSettingsEditorAreRendered(): void
    {
        copy(
            __DIR__ . '/Fixtures/FrontendTypoScriptFactorySite/setup.typoscript',
            Environment::getConfigPath() . '/sites/website-local/setup.typoscript'
        );
        self::assertStringContainsString('Constant: first', $this->renderPage());

        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('website-local');
        $this->get(SiteSettingsService::class)->writeSettings($site, ['testSettings' => ['value' => 'changed']]);
        $this->get(SiteFinder::class)->getAllSites(false);
        self::assertStringContainsString('Constant: changed', $this->renderPage());
    }

    /**
     * A set without settings changes neither the settings nor the TypoScript files of the site.
     */
    #[Test]
    public function setAddedToTheSiteIsRendered(): void
    {
        file_put_contents(
            Environment::getConfigPath() . '/sites/website-local/setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = Site TypoScript\n"
        );
        $body = $this->renderPage();
        self::assertStringContainsString('Site TypoScript', $body);
        self::assertStringNotContainsString('set included', $body);

        $configuration = $this->get(SiteFinder::class)->getSiteByIdentifier('website-local')->getRawConfiguration();
        $configuration = array_intersect_key($configuration, array_flip(['rootPageId', 'base', 'settings']));
        $this->get(SiteWriter::class)->write('website-local', $configuration + ['dependencies' => ['typo3tests/without-settings']]);
        self::assertStringContainsString('Site TypoScript, set included', $this->renderPage());
    }

    /**
     * A condition the site TypoScript gains has to be part of the condition list, as that
     * list is what separates the page cache entries of the two variants of the page.
     */
    #[Test]
    public function conditionAddedToSiteTypoScriptVariesThePageCache(): void
    {
        $siteDirectory = Environment::getConfigPath() . '/sites/website-local/';
        file_put_contents($siteDirectory . 'setup.typoscript', "page = PAGE\npage.10 = TEXT\npage.10.value = Plain page\n");
        self::assertStringContainsString('Plain page', $this->renderPage());

        file_put_contents(
            $siteDirectory . 'setup.typoscript',
            "page = PAGE\npage.10 = TEXT\npage.10.value = Variant: default\n"
            . "[traverse(request.getQueryParams(), 'variant') == 'special']\npage.10.value = Variant: special\n[END]\n"
        );
        $this->flushSystemCaches();
        self::assertStringContainsString('Variant: default', $this->renderPage());
        self::assertStringContainsString('Variant: special', $this->renderPage(['variant' => 'special']));
    }

    /**
     * The factory is not a public service, extensions instantiate it
     * with the constructor arguments it had up to TYPO3 v14.3.14.
     */
    #[Test]
    public function factoryCanBeInstantiatedWithoutSiteTypoScriptHashCalculator(): void
    {
        copy(
            __DIR__ . '/Fixtures/FrontendTypoScriptFactorySite/setup.typoscript',
            Environment::getConfigPath() . '/sites/website-local/setup.typoscript'
        );
        $this->flushSystemCaches();
        $subject = GeneralUtility::makeInstance(
            FrontendTypoScriptFactory::class,
            $this->get(ContainerInterface::class),
            $this->get(EventDispatcherInterface::class),
            $this->get(SysTemplateTreeBuilder::class),
            new LossyTokenizer(),
            new IncludeTreeTraverser(),
            new ConditionVerdictAwareIncludeTreeTraverser(),
        );
        /** @var PhpFrontend $typoScriptCache */
        $typoScriptCache = $this->get(CacheManager::class)->getCache('typoscript');

        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('website-local');
        $frontendTypoScript = $subject->createSettingsAndSetupConditions($site, [], [], $typoScriptCache);
        self::assertSame('first', $frontendTypoScript->getFlatSettings()['testSettings.value']);

        $this->deploySettingsValue('changed');
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('website-local');
        $frontendTypoScript = $subject->createSettingsAndSetupConditions($site, [], [], $typoScriptCache);
        self::assertSame('changed', $frontendTypoScript->getFlatSettings()['testSettings.value']);
    }

    private function assertSettingsChangeIsRendered(): void
    {
        $body = $this->renderPage();
        self::assertStringContainsString('Constant: first', $body);
        self::assertStringNotContainsString('condition met', $body);

        // Only the constant changes, the condition verdict stays the same
        $this->deploySettingsValue('changed');
        $body = $this->renderPage();
        self::assertStringContainsString('Constant: changed', $body);
        self::assertStringNotContainsString('condition met', $body);

        $this->deploySettingsValue('second');
        self::assertStringContainsString('Constant: second, condition met', $this->renderPage());
    }

    private function deploySettingsValue(string $value): void
    {
        $this->get(SiteWriter::class)->writeSettings('website-local', ['testSettings' => ['value' => $value]]);
        $this->flushSystemCaches();
    }

    /**
     * What a deployment does when it flushes the system caches only: the site
     * configuration is read again, the typoscript cache stays warm.
     */
    private function flushSystemCaches(): void
    {
        $this->get(CacheManager::class)->flushCachesInGroup('system');
        $this->get(SiteFinder::class)->getAllSites(false);
    }

    private function renderPage(array $queryParameters = []): string
    {
        $request = new InternalRequest();
        $request = $request->withPageId(1)->withQueryParameters($queryParameters);
        return (string)$this->executeFrontendSubRequest($request)->getBody();
    }
}
