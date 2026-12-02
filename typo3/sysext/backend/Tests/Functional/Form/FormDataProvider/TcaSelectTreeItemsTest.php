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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\FormDataProvider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ServiceLocator;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRawRecord;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaColumnsRemoveEmptyRelations;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaRecordTitle;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaSelectTreeItems;
use TYPO3\CMS\Backend\Form\ItemTree\ItemTreeBuilder;
use TYPO3\CMS\Backend\Form\ItemTree\ItemTreeResolver;
use TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\TcaSelectTreeItems\PrefixLabelsProcessor;
use TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\TcaSelectTreeItems\RegionTreeProvider;
use TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\TcaSelectTreeItems\RemoveNodesProcessor;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Tests\Unit\Tree\TableConfiguration\Fixtures\TreeDataProviderWithoutDatabaseFixture;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * This test only covers the specialties of the renderType `selectTree`. Common type `select` functionality is tested in
 * TcaSelectItemsTest.
 */
final class TcaSelectTreeItemsTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['typo3/sysext/backend/Tests/Functional/Fixtures/Extensions/test_tca_select_tree_items'];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/base.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);
    }

    public static function initialFormRecordTitleDataProvider(): iterable
    {
        yield 'label' => [['label' => 'select_tree'], 'Item 1, Item 2'];
        yield 'forced alternative label' => [['label' => 'uid', 'label_alt' => 'select_tree', 'label_alt_force' => true], '1, Item 1, Item 2'];
    }

    #[Test]
    #[DataProvider('initialFormRecordTitleDataProvider')]
    public function initialFormPreservesAllSelectedValuesInRecordTitle(array $labelConfiguration, string $expectedTitle): void
    {
        $input = $this->initialFormInput();
        $input['isInlineChild'] = false;
        $input['recordTypeValue'] = '';
        $input['databaseRow']['select_tree'] = '1,2';
        $input['processedTca']['ctrl'] = $labelConfiguration;
        $input['fullTca'] = $GLOBALS['TCA'];
        $input['fullTca']['tca_select_tree_items']['ctrl'] = array_replace($input['fullTca']['tca_select_tree_items']['ctrl'], $labelConfiguration);
        $input = $this->get(DatabaseRawRecord::class)->addData($this->addTcaSchemata($input));

        $result = $this->createSubject()->addData($input);
        $result = $this->get(TcaRecordTitle::class)->addData($result);

        self::assertSame($expectedTitle, $result['recordTitle']);
    }

    #[Test]
    public function initialFormLeavesRawTcaItemsUnchanged(): void
    {
        $input = $this->initialFormInput();
        $items = [['label' => 'Static', 'value' => -1]];
        $input['processedTca']['columns']['select_tree']['config']['items'] = $items;
        $input['pageTsConfig']['TCEFORM.']['tca_select_tree_items.']['select_tree.']['addItems.'] = ['7' => 'TSconfig'];

        $result = $this->createSubject()->addData($this->addTcaSchemata($input));

        self::assertSame($items, $result['processedTca']['columns']['select_tree']['config']['items']);
    }

    public static function initialFormWithoutForeignTableProbeDataProvider(): iterable
    {
        yield 'showIfEmpty' => [['showIfEmpty' => true], []];
        yield 'positive static item' => [['items' => [['label' => 'Static', 'value' => 7]]], []];
        yield 'TSconfig addition after keepItems' => [[], ['keepItems' => '1', 'addItems.' => ['7' => 'TSconfig']]];
    }

    #[Test]
    #[DataProvider('initialFormWithoutForeignTableProbeDataProvider')]
    public function initialFormSkipsForeignTableProbeWhenFieldIsAlreadyVisible(array $configuration, array $tsConfig): void
    {
        $input = $this->initialFormInput();
        $input['processedTca']['columns']['select_tree']['config'] += $configuration;
        $input['pageTsConfig']['TCEFORM.']['tca_select_tree_items.']['select_tree.'] = $tsConfig;
        $subject = $this->getMockBuilder(TcaSelectTreeItems::class)
            ->setConstructorArgs([$this->get(IconFactory::class), new ItemTreeResolver(new ServiceLocator([]), new ServiceLocator([]), new ItemTreeBuilder())])
            ->onlyMethods(['buildForeignTableQueryBuilder'])
            ->getMock();
        $subject->expects($this->never())->method('buildForeignTableQueryBuilder');

        $result = $subject->addData($this->addTcaSchemata($input));
        $emptyRelationsProvider = $this->get(TcaColumnsRemoveEmptyRelations::class);
        $result = $emptyRelationsProvider->addData($result);

        self::assertArrayHasKey('select_tree', $result['processedTca']['columns']);
    }

    #[Test]
    public function initialFormChecksSelectableItemsWithoutResolvingThem(): void
    {
        $input = $this->initialFormInput();
        $input['pageTsConfig']['TCEFORM.']['tca_select_tree_items.']['select_tree.']['removeItems'] = '1';
        $subject = $this->get(TcaSelectTreeItems::class);

        $result = $subject->addData($this->addTcaSchemata($input));

        self::assertTrue($result['processedTca']['columns']['select_tree']['_hasSelectableItems']);
        self::assertArrayNotHasKey('items', $result['processedTca']['columns']['select_tree']['config']);
    }

    public static function initialFormBoundedQueryDataProvider(): iterable
    {
        yield 'unrestricted' => [[]];
        yield 'keepItems matches only the last record' => [['keepItems' => '101']];
        yield 'removeItems excludes the first hundred records' => [['removeItems' => implode(',', range(1, 100))]];
    }

    /**
     * Performance regression: checking whether to hide a selectTree field must
     * not load its entire foreign table. Multiple tree fields over a large
     * pages table previously exhausted PHP memory before the AJAX tree load.
     *
     * The 101 records expose both unbounded loading and scans through rejected
     * batches. One LIMIT 1 query must find the last UID even with restrictive
     * TSconfig, and the initial form must not retain foreign items. These guards
     * protect performance deterministically; visibility alone would miss it.
     */
    #[Test]
    #[DataProvider('initialFormBoundedQueryDataProvider')]
    public function initialFormAvoidsPerformanceRegressionByStoppingAfterOneBoundedQuery(array $tsConfig): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('foreign_table');
        for ($uid = 6; $uid <= 101; $uid++) {
            $connection->insert('foreign_table', ['uid' => $uid, 'pid' => 1, 'title' => 'Item ' . $uid]);
        }
        $queryBuilder = $this->getMockBuilder(QueryBuilder::class)
            ->setConstructorArgs([$connection])
            ->onlyMethods(['executeQuery'])
            ->getMock();
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->select('joined_table.*')->from('foreign_table', 'joined_table');
        $queryBuilder->expects($this->once())->method('executeQuery')->willReturnCallback(
            static function () use ($connection, $queryBuilder) {
                self::assertNotNull($queryBuilder->getMaxResults(), 'The initial form must not load an unbounded relation.');
                self::assertSame(1, $queryBuilder->getMaxResults(), 'UID filters must be applied before LIMIT 1.');
                return $connection->executeQuery($queryBuilder->getSQL(), $queryBuilder->getParameters(), $queryBuilder->getParameterTypes());
            }
        );
        $subject = $this->getMockBuilder(TcaSelectTreeItems::class)
            ->setConstructorArgs([$this->get(IconFactory::class), new ItemTreeResolver(new ServiceLocator([]), new ServiceLocator([]), new ItemTreeBuilder())])
            ->onlyMethods(['buildForeignTableQueryBuilder'])
            ->getMock();
        $subject->expects($this->once())->method('buildForeignTableQueryBuilder')->willReturn($queryBuilder);
        $subject->injectIconFactory($this->get(IconFactory::class));

        $input = $this->initialFormInput();
        $input['pageTsConfig']['TCEFORM.']['tca_select_tree_items.']['select_tree.'] = $tsConfig;
        $result = $subject->addData($this->addTcaSchemata($input));

        self::assertTrue($result['processedTca']['columns']['select_tree']['_hasSelectableItems']);
        self::assertArrayNotHasKey('items', $result['processedTca']['columns']['select_tree']['config'], 'Retaining foreign items per tree field caused the memory regression.');
    }

    public static function initialFormRelationHandlingDataProvider(): iterable
    {
        yield 'available records' => [[], [], false, true, false];
        yield 'no records' => [['foreign_table_where' => ' AND uid > 5'], [], false, false, false];
        yield 'empty in debug mode' => [['foreign_table_where' => ' AND uid > 5'], [], true, true, true];
        yield 'showIfEmpty' => [['foreign_table_where' => ' AND uid > 5', 'showIfEmpty' => true], [], false, true, false];
        yield 'keepItems excludes all' => [[], ['keepItems' => ''], false, false, false];
        yield 'keepItems allows a later record' => [[], ['keepItems' => '3'], false, true, false];
        yield 'keepItems references a missing record' => [[], ['keepItems' => '999'], false, false, false];
        yield 'removeItems excludes all' => [[], ['removeItems' => '1,2,3,4,5'], false, false, false];
        yield 'configured SQL limit is preserved' => [['foreign_table_where' => ' ORDER BY uid LIMIT 1'], ['removeItems' => '1'], false, false, false];
        yield 'positive static item' => [['foreign_table_where' => ' AND uid > 5', 'items' => [['label' => 'Static', 'value' => 7]]], [], false, true, false];
        yield 'negative static item' => [['foreign_table_where' => ' AND uid > 5', 'items' => [['label' => 'Static', 'value' => -1]]], [], false, false, false];
        yield 'TSconfig item' => [['foreign_table_where' => ' AND uid > 5'], ['addItems.' => ['7' => 'TSconfig']], false, true, false];
        yield 'keepItems is applied before TSconfig additions, as in AJAX' => [['foreign_table_where' => ' AND uid > 5'], ['addItems.' => ['7' => 'TSconfig'], 'keepItems' => '1'], false, true, false];
        yield 'keepItems does not coerce a leading-zero UID' => [[], ['keepItems' => '03'], false, false, false];
        yield 'removeItems does not coerce leading-zero UIDs' => [[], ['removeItems' => '01,02,03,04,05'], false, true, false];
        yield 'filtered positive static item does not keep the field visible' => [['foreign_table_where' => ' AND uid > 5', 'items' => [['label' => 'Static', 'value' => 7]]], ['removeItems' => '7'], false, false, false];
    }

    #[Test]
    #[DataProvider('initialFormRelationHandlingDataProvider')]
    public function initialFormPreservesEmptyRelationHandling(array $configuration, array $tsConfig, bool $debug, bool $visible, bool $readOnly): void
    {
        $input = $this->initialFormInput();
        $input['databaseRow']['select_tree'] = '3';
        $input['processedTca']['columns']['select_tree']['config'] = array_replace($input['processedTca']['columns']['select_tree']['config'], $configuration);
        $input['pageTsConfig']['TCEFORM.']['tca_select_tree_items.']['select_tree.'] = $tsConfig;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['debug'] = $debug;
        $subject = $this->get(TcaSelectTreeItems::class);

        $emptyRelationsProvider = $this->get(TcaColumnsRemoveEmptyRelations::class);
        $result = $emptyRelationsProvider->addData($subject->addData($this->addTcaSchemata($input)));

        self::assertSame(['3'], $result['databaseRow']['select_tree']);
        self::assertSame($visible, isset($result['processedTca']['columns']['select_tree']));
        if ($visible) {
            self::assertSame($readOnly, $result['processedTca']['columns']['select_tree']['config']['readOnly'] ?? false);
            self::assertSame($readOnly, isset($result['processedTca']['columns']['select_tree']['config']['fieldInformation']['noSelectableItemsAvailable']));
        }
    }

    #[Test]
    public function initialFormContinuesAfterACompletelyFilteredBatch(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('foreign_table');
        for ($uid = 6; $uid <= 101; $uid++) {
            $connection->insert('foreign_table', ['uid' => $uid, 'pid' => 1, 'title' => 'Item ' . $uid]);
        }
        $input = $this->initialFormInput();
        $input['processedTca']['columns']['select_tree']['config']['authMode'] = 'explicitAllow';
        $GLOBALS['BE_USER']->user['admin'] = 0;
        $GLOBALS['BE_USER']->groupData['explicit_allowdeny'] = 'tca_select_tree_items:select_tree:101';
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['perms_everybody' => 1], ['uid' => 1]);
        $subject = $this->get(TcaSelectTreeItems::class);

        $result = $subject->addData($this->addTcaSchemata($input));

        self::assertTrue($result['processedTca']['columns']['select_tree']['_hasSelectableItems']);
    }

    #[Test]
    public function initialFormSkipsWorkspaceDeletePlaceholders(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 2, 'pid' => 0, 'title' => 'Deleted in workspace', 't3ver_oid' => 1, 't3ver_wsid' => 1, 't3ver_state' => 2]);
        $GLOBALS['BE_USER']->workspace = 1;
        $input = $this->initialFormInput();
        $input['processedTca']['columns']['select_tree']['config']['foreign_table'] = 'pages';
        $subject = $this->get(TcaSelectTreeItems::class);

        $result = $subject->addData($this->addTcaSchemata($input));

        self::assertFalse($result['processedTca']['columns']['select_tree']['_hasSelectableItems']);
    }

    private function initialFormInput(): array
    {
        return [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => ['uid' => 1, 'select_tree' => ''],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'foreign_table' => 'foreign_table',
                            'foreign_table_where' => ' ORDER BY uid',
                        ],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => false,
        ];
    }

    #[Test]
    public function addDataAddsTreeConfigurationForSelectTreeElement(): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '1',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'childrenField' => 'children_field',
                                'startingPoints' => 1,
                            ],
                            'foreign_table' => 'foreign_table',
                            'items' => [],
                            'maxitems' => 1,
                        ],
                    ],
                ],
            ],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $expected = $input;
        $expected['databaseRow']['select_tree'] = ['1'];
        $expected['processedTca']['columns']['select_tree']['config']['items'] = [
            [
                'identifier' => '1',
                'name' => 'Item 1',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 0,
                'hasChildren' => true,
                'selectable' => true,
                'checked' => true,
            ],
            [
                'identifier' => '2',
                'name' => 'Item 2',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 1,
                'hasChildren' => true,
                'selectable' => true,
                'checked' => false,
            ],
            [
                'identifier' => '4',
                'name' => 'Item 4',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 2,
                'hasChildren' => false,
                'selectable' => true,
                'checked' => false,
            ],
            [
                'identifier' => '3',
                'name' => 'Item 3',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 1,
                'hasChildren' => true,
                'selectable' => true,
                'checked' => false,
            ],
            [
                'identifier' => '5',
                'name' => 'Item 5',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 2,
                'hasChildren' => false,
                'selectable' => true,
                'checked' => false,
            ],
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        foreach ($expected as $key => $value) {
            self::assertEquals($value, $result[$key]);
        }
    }

    private function treeProviderInput(array $config, string $value, array $pageTsConfig = []): array
    {
        return [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => $value,
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => array_replace([
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeProvider' => RegionTreeProvider::class,
                            'maxitems' => 99,
                        ], $config),
                    ],
                ],
            ],
            'pageTsConfig' => $pageTsConfig,
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];
    }

    /**
     * @return list<string> "identifier:depth" per item, with "*" for checked items
     */
    private function treeShape(array $result): array
    {
        return array_map(
            static fn(array $item): string => $item['identifier'] . ':' . $item['depth'] . ($item['checked'] ? '*' : ''),
            $result['processedTca']['columns']['select_tree']['config']['items']
        );
    }

    #[Test]
    public function addDataBuildsTreeFromTreeProviderAfterStaticItems(): void
    {
        $input = $this->treeProviderInput(
            [
                'items' => [['label' => 'Static item', 'value' => 'static']],
                'treeConfig' => ['startingPoints' => 'europe'],
            ],
            'de,static,unknown'
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertSame(['static:0*', 'europe:0', 'de:1*', 'fr:1'], $this->treeShape($result));
        self::assertSame(['de', 'static', 'unknown'], $result['databaseRow']['select_tree']);
    }

    #[Test]
    public function addDataHandsAvailableRowsOfForeignTableToTreeProvider(): void
    {
        $input = $this->treeProviderInput(
            [
                'foreign_table' => 'foreign_table',
                'treeConfig' => ['startingPoints' => 'europe'],
            ],
            '3'
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertSame(['europe:0', 'de:1', 'fr:1', '1:1', '2:1', '3:1*', '4:1', '5:1'], $this->treeShape($result));
    }

    #[Test]
    public function addDataAppliesStartingPointsFromPageTsConfigToTreeProvider(): void
    {
        $input = $this->treeProviderInput(
            ['treeConfig' => ['startingPoints' => 'europe']],
            '',
            ['TCEFORM.' => ['tca_select_tree_items.' => ['select_tree.' => ['config.' => ['treeConfig.' => ['startingPoints' => 'asia']]]]]]
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertSame(['asia:0', 'jp:1'], $this->treeShape($result));
    }

    #[Test]
    public function addDataThrowsExceptionIfTreeProviderIsNoTreeProviderService(): void
    {
        $input = $this->treeProviderInput(['treeProvider' => \stdClass::class], '');

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1795606735);

        $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));
    }

    /**
     * A tree processor routes a database field through DatabaseItemTreeProvider. With a
     * processor that changes nothing, the items must equal the ones of the legacy tree.
     */
    public static function databaseTreeProviderBuildsSameTreeAsLegacyTreeDataProviderDataProvider(): \Generator
    {
        yield 'children field with starting point' => [
            null,
            0,
            'tca_select_tree_items',
            'select_tree',
            ['uid' => 1, 'select_tree' => '1'],
            [
                'type' => 'select',
                'renderType' => 'selectTree',
                'foreign_table' => 'foreign_table',
                'maxitems' => 1,
                'treeConfig' => ['childrenField' => 'children_field', 'startingPoints' => 1],
            ],
        ];
        yield 'children field with starting point, maximum levels and non-selectable levels' => [
            null,
            0,
            'tca_select_tree_items',
            'select_tree',
            ['uid' => 1, 'select_tree' => '2'],
            [
                'type' => 'select',
                'renderType' => 'selectTree',
                'foreign_table' => 'foreign_table',
                'maxitems' => 99,
                'treeConfig' => [
                    'childrenField' => 'children_field',
                    'startingPoints' => 1,
                    'appearance' => ['maxLevels' => 1, 'nonSelectableLevels' => '0'],
                ],
            ],
        ];
        foreach ([0, 1] as $workspaceId) {
            yield 'parent field without starting point in workspace ' . $workspaceId => [
                'sys_category_moved_in_workspace.csv',
                $workspaceId,
                'tca_select_tree_items',
                'select_tree',
                ['uid' => 1, 'select_tree' => '3'],
                [
                    'type' => 'select',
                    'renderType' => 'selectTree',
                    'foreign_table' => 'sys_category',
                    'foreign_table_where' => 'ORDER BY sys_category.sorting',
                    'maxitems' => 99,
                    'treeConfig' => ['parentField' => 'parent'],
                ],
            ];
        }
        yield 'parent field of the edited record' => [
            'parent_as_string.csv',
            0,
            'foreign_table',
            'parent_as_string',
            ['uid' => 21, 'parent_as_string' => ''],
            null,
        ];
    }

    #[DataProvider('databaseTreeProviderBuildsSameTreeAsLegacyTreeDataProviderDataProvider')]
    #[Test]
    public function databaseTreeProviderBuildsSameTreeAsLegacyTreeDataProvider(?string $fixture, int $workspaceId, string $table, string $field, array $row, ?array $config): void
    {
        if ($fixture !== null) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/' . $fixture);
        }
        $GLOBALS['BE_USER']->workspace = $workspaceId;
        $config ??= $GLOBALS['TCA'][$table]['columns'][$field]['config'];
        $input = [
            'tableName' => $table,
            'effectivePid' => 1,
            'databaseRow' => $row,
            'processedTca' => ['columns' => [$field => ['config' => $config]]],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];
        $legacyResult = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));
        $input['processedTca']['columns'][$field]['config']['treeProcessors'] = [10 => ['class' => RemoveNodesProcessor::class]];

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertNotSame([], $legacyResult['processedTca']['columns'][$field]['config']['items']);
        self::assertSame(
            $legacyResult['processedTca']['columns'][$field]['config']['items'],
            $result['processedTca']['columns'][$field]['config']['items']
        );
    }

    /**
     * The legacy tree shows several starting points below a virtual root node on level 0 and
     * repeats overlapping starting points. Here they are root nodes, shown once, which keep
     * level 1 for "nonSelectableLevels".
     */
    #[Test]
    public function databaseTreeProviderShowsSeveralStartingPointsAsRootsOnLevelOne(): void
    {
        $input = $this->treeProviderInput(
            [
                'foreign_table' => 'foreign_table',
                'treeProvider' => '',
                'treeConfig' => [
                    'childrenField' => 'children_field',
                    'startingPoints' => '1,3',
                    'appearance' => ['nonSelectableLevels' => '1'],
                ],
                'treeProcessors' => [10 => ['class' => RemoveNodesProcessor::class]],
            ],
            '2'
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertSame(['1:0', '2:1*', '4:2', '3:1', '5:2'], $this->treeShape($result));
        self::assertSame(
            ['1' => false, '2' => true, '4' => true, '3' => true, '5' => true],
            array_column($result['processedTca']['columns']['select_tree']['config']['items'], 'selectable', 'identifier')
        );
    }

    #[Test]
    public function databaseTreeProviderMarksDescendantsAsUnselectableForSeveralParents(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/several_parents.csv');
        $config = $GLOBALS['TCA']['foreign_table']['columns']['parents']['config'];
        $config['treeProcessors'] = [10 => ['class' => RemoveNodesProcessor::class]];
        $input = [
            'tableName' => 'foreign_table',
            'effectivePid' => 1,
            'databaseRow' => ['uid' => 11, 'parents' => ''],
            'processedTca' => ['columns' => ['parents' => ['config' => $config]]],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        $selectable = array_intersect_key(
            array_column($result['processedTca']['columns']['parents']['config']['items'], 'selectable', 'identifier'),
            array_flip([11, 12, 13, 14, 15])
        );
        ksort($selectable);
        self::assertSame([11 => false, 12 => false, 13 => false, 14 => true, 15 => false], $selectable);
    }

    #[Test]
    public function treeProcessorsRunInOrderOfTheirKeysWithTheirParameters(): void
    {
        $input = $this->treeProviderInput(
            [
                'foreign_table' => 'foreign_table',
                'treeProvider' => '',
                'treeConfig' => ['childrenField' => 'children_field', 'startingPoints' => 1],
                'treeProcessors' => [
                    20 => ['class' => PrefixLabelsProcessor::class, 'parameters' => ['prefix' => 'B ']],
                    10 => ['class' => PrefixLabelsProcessor::class, 'parameters' => ['prefix' => 'A ']],
                    15 => ['class' => RemoveNodesProcessor::class, 'parameters' => ['identifiers' => [3]]],
                ],
            ],
            '2'
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        $items = $result['processedTca']['columns']['select_tree']['config']['items'];
        self::assertSame(['1:0', '2:1*', '4:2'], $this->treeShape($result));
        self::assertSame('B A Item 1', $items[0]['name']);
    }

    #[Test]
    public function treeProcessorsAdjustNodesOfTreeProvider(): void
    {
        $input = $this->treeProviderInput(
            ['treeProcessors' => [10 => ['class' => RemoveNodesProcessor::class, 'parameters' => ['identifiers' => ['europe']]]]],
            ''
        );

        $result = $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));

        self::assertSame(['asia:0', 'jp:1'], $this->treeShape($result));
    }

    #[Test]
    public function addDataThrowsExceptionIfTreeProcessorIsNoTreeProcessorService(): void
    {
        $input = $this->treeProviderInput(['treeProcessors' => [10 => ['class' => \stdClass::class]]], '');

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1796330433);

        $this->get(TcaSelectTreeItems::class)->addData($this->addTcaSchemata($input));
    }

    #[Test]
    public function addDataKeepsDatabaseValuesForDataProviderWithoutForeignTable(): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => 'de,ch',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'dataProvider' => TreeDataProviderWithoutDatabaseFixture::class,
                            ],
                            'items' => [],
                        ],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => false,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        self::assertSame(['de', 'ch'], $result['databaseRow']['select_tree']);
    }

    public static function addDataBuildsParentFieldTreeFromRecordsOfCurrentWorkspaceDataProvider(): \Generator
    {
        yield 'live workspace' => [
            0,
            ['1' => 1, '3' => 2, '2' => 1],
        ];
        yield 'category moved to another parent in workspace' => [
            1,
            ['1' => 1, '2' => 1, '3' => 2],
        ];
    }

    #[DataProvider('addDataBuildsParentFieldTreeFromRecordsOfCurrentWorkspaceDataProvider')]
    #[Test]
    public function addDataBuildsParentFieldTreeFromRecordsOfCurrentWorkspace(int $workspaceId, array $expectedDepthByIdentifier): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/sys_category_moved_in_workspace.csv');
        $GLOBALS['BE_USER']->workspace = $workspaceId;
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'parentField' => 'parent',
                            ],
                            'foreign_table' => 'sys_category',
                            'foreign_table_where' => 'ORDER BY sys_category.sorting',
                            'items' => [],
                            'maxitems' => 99,
                        ],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        $depthByIdentifier = array_column($result['processedTca']['columns']['select_tree']['config']['items'], 'depth', 'identifier');
        unset($depthByIdentifier['0']);
        self::assertSame($expectedDepthByIdentifier, $depthByIdentifier);
    }

    #[Test]
    public function addDataMarksDescendantsAsUnselectableForParentFieldWithSeveralParents(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/several_parents.csv');
        $input = [
            'tableName' => 'foreign_table',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 11,
                'parents' => '',
            ],
            'processedTca' => [
                'columns' => [
                    'parents' => [
                        'config' => $GLOBALS['TCA']['foreign_table']['columns']['parents']['config'],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        $selectable = array_intersect_key(
            array_column($result['processedTca']['columns']['parents']['config']['items'], 'selectable', 'identifier'),
            array_flip([11, 12, 13, 14, 15])
        );
        ksort($selectable);
        self::assertSame([11 => false, 12 => false, 13 => false, 14 => true, 15 => false], $selectable);
    }

    /**
     * A single parent stored in a string column cannot be joined with the integer uid
     * on every platform, so its descendants are resolved without the recursive query.
     */
    #[Test]
    public function addDataMarksDescendantsAsUnselectableForSingleParentInStringColumn(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/TcaSelectTreeItems/parent_as_string.csv');
        $input = [
            'tableName' => 'foreign_table',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 21,
                'parent_as_string' => '',
            ],
            'processedTca' => [
                'columns' => [
                    'parent_as_string' => [
                        'config' => $GLOBALS['TCA']['foreign_table']['columns']['parent_as_string']['config'],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        $selectable = array_intersect_key(
            array_column($result['processedTca']['columns']['parent_as_string']['config']['items'], 'selectable', 'identifier'),
            array_flip([21, 22, 23, 24])
        );
        ksort($selectable);
        self::assertSame([21 => false, 22 => false, 23 => false, 24 => true], $selectable);
    }

    private function addTcaSchemata(array $result): array
    {
        if (isset($result['tcaSchemata'])) {
            return $result;
        }
        $tca = $result['fullTca'] ?? $GLOBALS['TCA'];
        if (!isset($tca[$result['tableName']]) && isset($result['processedTca'])) {
            $tca[$result['tableName']] = $result['processedTca'];
        }
        $result['tcaSchemata'] = $this->get(TcaSchemaBuilder::class)->buildFromStructure($tca);
        return $result;
    }

    #[Test]
    public function addDataHandsPageTsConfigSettingsOverToTableConfigurationTree(): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '1',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'childrenField' => 'children_field',
                            ],
                            'foreign_table' => 'foreign_table',
                            'items' => [
                                ['label' => 'static empty value item', 'value' => '', 'icon' => 'foo-icon'],
                                ['label' => 'static item foo', 'value' => 1, 'icon' => 'foo-icon'],
                                ['label' => 'static item bar', 'value' => 2, 'icon' => 'bar-icon'],
                            ],
                            'maxitems' => 1,
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'tca_select_tree_items.' => [
                        'select_tree.' => [
                            'config.' => [
                                'treeConfig.' => [
                                    'startingPoints' => '1',
                                    'appearance.' => [
                                        'expandAll' => 1,
                                        'maxLevels' => 1,
                                        'nonSelectableLevels' => '0,1',
                                    ],
                                ],
                            ],
                            'altLabels' => 'alt static empty value item',
                            'altLabels.' => [
                                1 => 'alt static item foo',
                                2 => 'alt static item bar',
                            ],
                            'altIcons.' => [
                                1 => 'foo-alt-icon',
                                2 => 'bar-alt-icon',
                            ],
                        ],
                    ],
                ],
            ],
            'site' => null,
            'selectTreeCompileItems' => true,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        $resultItems = $result['processedTca']['columns']['select_tree']['config']['items'];
        $expectedItems = [
            [
                'identifier' => '',
                'name' => 'alt static empty value item',
                'icon' => 'foo-icon',
                'iconOverlay' => '', // @todo for non-static items this is called `overlayIcon`. Bug?
                'depth' => 0,
                'hasChildren' => false,
                'selectable' => true,
                'checked' => false,
            ],
            [
                'identifier' => 1,
                'name' => 'alt static item foo',
                'icon' => 'foo-alt-icon',
                'iconOverlay' => '', // @todo for non-static items this is called `overlayIcon`. Bug?
                'depth' => 0,
                'hasChildren' => false,
                'selectable' => true,
                'checked' => true,
            ],
            [
                'identifier' => 2,
                'name' => 'alt static item bar',
                'icon' => 'bar-alt-icon',
                'iconOverlay' => '', // @todo for non-static items this is called `overlayIcon`. Bug?
                'depth' => 0,
                'hasChildren' => false,
                'selectable' => true,
                'checked' => false,
            ],
            [
                'identifier' => '1',
                'name' => 'Item 1',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 0,
                'hasChildren' => true,
                'selectable' => false,
                'checked' => false,
            ],
            [
                'identifier' => '2',
                'name' => 'Item 2',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 1,
                'hasChildren' => false,
                'selectable' => false,
                'checked' => false,
            ],
            [
                'identifier' => '3',
                'name' => 'Item 3',
                'icon' => 'default-not-found',
                'overlayIcon' => '',
                'depth' => 1,
                'hasChildren' => false,
                'selectable' => false,
                'checked' => false,
            ],
        ];

        self::assertTrue($result['processedTca']['columns']['select_tree']['config']['treeConfig']['appearance']['expandAll']);
        self::assertEquals($expectedItems, $resultItems);
    }

    public static function addDataHandsSiteConfigurationOverToTableConfigurationTreeDataProvider(): array
    {
        return [
            'one setting' => [
                'inputStartingPoints' => '42,###SITE:categories.contentCategory###,12',
                'expectedStartingPoints' => '42,4711,12',
                'site' => new Site('some-site', 1, ['rootPageId' => 1, 'categories' => ['contentCategory' => 4711]]),
            ],
            'two settings' => [
                'inputStartingPoints' => '42,###SITE:categories.contentCategory###,12,###SITE:foobar###',
                'expectedStartingPoints' => '42,4711,12,1',
                'site' => new Site('some-site', 1, ['rootPageId' => 1, 'foobar' => 1, 'categories' => ['contentCategory' => 4711]]),
            ],
        ];
    }

    #[DataProvider('addDataHandsSiteConfigurationOverToTableConfigurationTreeDataProvider')]
    #[Test]
    public function addDataHandsSiteConfigurationOverToTableConfigurationTree(string $inputStartingPoints, string $expectedStartingPoints, Site $site): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '1',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'childrenField' => 'children_field',
                                'startingPoints' => $inputStartingPoints,
                                'appearance' => [
                                    'expandAll' => true,
                                    'maxLevels' => 4,
                                ],
                            ],
                            'foreign_table' => 'foreign_table',
                            'maxitems' => 1,
                        ],
                    ],
                ],
            ],
            'site' => $site,
            'selectTreeCompileItems' => true,
        ];

        $selectItems = $this->get(TcaSelectTreeItems::class);
        $result = $selectItems->addData($this->addTcaSchemata($input));

        $resultStartingPoints = $result['processedTca']['columns']['select_tree']['config']['treeConfig']['startingPoints'];
        self::assertSame($expectedStartingPoints, $resultStartingPoints);
    }

    public static function addDataResolvesMarkersInStartingPointsDataProvider(): array
    {
        return [
            'current pid' => [
                'inputStartingPoints' => '###CURRENT_PID###',
                'expectedStartingPoints' => '1',
                'rootline' => [],
                'pageTsConfig' => [],
            ],
            'site root from rootline' => [
                'inputStartingPoints' => '###SITEROOT###',
                'expectedStartingPoints' => '5',
                'rootline' => [['uid' => 1, 'is_siteroot' => 0], ['uid' => 5, 'is_siteroot' => 1]],
                'pageTsConfig' => [],
            ],
            'page tsconfig id' => [
                'inputStartingPoints' => '###PAGE_TSCONFIG_ID###',
                'expectedStartingPoints' => '13',
                'rootline' => [],
                'pageTsConfig' => ['PAGE_TSCONFIG_ID' => '13'],
            ],
            'page tsconfig idlist' => [
                'inputStartingPoints' => '###PAGE_TSCONFIG_IDLIST###',
                'expectedStartingPoints' => '13,14',
                'rootline' => [],
                'pageTsConfig' => ['PAGE_TSCONFIG_IDLIST' => '13, 14, invalid'],
            ],
            'unresolved markers are removed' => [
                'inputStartingPoints' => '42,###PAGE_TSCONFIG_ID###,###SITEROOT###,12',
                'expectedStartingPoints' => '42,12',
                'rootline' => [],
                'pageTsConfig' => [],
            ],
            'marker combined with site configuration marker' => [
                'inputStartingPoints' => '###CURRENT_PID###,###SITE:categories.contentCategory###',
                'expectedStartingPoints' => '1,4711',
                'rootline' => [],
                'pageTsConfig' => [],
            ],
        ];
    }

    #[DataProvider('addDataResolvesMarkersInStartingPointsDataProvider')]
    #[Test]
    public function addDataResolvesMarkersInStartingPoints(string $inputStartingPoints, string $expectedStartingPoints, array $rootline, array $pageTsConfig): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '1',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'childrenField' => 'children_field',
                                'startingPoints' => $inputStartingPoints,
                            ],
                            'foreign_table' => 'foreign_table',
                            'maxitems' => 1,
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'tca_select_tree_items.' => [
                        'select_tree.' => $pageTsConfig,
                    ],
                ],
            ],
            'rootline' => $rootline,
            'site' => new Site('some-site', 1, ['rootPageId' => 1, 'categories' => ['contentCategory' => 4711]]),
            'selectTreeCompileItems' => true,
        ];

        $result = $this->createSubject()->addData($this->addTcaSchemata($input));

        self::assertSame($expectedStartingPoints, $result['processedTca']['columns']['select_tree']['config']['treeConfig']['startingPoints']);
    }

    #[Test]
    public function addDataResolvesMarkersInStartingPointsOverriddenByPageTsConfig(): void
    {
        $input = [
            'tableName' => 'tca_select_tree_items',
            'effectivePid' => 1,
            'databaseRow' => [
                'uid' => 1,
                'select_tree' => '1',
            ],
            'processedTca' => [
                'columns' => [
                    'select_tree' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectTree',
                            'treeConfig' => [
                                'childrenField' => 'children_field',
                                'startingPoints' => '42',
                            ],
                            'foreign_table' => 'foreign_table',
                            'maxitems' => 1,
                        ],
                    ],
                ],
            ],
            'pageTsConfig' => [
                'TCEFORM.' => [
                    'tca_select_tree_items.' => [
                        'select_tree.' => [
                            'config.' => [
                                'treeConfig.' => [
                                    'startingPoints' => '###CURRENT_PID###,###SITE:categories.contentCategory###',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'rootline' => [],
            'site' => new Site('some-site', 1, ['rootPageId' => 1, 'categories' => ['contentCategory' => 4711]]),
            'selectTreeCompileItems' => true,
        ];

        $result = $this->createSubject()->addData($this->addTcaSchemata($input));

        self::assertSame('1,4711', $result['processedTca']['columns']['select_tree']['config']['treeConfig']['startingPoints']);
    }

    private function createSubject(): TcaSelectTreeItems
    {
        $subject = $this->get(TcaSelectTreeItems::class);
        return $subject;
    }
}
