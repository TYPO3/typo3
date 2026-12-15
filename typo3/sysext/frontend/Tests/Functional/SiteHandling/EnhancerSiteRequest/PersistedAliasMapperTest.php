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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\ApplicableConjunction;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\AspectDeclaration;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\Builder;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\LanguageContext;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\Permutation;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\TestSet;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\VariableItem;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\Variables;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\VariablesContext;
use TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Framework\Builder\VariableValue;

final class PersistedAliasMapperTest extends AbstractEnhancerSiteRequestTestCase
{
    private static function persistedAliasMapperDataProviderBuilder(string|TestSet|null $parentSet = null): array
    {
        $builder = Builder::create();
        // variables (applied when invoking expectations)
        $variables = Variables::create()->define([
            'value' => 1100,
            'resolveValue' => 1100,
            'routePrefix' => 'enhance',
            'aspectName' => 'value',
            'inArguments' => 'staticArguments', // either 'dynamicArguments' or 'staticArguments'
        ]);
        return Permutation::create($variables)
            ->withTargets(
                TestSet::create($parentSet)
                    ->withMergedApplicables(LanguageContext::create(0))
                    ->withTargetPageId(1100)
                    ->withUrl(
                        VariableValue::create(
                            'https://acme.us/welcome/enhance/welcome[[pathSuffix]]',
                            Variables::create(['pathSuffix' => ''])
                        )
                    ),
                TestSet::create($parentSet)
                    ->withMergedApplicables(LanguageContext::create(1))
                    ->withTargetPageId(1100)
                    ->withUrl(
                        VariableValue::create(
                            'https://acme.fr/bienvenue/enhance/bienvenue[[pathSuffix]]',
                            Variables::create(['pathSuffix' => ''])
                        )
                    )
            )
            ->withApplicableItems($builder->declareEnhancers())
            ->withApplicableSet(
                AspectDeclaration::create('PersistedAliasMapper')->withConfiguration([
                    VariableItem::create('aspectName', [
                        'type' => 'PersistedAliasMapper',
                        'tableName' => 'pages',
                        'routeFieldName' => 'slug',
                        'routeValuePrefix' => '/',
                    ]),
                ])
            )
            ->permute()
            ->getTargetsForDataProvider();
    }

    public static function persistedAliasMapperIsAppliedDataProvider(): array
    {
        return self::groupByRouteEnhancers(self::persistedAliasMapperDataProviderBuilder());
    }

    #[DataProvider('persistedAliasMapperIsAppliedDataProvider')]
    #[Test]
    public function persistedAliasMapperIsApplied(array $configuration, array $testSets): void
    {
        $this->assertPageArgumentsEquals($configuration, $testSets);
    }

    public static function fallbackValueIsResolvedDataProvider(): array
    {
        $builder = Builder::create();
        // variables (applied when invoking expectations)
        $variables = Variables::create()->define([
            'routePrefix' => 'enhance',
            'aspectName' => 'value',
            'inArguments' => 'staticArguments',
        ]);
        $cases = Permutation::create($variables)
            ->withTargets(
                TestSet::create()
                    ->withMergedApplicables(LanguageContext::create(0))
                    ->withTargetPageId(1100)
                    ->withUrl(
                        VariableValue::create(
                            'https://acme.us/welcome/enhance/[[pathSuffix]]',
                            Variables::create(['pathSuffix' => 'non-existing'])
                        )
                    ),
            )
            ->withApplicableItems($builder->declareEnhancers())
            ->withApplicableSet(
                ApplicableConjunction::create(
                    AspectDeclaration::create('PersistedAliasMapper')->withConfiguration([
                        VariableItem::create('aspectName', [
                            'type' => 'PersistedAliasMapper',
                            'tableName' => 'pages',
                            'routeFieldName' => 'slug',
                            'routeValuePrefix' => '/',
                            'fallbackValue' => '9999',
                        ]),
                    ]),
                    VariablesContext::create(
                        Variables::create(['resolveValue' => '9999'])
                    ),
                )
                // @todo check for `fallbackValue = null`, which currently cannot be checked in testing framework
                // (`Variables::create(['resolveValue' => null])` fails, however it would have to check that a key is not set in the result)
            )
            ->permute()
            ->getTargetsForDataProvider();
        return self::groupByRouteEnhancers($cases);
    }

    #[DataProvider('fallbackValueIsResolvedDataProvider')]
    #[Test]
    public function fallbackValueIsResolved(array $configuration, array $testSets): void
    {
        $this->assertPageArgumentsEquals($configuration, $testSets);
    }

    public static function pageTypeDecoratorIsAppliedDataProvider(): array
    {
        $testSets = [];
        foreach (Builder::create()->declarePageTypes() as $pageTypeDeclaration) {
            $testSet = TestSet::create()
                ->withMergedApplicables($pageTypeDeclaration)
                ->withVariables($pageTypeDeclaration->getVariables());
            $testSets = array_merge(
                $testSets,
                self::persistedAliasMapperDataProviderBuilder($testSet),
            );
        }
        return self::groupByRouteEnhancers($testSets, withPageType: true);
    }

    #[DataProvider('pageTypeDecoratorIsAppliedDataProvider')]
    #[Test]
    public function pageTypeDecoratorIsApplied(array $configuration, array $testSets): void
    {
        $this->assertPageArgumentsEquals($configuration, $testSets);
    }
}
