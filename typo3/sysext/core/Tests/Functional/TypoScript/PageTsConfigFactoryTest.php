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
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Core\TypoScript\UserTsConfigFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests PageTsConfigFactory and indirectly IncludeTree/TsConfigTreeBuilder
 */
final class PageTsConfigFactoryTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    /**
     * @var array Used by buildDefaultLanguageConfiguration() of SiteBasedTestTrait
     */
    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_typoscript_pagetsconfigfactory',
    ];

    #[Test]
    public function pageTsConfigLoadsFromPagesTsconfigTestExtensionConfigurationFile(): void
    {
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create([], new NullSite());
        self::assertSame('loadedFromTestExtensionConfigurationPageTsConfig', $pageTsConfig->getPageTsConfigArray()['loadedFromTestExtensionConfigurationPageTsConfig']);
        // Verify relative includes are resolved as well.
        self::assertSame('loadedFromRelativeIncludeTarget20', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget20']);
        self::assertSame('loadedFromRelativeIncludeTarget20Sub', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget20Sub']);
        self::assertSame('loadedFromRelativeIncludeTarget22', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget22']);
        self::assertSame('loadedFromRelativeIncludeTarget23', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget23']);
        // 24 is a relative include with path traversal and not allowed to be loaded.
        self::assertArrayNotHasKey('loadedFromRelativeIncludeTarget24', $pageTsConfig->getPageTsConfigArray());
    }

    #[Test]
    public function pageTsConfigConditionOnTreeDoesNotCrashWithEmptyRootline(): void
    {
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create([], new NullSite());
        self::assertSame('matched', $pageTsConfig->getPageTsConfigArray()['conditionOnEmptyRootlineMatches'] ?? null);
    }

    #[Test]
    public function pageTsConfigLoadsFromSiteSetPagesTsconfig(): void
    {
        $rootLine = [
            [
                'uid' => 1,
            ],
        ];
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ],
            [],
            [
                'typo3tests/set-with-pagets-config',
            ],
        );
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, $site);
        self::assertSame('loadedFromSiteSetPageTsConfig', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetPageTsConfig'] ?? '');
        // Verify relative includes are resolved as well.
        self::assertSame('loadedFromSiteSetRelativeIncludeTarget20', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetRelativeIncludeTarget20'] ?? '');
        self::assertSame('loadedFromSiteSetRelativeIncludeTarget20Sub', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetRelativeIncludeTarget20Sub'] ?? '');
        self::assertSame('loadedFromSiteSetRelativeIncludeTarget22', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetRelativeIncludeTarget22'] ?? '');
        self::assertSame('loadedFromSiteSetRelativeIncludeTarget23', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetRelativeIncludeTarget23'] ?? '');
        // 24 is a relative include with path traversal and not allowed to be loaded.
        self::assertArrayNotHasKey('loadedFromSiteSetRelativeIncludeTarget24', $pageTsConfig->getPageTsConfigArray());
    }

    #[Test]
    public function pageTsConfigLoadsFromSiteWithDotInIdentifier(): void
    {
        $rootLine = [
            [
                'uid' => 1,
            ],
        ];
        $this->writeSiteConfiguration(
            'test.site',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ],
            [],
            [
                'typo3tests/set-with-pagets-config',
            ],
        );
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, $site);
        self::assertSame('loadedFromSiteSetPageTsConfig', $pageTsConfig->getPageTsConfigArray()['loadedFromSiteSetPageTsConfig'] ?? '');
    }

    #[Test]
    public function pageTsConfigLoadsFromPageRecordTsconfigField(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'loadedFromTsConfigField = loadedFromTsConfigField',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite());
        self::assertSame('loadedFromTsConfigField', $pageTsConfig->getPageTsConfigArray()['loadedFromTsConfigField']);
    }

    #[Test]
    public function pageTsConfigLoadsRelativeTargets(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => '@import \'EXT:test_typoscript_pagetsconfigfactory/Configuration/TsConfig/Relative/includes.tsconfig\'',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite());
        self::assertSame('loadedFromRelativeIncludeTarget10', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget10']);
        self::assertSame('loadedFromRelativeIncludeTarget10Sub', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget10Sub']);
        self::assertSame('loadedFromRelativeIncludeTarget11', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget11']);
        self::assertSame('loadedFromRelativeIncludeTarget12', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget12']);
        self::assertSame('loadedFromRelativeIncludeTarget13', $pageTsConfig->getPageTsConfigArray()['loadedFromRelativeIncludeTarget13']);
        // 14 is a relative include with path traversal and not allowed to be loaded.
        self::assertArrayNotHasKey('loadedFromRelativeIncludeTarget14', $pageTsConfig->getPageTsConfigArray());
    }

    #[Test]
    public function pageTsConfigLoadsFromWildcardAtImportWithTsconfigSuffix(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => '@import \'EXT:test_typoscript_pagetsconfigfactory/Configuration/TsConfig/*.tsconfig\'',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite());
        self::assertSame('loadedFromTsconfigIncludesWithTsconfigSuffix', $pageTsConfig->getPageTsConfigArray()['loadedFromTsconfigIncludesWithTsconfigSuffix']);
    }

    #[Test]
    public function pageTsConfigLoadsFromWildcardAtImportWithTypoScriptSuffix(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => '@import \'EXT:test_typoscript_pagetsconfigfactory/Configuration/TsConfig/*.typoscript\'',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite());
        self::assertSame('loadedFromTsconfigIncludesWithTyposcriptSuffix', $pageTsConfig->getPageTsConfigArray()['loadedFromTsconfigIncludesWithTyposcriptSuffix']);
    }

    #[Test]
    public function pageTsConfigLoadsFromPageRecordTsconfigFieldOverridesByLowerLevel(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'loadedFromTsConfigField1 = loadedFromTsConfigField1'
                    . chr(10) . 'loadedFromTsConfigField2 = loadedFromTsConfigField2',
            ],
            [
                'uid' => 2,
                'TSconfig' => 'loadedFromTsConfigField1 = loadedFromTsConfigField1'
                    . chr(10) . 'loadedFromTsConfigField2 = loadedFromTsConfigField2Override',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite());
        self::assertSame('loadedFromTsConfigField1', $pageTsConfig->getPageTsConfigArray()['loadedFromTsConfigField1']);
        self::assertSame('loadedFromTsConfigField2Override', $pageTsConfig->getPageTsConfigArray()['loadedFromTsConfigField2']);
    }

    #[Test]
    public function pageTsConfigSubstitutesSettingsFromSite(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'siteSetting = {$aSiteSetting}',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $siteSettings = SiteSettings::createFromSettingsTree(
            ['aSiteSetting' => 'aSiteSettingValue'],
        );
        $site = new Site('siteIdentifier', 1, [], $siteSettings);
        $pageTsConfig = $subject->create($rootLine, $site);
        self::assertSame('aSiteSettingValue', $pageTsConfig->getPageTsConfigArray()['siteSetting']);
    }

    #[Test]
    public function pageTsConfigLoadsFromEvent(): void
    {
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create([], new NullSite());
        self::assertSame('loadedFromEvent', $pageTsConfig->getPageTsConfigArray()['loadedFromEvent']);
    }

    #[Test]
    public function pageTsConfigCanBeOverloadedWithUserTsConfig(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pageTsConfigTestFixture.csv');
        $backendUser = $this->setUpBackendUser(1);
        $userTsConfigFactory = $this->get(UserTsConfigFactory::class);
        $userTsConfig = $userTsConfigFactory->create($backendUser);
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'valueOverriddenByUserTsConfig = base',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $pageTsConfig = $subject->create($rootLine, new NullSite(), $userTsConfig);
        self::assertSame('overridden', $pageTsConfig->getPageTsConfigArray()['valueOverriddenByUserTsConfig']);
    }

    #[Test]
    public function pageTsConfigIsSharedBetweenPagesWithSameConditionVerdicts(): void
    {
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
        $rootPage = [
            'uid' => 1,
            'TSconfig' => "value = default\n[3 in tree.rootLineIds]\nvalue = matched\n[END]",
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $firstSibling = $subject->create([$rootPage, ['uid' => 2]], new NullSite());
        $this->removeTypoScriptCacheEntries('tsconfig-string_');
        $secondSibling = $subject->create([$rootPage, ['uid' => 4]], new NullSite());
        self::assertSame([], $this->getTypoScriptCacheEntries('tsconfig-string_'), 'Include tree has been loaded');
        self::assertCount(1, $this->getTypoScriptCacheEntries('pagetsconfig-array_'));
        self::assertSame('default', $firstSibling->getPageTsConfigArray()['value']);
        self::assertSame($firstSibling->getPageTsConfigArray(), $secondSibling->getPageTsConfigArray());
        self::assertSame($firstSibling->getConditionListWithVerdicts(), $secondSibling->getConditionListWithVerdicts());
        self::assertSame($secondSibling->getPageTsConfigArray(), $secondSibling->getPageTsConfigTree()->toArray());
    }

    #[Test]
    public function pageTsConfigRespectsDifferentConditionVerdictsOfSiblingPages(): void
    {
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
        $rootPage = [
            'uid' => 1,
            'TSconfig' => "value = default\n[3 in tree.rootLineIds]\nvalue = matched\n[END]",
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $notMatchingSibling = $subject->create([$rootPage, ['uid' => 2]], new NullSite());
        $matchingSibling = $subject->create([$rootPage, ['uid' => 3]], new NullSite());
        $this->removeTypoScriptCacheEntries('tsconfig-string_');
        $notMatchingSiblingAgain = $subject->create([$rootPage, ['uid' => 2]], new NullSite());
        self::assertSame([], $this->getTypoScriptCacheEntries('tsconfig-string_'), 'Include tree has been loaded');
        self::assertCount(2, $this->getTypoScriptCacheEntries('pagetsconfig-array_'));
        self::assertSame('default', $notMatchingSibling->getPageTsConfigArray()['value']);
        self::assertSame('matched', $matchingSibling->getPageTsConfigArray()['value']);
        self::assertSame('default', $notMatchingSiblingAgain->getPageTsConfigArray()['value']);
    }

    #[Test]
    public function pageTsConfigRespectsDifferentRootlineTsConfigWithSameConditionVerdicts(): void
    {
        $subject = $this->get(PageTsConfigFactory::class);
        $first = $subject->create([['uid' => 1, 'TSconfig' => 'value = first']], new NullSite());
        $second = $subject->create([['uid' => 1, 'TSconfig' => 'value = second']], new NullSite());
        self::assertSame('first', $first->getPageTsConfigArray()['value']);
        self::assertSame('second', $second->getPageTsConfigArray()['value']);
    }

    #[Test]
    public function pageTsConfigRespectsDifferentSiteSettingsWithSameConditionVerdicts(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'siteSetting = {$aSiteSetting}',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $firstSite = new Site('first', 1, [], SiteSettings::createFromSettingsTree(['aSiteSetting' => 'first']));
        $secondSite = new Site('second', 1, [], SiteSettings::createFromSettingsTree(['aSiteSetting' => 'second']));
        $first = $subject->create($rootLine, $firstSite);
        $second = $subject->create($rootLine, $secondSite);
        self::assertSame($first->getConditionListWithVerdicts(), $second->getConditionListWithVerdicts());
        self::assertSame('first', $first->getPageTsConfigArray()['siteSetting']);
        self::assertSame('second', $second->getPageTsConfigArray()['siteSetting']);
    }

    #[Test]
    public function pageTsConfigRespectsSiteSettingsInConditions(): void
    {
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => "['{\$aSiteSetting}' == 'second']\nmatched = 1\n[END]",
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $firstSite = new Site('first', 1, [], SiteSettings::createFromSettingsTree(['aSiteSetting' => 'first']));
        $secondSite = new Site('second', 1, [], SiteSettings::createFromSettingsTree(['aSiteSetting' => 'second']));
        self::assertArrayNotHasKey('matched', $subject->create($rootLine, $firstSite)->getPageTsConfigArray());
        self::assertSame('1', $subject->create($rootLine, $secondSite)->getPageTsConfigArray()['matched']);
        self::assertArrayNotHasKey('matched', $subject->create($rootLine, $firstSite)->getPageTsConfigArray());
    }

    #[Test]
    public function pageTsConfigRespectsUserTsConfigOverridesWithSameConditionVerdicts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pageTsConfigTestFixture.csv');
        $userTsConfig = $this->get(UserTsConfigFactory::class)->create($this->setUpBackendUser(1));
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => 'valueOverriddenByUserTsConfig = base',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $withoutUserTsConfig = $subject->create($rootLine, new NullSite());
        $withUserTsConfig = $subject->create($rootLine, new NullSite(), $userTsConfig);
        self::assertSame('base', $withoutUserTsConfig->getPageTsConfigArray()['valueOverriddenByUserTsConfig']);
        self::assertSame('overridden', $withUserTsConfig->getPageTsConfigArray()['valueOverriddenByUserTsConfig']);
    }

    #[Test]
    public function pageTsConfigTreeOfCachedPageTsConfigIsBuiltAfterCacheFlush(): void
    {
        $cache = $this->get(CacheManager::class)->getCache('typoscript');
        $cache->flush();
        $rootPage = [
            'uid' => 1,
            'TSconfig' => "value = default\n[3 in tree.rootLineIds]\nvalue = matched\n[END]",
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $subject->create([$rootPage, ['uid' => 2]], new NullSite());
        $cachedPageTsConfig = $subject->create([$rootPage, ['uid' => 4]], new NullSite());
        $cache->flush();
        self::assertSame('default', $cachedPageTsConfig->getPageTsConfigArray()['value']);
        self::assertSame($cachedPageTsConfig->getPageTsConfigArray(), $cachedPageTsConfig->getPageTsConfigTree()->toArray());
    }

    #[Test]
    public function pageTsConfigWithInvalidUtf8IsCached(): void
    {
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => "# M\xfcller\nvalue = M\xfcller",
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $calculated = $subject->create($rootLine, new NullSite())->getPageTsConfigArray();
        $cached = $subject->create($rootLine, new NullSite())->getPageTsConfigArray();
        self::assertSame($calculated, $cached);
    }

    #[Test]
    public function pageTsConfigDoesNotEvaluateConditionsInsideNotMatchingCondition(): void
    {
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
        $rootLine = [
            [
                'uid' => 1,
                'TSconfig' => "[1 == 2]\n"
                    . "@import 'EXT:test_typoscript_pagetsconfigfactory/Configuration/TsConfig/Conditions/guarded.tsconfig'\n"
                    . "[END]\n"
                    . 'value = reached',
            ],
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $calculated = $subject->create($rootLine, new NullSite());
        $cached = $subject->create($rootLine, new NullSite());
        foreach ([$calculated, $cached] as $pageTsConfig) {
            self::assertFalse($pageTsConfig->getConditionListWithVerdicts()['1 == 2']);
            self::assertArrayNotHasKey('tree.rootLineIds.notAnObject == 1', $pageTsConfig->getConditionListWithVerdicts());
            self::assertSame('reached', $pageTsConfig->getPageTsConfigArray()['value']);
        }
    }

    #[Test]
    public function pageTsConfigFromCacheEqualsCalculatedPageTsConfigWithNestedConditions(): void
    {
        $cache = $this->get(CacheManager::class)->getCache('typoscript');
        $rootPage = [
            'uid' => 1,
            'TSconfig' => "[2 in tree.rootLineIds || 4 in tree.rootLineIds]\n"
                . "@import 'EXT:test_typoscript_pagetsconfigfactory/Configuration/TsConfig/Conditions/nested.tsconfig'\n"
                . "[ELSE]\n"
                . "outerElse = 1\n"
                . "[END]\n"
                . "[4 in tree.rootLineIds]\n"
                . "duplicateCondition = 1\n"
                . '[END]',
        ];
        $subject = $this->get(PageTsConfigFactory::class);
        $expected = [];
        foreach ([2, 3, 4] as $uid) {
            $cache->flush();
            $calculated = $subject->create([$rootPage, ['uid' => $uid]], new NullSite());
            $expected[$uid] = [$calculated->getPageTsConfigArray(), $calculated->getConditionListWithVerdicts()];
        }
        $cache->flush();
        foreach ([2, 4, 3, 2, 4, 3] as $uid) {
            $pageTsConfig = $subject->create([$rootPage, ['uid' => $uid]], new NullSite());
            self::assertSame($expected[$uid][0], $pageTsConfig->getPageTsConfigArray());
            self::assertSame($expected[$uid][1], $pageTsConfig->getConditionListWithVerdicts());
            self::assertSame($pageTsConfig->getPageTsConfigArray(), $pageTsConfig->getPageTsConfigTree()->toArray());
        }
        self::assertSame('elseInner', $expected[2][0]['nestedValue']);
        self::assertSame('matchedInner', $expected[4][0]['nestedValue']);
        self::assertArrayNotHasKey('nestedValue', $expected[3][0]);
        self::assertSame('1', $expected[3][0]['outerElse']);
    }

    /**
     * @return list<string>
     */
    private function getTypoScriptCacheEntries(string $prefix): array
    {
        return glob(Environment::getVarPath() . '/cache/code/typoscript/' . $prefix . '*') ?: [];
    }

    private function removeTypoScriptCacheEntries(string $prefix): void
    {
        foreach ($this->getTypoScriptCacheEntries($prefix) as $cacheEntry) {
            unlink($cacheEntry);
        }
    }
}
