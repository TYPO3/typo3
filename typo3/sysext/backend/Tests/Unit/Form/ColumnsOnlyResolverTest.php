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

namespace TYPO3\CMS\Backend\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\ColumnsOnlyResolver;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Schema\FieldTypeFactory;
use TYPO3\CMS\Core\Schema\RelationMapBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ColumnsOnlyResolverTest extends UnitTestCase
{
    /**
     * @param list<string> $expectedResult
     * @param list<string> $selectedFields
     * @param array<string, array<string, mixed>> $configuration
     */
    #[DataProvider('addSlugSourceFieldsAddsTheSourcesOfASlugFieldAsHiddenFieldsDataProvider')]
    #[Test]
    public function addSlugSourceFieldsAddsTheSourcesOfASlugFieldAsHiddenFields(array $expectedResult, array $selectedFields, string $tableName, array $configuration): void
    {
        $tca = [$tableName => ['columns' => $configuration]];
        $tcaSchemaFactory = $this->getTcaSchemaFactory();
        $tcaSchemaFactory->rebuild($tca);
        $subject = new ColumnsOnlyResolver($tcaSchemaFactory);

        $result = $subject->addSlugSourceFields($subject->resolve([$tableName => $selectedFields]), [$tableName]);

        self::assertEquals($selectedFields, $result[$tableName] ?? []);
        self::assertEquals($expectedResult, $this->getHiddenFields($result, $tableName));
    }

    /**
     * @return array<string, array{list<string>, list<string>, string, array<string, array<string, mixed>>}>
     */
    public static function addSlugSourceFieldsAddsTheSourcesOfASlugFieldAsHiddenFieldsDataProvider(): array
    {
        return [
            'fields in string' => [
                ['title'],
                ['fo', 'bar', 'slug'],
                'fake',
                [
                    'slug' => [
                        'config' => [
                            'type' => 'slug',
                            'generatorOptions' => [
                                'fields' => ['title'],
                            ],
                        ],
                    ],
                ],
            ],
            'fields in string and array' => [
                ['nav_title', 'other_field'],
                ['slug', 'fo', 'title'],
                'fake',
                [
                    'slug' => [
                        'config' => [
                            'type' => 'slug',
                            'generatorOptions' => [
                                'fields' => [['nav_title', 'title'], 'other_field'],
                            ],
                        ],
                    ],
                ],
            ],
            'unique fields' => [
                ['some_field'],
                ['slug', 'fo', 'title'],
                'fake',
                [
                    'slug' => [
                        'config' => [
                            'type' => 'slug',
                            'generatorOptions' => [
                                'fields' => ['title', 'some_field'],
                            ],
                        ],
                    ],
                ],
            ],
            'fields as comma-separated list' => [
                ['nav_title', 'some_field'],
                ['slug', 'fo', 'title'],
                'fake',
                [
                    'slug' => [
                        'config' => [
                            'type' => 'slug',
                            'generatorOptions' => [
                                'fields' => 'nav_title,some_field',
                            ],
                        ],
                    ],
                ],
            ],
            'no slug field given' => [
                [],
                ['slug', 'fo'],
                'fake',
                [
                    'slug' => [
                        'config' => [
                            'type' => 'input',
                            'generatorOptions' => [
                                'fields' => [['nav_title', 'title'], 'other_field'],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    #[Test]
    public function addSlugSourceFieldsSupportsMultipleTables(): void
    {
        $aColumns = [
            'aField' => [
                'config' => [
                    'type' => 'slug',
                    'generatorOptions' => [
                        'fields' => ['aTitle'],
                    ],
                ],
            ],
        ];
        $bColumns = [
            'bField' => [
                'config' => [
                    'type' => 'slug',
                    'generatorOptions' => [
                        'fields' => ['bTitle'],
                    ],
                ],
            ],
        ];
        $tca = ['aTable' => ['columns' => $aColumns], 'bTable' => ['columns' => $bColumns]];
        $tcaSchemaFactory = $this->getTcaSchemaFactory();
        $tcaSchemaFactory->rebuild($tca);
        $subject = new ColumnsOnlyResolver($tcaSchemaFactory);

        $result = $subject->addSlugSourceFields(
            $subject->resolve(['aTable' => ['aField'], 'bTable' => ['bField']]),
            ['aTable', 'bTable']
        );

        self::assertEquals(['aField'], $result['aTable'] ?? []);
        self::assertEquals(['aTitle'], $this->getHiddenFields($result, 'aTable'));
        self::assertEquals(['bField'], $result['bTable'] ?? []);
        self::assertEquals(['bTitle'], $this->getHiddenFields($result, 'bTable'));
    }

    #[Test]
    public function resolveSplitsACommaSeparatedListOfFields(): void
    {
        $tcaSchemaFactory = $this->getTcaSchemaFactory();
        $tcaSchemaFactory->rebuild(['aTable' => ['columns' => ['title' => ['config' => ['type' => 'input']]]]]);

        $subject = new ColumnsOnlyResolver($tcaSchemaFactory);

        $result = $subject->resolve(['aTable' => 'title, doktype']);

        self::assertSame(['aTable' => ['title', 'doktype']], $result);
    }

    #[Test]
    public function resolveReturnsNothingWithoutColumns(): void
    {
        $subject = new ColumnsOnlyResolver($this->getTcaSchemaFactory());

        self::assertSame([], $subject->resolve(null));
        self::assertSame([], $subject->resolve('title'));
    }

    #[Test]
    public function resolveKeepsOnlyFieldNamesGivenAsStrings(): void
    {
        $subject = new ColumnsOnlyResolver($this->getTcaSchemaFactory());

        $result = $subject->resolve(['aTable' => [['nested'], ' title ', '', 'slug']]);

        self::assertSame(['aTable' => ['title', 'slug']], $result);
    }

    #[Test]
    public function resolveDropsHiddenGeneratorFieldsFromTheRequest(): void
    {
        $subject = new ColumnsOnlyResolver($this->getTcaSchemaFactory());

        $result = $subject->resolve(['aTable' => ['slug'], '__hiddenGeneratorFields' => ['aTable' => ['title']]]);

        self::assertSame(['aTable' => ['slug']], $result);
    }

    #[Test]
    public function addSlugSourceFieldsSkipsATableNameGivenAsInteger(): void
    {
        $tcaSchemaFactory = $this->getTcaSchemaFactory();
        $tcaSchemaFactory->rebuild(['aTable' => ['columns' => ['title' => ['config' => ['type' => 'input']]]]]);
        $subject = new ColumnsOnlyResolver($tcaSchemaFactory);

        $result = $subject->addSlugSourceFields($subject->resolve([0 => ['header']]), [0]);

        self::assertSame([0 => ['header']], $result);
    }

    /**
     * @param array<string, list<string>|array<string, list<string>>> $result
     * @return array<mixed>
     */
    private function getHiddenFields(array $result, string $table): array
    {
        $hiddenFields = $result['__hiddenGeneratorFields'][$table] ?? [];
        self::assertIsArray($hiddenFields);
        return $hiddenFields;
    }

    private function getTcaSchemaFactory(): TcaSchemaFactory
    {
        $cache = self::createStub(PhpFrontend::class);
        $cache->method('has')->willReturn(false);
        return new TcaSchemaFactory(
            new TcaSchemaBuilder(
                new RelationMapBuilder(self::createStub(FlexFormTools::class)),
                new FieldTypeFactory(),
            ),
            '',
            $cache
        );
    }
}
