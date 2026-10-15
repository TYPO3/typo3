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

namespace TYPO3\CMS\Dashboard\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\DependencyInjection\Compiler\ResolveNamedArgumentsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use TYPO3\CMS\Dashboard\DependencyInjection\DashboardWidgetPass;
use TYPO3\CMS\Dashboard\Tests\Unit\DependencyInjection\Fixtures\WidgetWithConfigurationArgument;
use TYPO3\CMS\Dashboard\Tests\Unit\DependencyInjection\Fixtures\WidgetWithoutConfigurationArgument;
use TYPO3\CMS\Dashboard\WidgetRegistry;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
final class DashboardWidgetPassTest extends UnitTestCase
{
    private DashboardWidgetPass $subject;
    private ContainerBuilder&MockObject $container;
    private Definition&MockObject $widgetRegistryDefinition;

    public function setUp(): void
    {
        parent::setUp();

        $this->subject = new DashboardWidgetPass('dashboard.widget');
        $this->container = $this->createMock(ContainerBuilder::class);
        $this->widgetRegistryDefinition = $this->createMock(Definition::class);
    }

    #[Test]
    public function doesNothingIfWidgetRegistryIsUnknown(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(false);
        $this->container->expects($this->never())->method('findTaggedServiceIds')->with('dashboard.widget');

        $this->subject->process($this->container);
    }

    #[Test]
    public function doesNothingIfNoWidgetsAreTagged(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(true);
        $this->container->expects($this->atLeastOnce())->method('findDefinition')->with(WidgetRegistry::class)->willReturn($this->widgetRegistryDefinition);
        $this->container->expects($this->once())->method('findTaggedServiceIds')->with('dashboard.widget')->willReturn([]);
        $this->widgetRegistryDefinition->expects($this->never())->method('addMethodCall');

        $this->subject->process($this->container);
    }

    #[Test]
    public function makesWidgetPublic(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(true);
        $this->container->expects($this->atLeastOnce())->method('findTaggedServiceIds')->with('dashboard.widget')->willReturn(['NewsWidget' => []]);
        $definition = $this->createMock(Definition::class);
        $this->container->method('findDefinition')->willReturnMap([
            [WidgetRegistry::class, $this->widgetRegistryDefinition],
            ['NewsWidget', $definition],
        ]);
        $definition->expects($this->once())->method('setPublic')->with(true)->willReturn($definition);

        $this->subject->process($this->container);
    }

    #[Test]
    public function registersTaggedWidgetWithMinimumConfigurationInRegistry(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(true);
        $definition = $this->createMock(Definition::class);
        $this->container->method('findDefinition')->willReturnMap([
            [WidgetRegistry::class, $this->widgetRegistryDefinition],
            ['dashboard.widget.t3news', $definition],
        ]);
        $definition->expects($this->atLeastOnce())->method('setPublic')->with(true)->willReturn($definition);
        $definition->expects($this->atLeastOnce())->method('setArgument')->with('$configuration', self::callback(static function ($argument) {
            return $argument instanceof Reference && (string)$argument === 't3newsWidgetConfiguration';
        }))->willReturn($definition);

        $this->container->expects($this->atLeastOnce())->method('findTaggedServiceIds')->with('dashboard.widget')->willReturn([
            'dashboard.widget.t3news' => [
                [
                    'identifier' => 't3news',
                    'groupNames' => 'typo3',
                    'title' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.title',
                    'description' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.description',
                ],
            ],
        ]);
        $this->container->expects($this->once())->method('addDefinitions')->with(self::callback(static function (array $widgetConfigurationDefinitions) {
            $definition = $widgetConfigurationDefinitions['t3newsWidgetConfiguration'];
            /* @var Definition $definition */
            return $definition instanceof Definition
                && $definition->getClass() === WidgetConfiguration::class
                && $definition->getArgument('$identifier') === 't3news'
                && $definition->getArgument('$groupNames') === ['typo3']
                && $definition->getArgument('$title') ===  'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.title'
                && $definition->getArgument('$description') ===  'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.description'
                && $definition->getArgument('$iconIdentifier') ===  'content-dashboard'
                && $definition->getArgument('$height') === 'small'
                && $definition->getArgument('$width') === 'small'
            ;
        }));
        $this->widgetRegistryDefinition->expects($this->once())->method('addMethodCall')->with(
            'registerWidget',
            [
                't3newsWidgetConfiguration',
            ]
        )->willReturn($this->widgetRegistryDefinition);

        $this->subject->process($this->container);
    }

    #[Test]
    public function registersWidgetToMultipleGroupsByComma(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(true);
        $definition = $this->createMock(Definition::class);
        $this->container->method('findDefinition')->willReturnMap([
            [WidgetRegistry::class, $this->widgetRegistryDefinition],
            ['dashboard.widget.t3news', $definition],
        ]);
        $definition->expects($this->atLeastOnce())->method('setPublic')->with(true)->willReturn($definition);
        $definition->expects($this->atLeastOnce())->method('setArgument')->with('$configuration', self::callback(static function ($argument) {
            return $argument instanceof Reference && (string)$argument === 't3newsWidgetConfiguration';
        }))->willReturn($definition);

        $this->container->expects($this->atLeastOnce())->method('findTaggedServiceIds')->with('dashboard.widget')->willReturn([
            'dashboard.widget.t3news' => [
                [
                    'identifier' => 't3news',
                    'groupNames' => 'typo3, general',
                    'title' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.title',
                    'description' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.description',
                ],
            ],
        ]);
        $this->container->expects($this->once())->method('addDefinitions')->with(self::callback(static function (array $widgetConfigurationDefinitions) {
            $definition = $widgetConfigurationDefinitions['t3newsWidgetConfiguration'];
            /* @var Definition $definition */
            return $definition instanceof Definition
                && $definition->getClass() === WidgetConfiguration::class
                && $definition->getArgument('$groupNames') === ['typo3', 'general']
            ;
        }));
        $this->widgetRegistryDefinition->expects($this->once())->method('addMethodCall')->with(
            'registerWidget',
            [
                't3newsWidgetConfiguration',
            ]
        )->willReturn($definition);

        $this->subject->process($this->container);
    }

    #[Test]
    public function registersTaggedWidgetWithMaximumConfigurationInRegistry(): void
    {
        $this->container->expects($this->atLeastOnce())->method('hasDefinition')->with(WidgetRegistry::class)->willReturn(true);
        $definition = $this->createMock(Definition::class);
        $this->container->method('findDefinition')->willReturnMap([
            [WidgetRegistry::class, $this->widgetRegistryDefinition],
            ['dashboard.widget.t3news', $definition],
        ]);
        $definition->expects($this->atLeastOnce())->method('setPublic')->with(true)->willReturn($definition);
        $definition->expects($this->atLeastOnce())->method('setArgument')->with('$configuration', self::callback(static function ($argument) {
            return $argument instanceof Reference && (string)$argument === 't3newsWidgetConfiguration';
        }))->willReturn($definition);

        $this->container->expects($this->atLeastOnce())->method('findTaggedServiceIds')->with('dashboard.widget')->willReturn([
            'dashboard.widget.t3news' => [
                [
                    'identifier' => 't3news',
                    'groupNames' => 'typo3',
                    'title' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.title',
                    'description' => 'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.description',
                    'iconIdentifier' => 'some-icon',
                    'height' => 'large',
                    'width' => 'medium',
                ],
            ],
        ]);
        $this->container->expects($this->once())->method('addDefinitions')->with(self::callback(static function (array $widgetConfigurationDefinitions) {
            $definition = $widgetConfigurationDefinitions['t3newsWidgetConfiguration'];
            /* @var Definition $definition */
            return $definition instanceof Definition
                && $definition->getClass() === WidgetConfiguration::class
                && $definition->getArgument('$identifier') === 't3news'
                && $definition->getArgument('$groupNames') === ['typo3']
                && $definition->getArgument('$title') ===  'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.title'
                && $definition->getArgument('$description') ===  'LLL:EXT:dashboard/Resources/Private/Language/locallang.xlf:widgets.t3news.description'
                && $definition->getArgument('$iconIdentifier') ===  'some-icon'
                && $definition->getArgument('$height') === 'large'
                && $definition->getArgument('$width') === 'medium'
            ;
        }));
        $this->widgetRegistryDefinition->expects($this->once())->method('addMethodCall')->with(
            'registerWidget',
            [
                't3newsWidgetConfiguration',
            ]
        )->willReturn($definition);

        $this->subject->process($this->container);
    }

    #[Test]
    public function injectsConfigurationIntoWidgetConstructorWithConfigurationArgument(): void
    {
        $container = $this->buildContainerWithWidget(WidgetWithConfigurationArgument::class);

        $this->subject->process($container);
        new ResolveNamedArgumentsPass()->process($container);

        $arguments = $container->getDefinition('dashboard.widget.test')->getArguments();
        self::assertCount(1, $arguments);
        self::assertInstanceOf(Reference::class, $arguments[0]);
        self::assertSame('testWidgetConfiguration', (string)$arguments[0]);
    }

    #[Test]
    public function doesNotInjectConfigurationIntoWidgetConstructorWithoutConfigurationArgument(): void
    {
        $container = $this->buildContainerWithWidget(WidgetWithoutConfigurationArgument::class);

        $this->subject->process($container);
        new ResolveNamedArgumentsPass()->process($container);

        self::assertSame([], $container->getDefinition('dashboard.widget.test')->getArguments());
        self::assertTrue($container->hasDefinition('testWidgetConfiguration'));
    }

    private function buildContainerWithWidget(string $widgetClassName): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(WidgetRegistry::class, new Definition(WidgetRegistry::class));
        $container->setDefinition('dashboard.widget.test', new Definition($widgetClassName))
            ->addTag('dashboard.widget', ['identifier' => 'test', 'title' => 'Test', 'description' => 'Test']);
        return $container;
    }
}
