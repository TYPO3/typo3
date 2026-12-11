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

namespace TYPO3\CMS\Core\TypoScript;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Package\Cache\PackageDependentCacheIdentifier;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\RootInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\SiteInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\TsConfigInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\ConditionVerdictAwareIncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\IncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\TsConfigTreeBuilder;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeAstBuilderVisitor;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeConditionMatcherVisitor;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeConditionTreeAccumulatorVisitor;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeSetupConditionConstantSubstitutionVisitor;
use TYPO3\CMS\Core\TypoScript\Tokenizer\TokenizerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Calculate page TSconfig. This does the heavy lifting additionally supported by
 * TsConfigTreeBuilder: Load basic page TSconfig tree, overload with user TSconfig, parse
 * site settings ("constants"), then build the page TSconfig AST and return page TSconfig DTO.
 *
 * Page TSconfig is cached in two levels, similar to FrontendTypoScriptFactory: The tree of
 * all conditions is cached per combination of TSconfig sources, user TSconfig overrides and
 * site settings. The verdicts of these conditions identify the page TSconfig array, which
 * is cached as well. The AST is not cached, it is built when it is accessed.
 *
 * @internal Internal for now until API stabilized. Use BackendUtility::getPagesTSconfig().
 */
#[Autoconfigure(public: true)]
final readonly class PageTsConfigFactory
{
    public function __construct(
        private ContainerInterface $container,
        private TokenizerInterface $tokenizer,
        private TsConfigTreeBuilder $tsConfigTreeBuilder,
        #[Autowire(service: 'cache.typoscript')]
        private PhpFrontend $cache,
        private PackageManager $packageManager,
    ) {}

    public function create(
        array $fullRootLine,
        SiteInterface $site,
        ?UserTsConfig $userTsConfig = null
    ): PageTsConfig {
        $pagesTsConfigSources = $this->tsConfigTreeBuilder->getPagesTsConfigSources($fullRootLine, $this->cache);

        // Overloading with user TSconfig if hand over
        $userTsConfigPageOverrides = '';
        if ($userTsConfig !== null) {
            $userTsConfigAst = $userTsConfig->getUserTsConfigTree();
            // @todo: This is ugly and expensive. There should be a better way to do this. Similar in BE page TSconfig controllers.
            $userTsConfigFlat = $userTsConfigAst->flatten();
            foreach ($userTsConfigFlat as $userTsConfigIdentifier => $userTsConfigValue) {
                if (str_starts_with($userTsConfigIdentifier, 'page.')) {
                    $userTsConfigPageOverrides .= substr($userTsConfigIdentifier, 5) . ' = ' . $userTsConfigValue . chr(10);
                }
            }
        }

        // Prepare site constants to be substituted
        $siteSettingsFlat = [];
        if ($site instanceof Site) {
            $siteSettings = $site->getSettings();
            if (!$siteSettings->isEmpty()) {
                $siteSettingsCacheIdentifier = 'site-settings-flat-' . hash('xxh3', json_encode($siteSettings, JSON_THROW_ON_ERROR));
                $siteSettingsCacheArray = $this->cache->require($siteSettingsCacheIdentifier);
                if (isset($siteSettingsCacheArray['flatConstants'])) {
                    $siteSettingsFlat = $siteSettingsCacheArray['flatConstants'];
                } else {
                    $siteConstants = '';
                    $siteSettings = $siteSettings->getAllFlat();
                    foreach ($siteSettings as $nodeIdentifier => $value) {
                        $siteConstants .= $nodeIdentifier . ' = ' . $value . LF;
                    }
                    $siteSettingsNode = new SiteInclude();
                    $siteSettingsNode->setName('Site constants settings of site "' . $site->getIdentifier() . '"');
                    $siteSettingsNode->setLineStream($this->tokenizer->tokenize($siteConstants));
                    $siteSettingsTreeRoot = new RootInclude();
                    $siteSettingsTreeRoot->addChild($siteSettingsNode);
                    $astBuilderVisitor = $this->container->get(IncludeTreeAstBuilderVisitor::class);
                    (new ConditionVerdictAwareIncludeTreeTraverser())->traverse($siteSettingsTreeRoot, [$astBuilderVisitor]);
                    $siteSettingsFlat = $astBuilderVisitor->getAst()->flatten();
                    $this->cache->set($siteSettingsCacheIdentifier, 'return unserialize(\'' . addcslashes(serialize(['flatConstants' => $siteSettingsFlat]), '\'\\') . '\');');
                }
            }
        }

        $lastPageFullRecord = [];
        $pageId = 0;
        if (!empty($fullRootLine)) {
            $lastPage = $fullRootLine[array_key_last($fullRootLine)];
            $pageId = $lastPage['uid'];
            $lastPageFullRecord = BackendUtility::getRecord('pages', $pageId) ?: [];
        }
        $conditionMatcherVariables = [
            'fullRootLine' => $fullRootLine,
            'site' => $site,
            // @todo We're using the full page row here to provide all necessary fields (e.g. "backend_layout"),
            //       which are currently not included in the rows, RootlineUtility provides by default. We might
            //       want to switch to $fullRootLine[array_key_last($fullRootLine)] as soon as it contains all fields.
            'page' => $lastPageFullRecord,
            'pageId' => $pageId,
        ];

        $cacheIdentifier = new PackageDependentCacheIdentifier($this->packageManager);
        $sourcesIdentifier = $cacheIdentifier
            ->withAdditionalHashedIdentifier(serialize([
                'sources' => $pagesTsConfigSources,
                'userTsConfigPageOverrides' => $userTsConfigPageOverrides,
                'siteSettings' => $siteSettingsFlat,
            ]))
            ->toString();
        $conditionTreeCacheIdentifier = $cacheIdentifier
            ->withPrefix('pagetsconfig-conditions')
            ->withAdditionalHashedIdentifier($sourcesIdentifier)
            ->toString();
        $buildPageTsConfig = fn(): array => $this->buildPageTsConfig(
            $pagesTsConfigSources,
            $userTsConfigPageOverrides,
            $siteSettingsFlat,
            $conditionMatcherVariables
        );

        $conditionTree = $this->cache->require($conditionTreeCacheIdentifier);
        if ($conditionTree instanceof RootInclude) {
            $conditionMatcherVisitor = $this->createConditionMatcherVisitor($conditionMatcherVariables);
            (new ConditionVerdictAwareIncludeTreeTraverser())->traverse($conditionTree, [$conditionMatcherVisitor]);
            $conditionListWithVerdicts = $conditionMatcherVisitor->getConditionListWithVerdicts();
            $pageTsConfigArray = $this->cache->require(
                $this->getPageTsConfigArrayCacheIdentifier($cacheIdentifier, $sourcesIdentifier, $conditionListWithVerdicts)
            );
            if (is_array($pageTsConfigArray)) {
                return new PageTsConfig(
                    static fn(): RootNode => $buildPageTsConfig()['pageTsConfigTree'],
                    $conditionListWithVerdicts,
                    $pageTsConfigArray
                );
            }
        }

        $result = $buildPageTsConfig();
        $pageTsConfig = new PageTsConfig($result['pageTsConfigTree'], $result['conditionListWithVerdicts']);
        if (!$conditionTree instanceof RootInclude) {
            $this->cache->set(
                $conditionTreeCacheIdentifier,
                'return unserialize(\'' . addcslashes(serialize($result['conditionTree']), '\'\\') . '\');'
            );
        }
        $this->cache->set(
            $this->getPageTsConfigArrayCacheIdentifier($cacheIdentifier, $sourcesIdentifier, $result['conditionListWithVerdicts']),
            'return ' . var_export($pageTsConfig->getPageTsConfigArray(), true) . ';'
        );
        return $pageTsConfig;
    }

    /**
     * @return array{pageTsConfigTree: RootNode, conditionListWithVerdicts: array, conditionTree: RootInclude}
     */
    private function buildPageTsConfig(
        array $pagesTsConfigSources,
        string $userTsConfigPageOverrides,
        array $siteSettingsFlat,
        array $conditionMatcherVariables,
    ): array {
        $pagesTsConfigTree = $this->tsConfigTreeBuilder->getPagesTsConfigTreeFromSources($pagesTsConfigSources, $this->tokenizer, $this->cache);
        if ($userTsConfigPageOverrides !== '') {
            $includeNode = new TsConfigInclude();
            $includeNode->setName('pageTsConfig-overrides-by-userTsConfig');
            $includeNode->setLineStream($this->tokenizer->tokenize($userTsConfigPageOverrides));
            $pagesTsConfigTree->addChild($includeNode);
        }

        // Substitute site settings in all conditions and gather the tree of all conditions, which
        // allows evaluating the same conditions as below without loading the include tree.
        $conditionTreeAccumulatorVisitor = new IncludeTreeConditionTreeAccumulatorVisitor();
        $visitors = [];
        if (!empty($siteSettingsFlat)) {
            $setupConditionConstantSubstitutionVisitor = new IncludeTreeSetupConditionConstantSubstitutionVisitor();
            $setupConditionConstantSubstitutionVisitor->setFlattenedConstants($siteSettingsFlat);
            $visitors[] = $setupConditionConstantSubstitutionVisitor;
        }
        $visitors[] = $conditionTreeAccumulatorVisitor;
        (new IncludeTreeTraverser())->traverse($pagesTsConfigTree, $visitors);

        $conditionMatcherVisitor = $this->createConditionMatcherVisitor($conditionMatcherVariables);
        $astBuilderVisitor = $this->container->get(IncludeTreeAstBuilderVisitor::class);
        $astBuilderVisitor->setFlatConstants($siteSettingsFlat);
        (new ConditionVerdictAwareIncludeTreeTraverser())->traverse($pagesTsConfigTree, [$conditionMatcherVisitor, $astBuilderVisitor]);

        return [
            'pageTsConfigTree' => $astBuilderVisitor->getAst(),
            'conditionListWithVerdicts' => $conditionMatcherVisitor->getConditionListWithVerdicts(),
            'conditionTree' => $conditionTreeAccumulatorVisitor->getConditionTree(),
        ];
    }

    private function createConditionMatcherVisitor(array $conditionMatcherVariables): IncludeTreeConditionMatcherVisitor
    {
        $conditionMatcherVisitor = GeneralUtility::makeInstance(IncludeTreeConditionMatcherVisitor::class);
        $conditionMatcherVisitor->initializeExpressionMatcherWithVariables($conditionMatcherVariables);
        return $conditionMatcherVisitor;
    }

    private function getPageTsConfigArrayCacheIdentifier(
        PackageDependentCacheIdentifier $cacheIdentifier,
        string $sourcesIdentifier,
        array $conditionListWithVerdicts
    ): string {
        return $cacheIdentifier
            ->withPrefix('pagetsconfig-array')
            ->withAdditionalHashedIdentifier($sourcesIdentifier . serialize($conditionListWithVerdicts))
            ->toString();
    }
}
