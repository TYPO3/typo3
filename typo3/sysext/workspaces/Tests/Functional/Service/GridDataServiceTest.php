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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Workspaces\Domain\Repository\WorkspaceRepository;
use TYPO3\CMS\Workspaces\Domain\Repository\WorkspaceStageRepository;
use TYPO3\CMS\Workspaces\Event\AfterDataGeneratedForWorkspaceEvent;
use TYPO3\CMS\Workspaces\Service\GridDataService;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\CMS\Workspaces\Service\WorkspaceService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class GridDataServiceTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8', 'iso' => 'en'],
        'SQ' => ['id' => 0, 'title' => 'Albanian', 'locale' => 'sq_AL.UTF8', 'iso' => 'sq'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];
    private ?BackendUserAuthentication $backendUser = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content.csv');

        $this->backendUser = $this->setUpBackendUser(1);
        $this->backendUser->workspace = 91;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
    }

    public static function getRowDetailsThrowsExceptionDataProvider(): \Generator
    {
        $editStage = StagesService::STAGE_EDIT_ID;
        yield 'non-existing table' => ['table' => 'does-not-exist', 'liveId' => 0, 'versionId' => 0, 'stage' => $editStage];
        yield 'workspace-unaware table' => ['table' => 'sys_note', 'liveId' => 0, 'versionId' => 0, 'stage' => $editStage];
    }

    #[Test]
    #[DataProvider('getRowDetailsThrowsExceptionDataProvider')]
    public function getRowDetailsThrowsException(string $table, int $liveId, int $versionId, int $stage): void
    {
        $workspace = $this->get(WorkspaceRepository::class)->findByUid($this->backendUser->workspace);
        $stages = $this->get(WorkspaceStageRepository::class)->findAllStagesByWorkspace(
            $this->backendUser,
            $workspace
        );

        $instruction = new \stdClass();
        $instruction->table = $table;
        $instruction->t3ver_oid = $liveId;
        $instruction->uid = $versionId;
        $instruction->stage = $stage;

        $subject = $this->get(GridDataService::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1756882012);
        $subject->getRowDetails($stages, $instruction);
    }

    #[Test]
    public function getRowDetailsReturnsEmptyStageInformationForAStageThatNoLongerExists(): void
    {
        $workspace = $this->get(WorkspaceRepository::class)->findByUid($this->backendUser->workspace);
        $stages = $this->get(WorkspaceStageRepository::class)->findAllStagesByWorkspace(
            $this->backendUser,
            $workspace
        );

        $instruction = new \stdClass();
        $instruction->table = 'tt_content';
        $instruction->t3ver_oid = 1;
        $instruction->uid = 101;
        $instruction->stage = 5;

        $result = $this->get(GridDataService::class)->getRowDetails($stages, $instruction);

        self::assertSame('', $result['data'][0]['label_Stage']);
        self::assertSame(0, $result['data'][0]['stage_position']);
    }

    #[Test]
    public function getRowDetailsShowsDifferencesOfMmRelations(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content-categories.csv');
        $workspace = $this->get(WorkspaceRepository::class)->findByUid($this->backendUser->workspace);
        $stages = $this->get(WorkspaceStageRepository::class)->findAllStagesByWorkspace(
            $this->backendUser,
            $workspace
        );

        $instruction = new \stdClass();
        $instruction->table = 'tt_content';
        $instruction->t3ver_oid = 2;
        $instruction->uid = 102;
        $instruction->stage = 0;

        $result = $this->get(GridDataService::class)->getRowDetails($stages, $instruction);
        $differences = array_column($result['data'][0]['diff'], 'content', 'field');

        // Both rows carry no workspace overlay, so each resolves its own MM relations:
        // the live record keeps its category, the workspace version adds one
        self::assertArrayHasKey('categories', $differences);
        self::assertStringContainsString('<ins>', $differences['categories']);
        self::assertStringNotContainsString('<del>', $differences['categories']);
    }

    #[Test]
    public function generateGridListFromVersionsRendersRecordsInAStageThatNoLongerExists(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content-removed-stage.csv');

        $result = $this->generateGridList();

        $rows = array_column($result['data'], null, 'id');
        self::assertArrayHasKey('tt_content:103', $rows);
        self::assertSame('', $rows['tt_content:103']['label_Stage']);
    }

    #[Test]
    public function generateGridListFromVersionsSortsRecordsByPageTreeAndLabel(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content-sorting.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/pages-sorting.csv');

        $result = $this->generateGridList();

        self::assertSame(
            ['tt_content:301', 'tt_content:101', 'pages:102', 'tt_content:201', 'tt_content:401'],
            array_column($result['data'], 'id')
        );
    }

    #[Test]
    public function generateGridListFromVersionsSortsRecordsByThePageTreeOfTheWorkspace(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content-sorting.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/pages-sorting.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/pages-sorting-moved.csv');

        $result = $this->generateGridList();

        self::assertSame(
            ['tt_content:301', 'tt_content:101', 'pages:102', 'pages:104', 'tt_content:201', 'tt_content:401', 'tt_content:501'],
            array_column($result['data'], 'id')
        );
    }

    #[Test]
    public function generateGridListFromVersionsReturnsNoAdditionalColumnsWithoutListener(): void
    {
        $result = $this->generateGridList();

        self::assertSame([], $result['additionalColumns']);
        self::assertNotEmpty($result['data']);
        foreach ($result['data'] as $row) {
            self::assertArrayNotHasKey('additional', $row);
        }
    }

    #[Test]
    public function generateGridListFromVersionsRendersAdditionalColumnsAddedToTheDataArray(): void
    {
        $this->registerAdditionalColumnListener(static function (array $row): ?array {
            if ($row['table'] !== 'tt_content') {
                return null;
            }
            return [
                'label' => 'Scheduled',
                'value' => '2026-03-01',
                'icon' => 'actions-clock',
                'title' => 'in 3 days',
                'url' => '/typo3/module/scheduled',
            ];
        });

        $result = $this->generateGridList();

        self::assertSame(['scheduled' => 'Scheduled'], $result['additionalColumns']);

        $rowsWithValue = array_filter($result['data'], static fn(array $row): bool => isset($row['additional']));
        self::assertCount(1, $rowsWithValue);
        $row = array_pop($rowsWithValue);
        self::assertSame('tt_content:101', $row['id']);
        self::assertSame(
            [
                'label' => 'Scheduled',
                'value' => '2026-03-01',
                'icon' => 'actions-clock',
                'title' => 'in 3 days',
                'url' => '/typo3/module/scheduled',
            ],
            $row['additional']['scheduled']
        );
    }

    #[Test]
    public function additionalColumnLabelFallsBackToTheColumnIdentifier(): void
    {
        $this->registerAdditionalColumnListener(static fn(array $row): array => ['value' => 'no label given']);

        $result = $this->generateGridList();

        self::assertSame(['scheduled' => 'scheduled'], $result['additionalColumns']);
    }

    #[Test]
    public function additionalColumnsAreDeterminedFromAllRowsAndNotOnlyFromTheCurrentPage(): void
    {
        $this->registerAdditionalColumnListener(static function (array $row): ?array {
            if ($row['table'] !== 'pages') {
                return null;
            }
            return ['label' => 'Scheduled', 'value' => '2026-03-01'];
        });

        $firstPage = $this->generateGridList(1);

        // The only row carrying a value is not part of the first page, the column is rendered nevertheless
        self::assertCount(1, $firstPage['data']);
        self::assertSame('tt_content:101', $firstPage['data'][0]['id']);
        self::assertArrayNotHasKey('additional', $firstPage['data'][0]);
        self::assertSame(['scheduled' => 'Scheduled'], $firstPage['additionalColumns']);
    }

    #[Test]
    public function generateGridListFromVersionsAddsTheActionsOfTheModuleToEveryRow(): void
    {
        $result = $this->generateGridList();

        $rows = array_column($result['data'], null, 'id');
        self::assertSame(
            ['preview', 'qrcode', 'open', 'version', 'expand', 'changes', 'publish', 'remove'],
            array_keys($rows['tt_content:101']['actions'])
        );
        self::assertSame(['group' => 'element', 'enabled' => true], $rows['tt_content:101']['actions']['open']);
        // The record has no sub items and is not part of a collection
        self::assertFalse($rows['tt_content:101']['actions']['expand']['enabled']);
    }

    #[Test]
    public function actionsCanBeDisabledHiddenAndAddedByListeners(): void
    {
        $this->registerDataListener(static function (array $row): array {
            return [
                'publish' => ['enabled' => false],
                'remove' => ['visible' => false],
                'schedule' => ['icon' => 'actions-clock', 'title' => 'Schedule publication'],
            ];
        });

        $result = $this->generateGridList();

        $actions = array_column($result['data'], null, 'id')['tt_content:101']['actions'];
        // Turning an action off keeps everything else the module knows about it
        self::assertSame(['group' => 'version', 'enabled' => false], $actions['publish']);
        self::assertSame(['group' => 'version', 'enabled' => true, 'visible' => false], $actions['remove']);
        self::assertSame(
            ['group' => 'custom', 'icon' => 'actions-clock', 'title' => 'Schedule publication'],
            $actions['schedule']
        );
    }

    public static function languageOfMovedRecordsDataProvider(): \Generator
    {
        yield 'record moved on the English site' => ['identifier' => 'tt_content:102', 'expectedLanguage' => 'English'];
        yield 'record moved on the Albanian site' => ['identifier' => 'tt_content:203', 'expectedLanguage' => 'Albanian'];
    }

    /**
     * Moved records come without "pid", only with "wspid" and "livepid". The language must still be
     * resolved from the site of the record, not from all sites: the site "albania" comes first in
     * the alphabetical order of the site identifiers and must not win for a record of "main".
     */
    #[Test]
    #[DataProvider('languageOfMovedRecordsDataProvider')]
    public function generateGridListFromVersionsShowsTheLanguageOfTheSiteAMovedRecordBelongsTo(string $identifier, string $expectedLanguage): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/GridData/tt_content-moved.csv');
        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', 'https://example.com/')],
        );
        $this->writeSiteConfiguration(
            'albania',
            $this->buildSiteConfiguration(10, 'https://example.al/'),
            [$this->buildDefaultLanguageConfiguration('SQ', 'https://example.al/')],
        );

        $result = $this->generateGridList();

        $rows = array_column($result['data'], null, 'id');
        self::assertSame($expectedLanguage, $rows[$identifier]['language']['title']);
    }

    /**
     * Registers a listener that merges the given actions into every row, the way a third party
     * extension would do it.
     */
    private function registerDataListener(callable $actionsForRow): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'workspace-actions-listener',
            static function (AfterDataGeneratedForWorkspaceEvent $event) use ($actionsForRow): void {
                $data = $event->getData();
                foreach ($data as $identifier => $row) {
                    $data[$identifier]['actions'] = $actionsForRow($row);
                }
                $event->setData($data);
            }
        );
        $container->get(ListenerProvider::class)
            ->addListener(AfterDataGeneratedForWorkspaceEvent::class, 'workspace-actions-listener');
    }

    /**
     * Registers a listener that adds an "additional" section to every row for which the
     * given callback returns one, the way a third party extension would do it.
     */
    private function registerAdditionalColumnListener(callable $valueForRow): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'after-data-generated-for-workspace-listener',
            static function (AfterDataGeneratedForWorkspaceEvent $event) use ($valueForRow): void {
                $data = $event->getData();
                foreach ($data as $identifier => $row) {
                    $value = $valueForRow($row);
                    if ($value !== null) {
                        $data[$identifier]['additional']['scheduled'] = $value;
                    }
                }
                $event->setData($data);
            }
        );
        $container->get(ListenerProvider::class)
            ->addListener(AfterDataGeneratedForWorkspaceEvent::class, 'after-data-generated-for-workspace-listener');
    }

    private function generateGridList(?int $limit = null): array
    {
        $workspace = $this->get(WorkspaceRepository::class)->findByUid($this->backendUser->workspace);
        $stages = $this->get(WorkspaceStageRepository::class)->findAllStagesByWorkspace(
            $this->backendUser,
            $workspace
        );
        $versions = $this->get(WorkspaceService::class)->selectVersionsInWorkspace(
            $this->backendUser->workspace,
            -99,
            -1,
            999
        );

        $parameter = new \stdClass();
        if ($limit !== null) {
            $parameter->limit = $limit;
        }

        return $this->get(GridDataService::class)->generateGridListFromVersions($stages, $versions, $parameter);
    }
}
