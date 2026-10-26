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
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Workspaces\Domain\Model\WorkspaceStage;
use TYPO3\CMS\Workspaces\Domain\Repository\WorkspaceRepository;
use TYPO3\CMS\Workspaces\Domain\Repository\WorkspaceStageRepository;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StagesServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    public static function stagesForWorkspaceUserDataProvider(): array
    {
        return [
            'member who may publish' => [2, [0, 5, -20]],
            'reviewer of the review stage' => [3, [0, 5, -10, -20]],
            'workspace owner' => [4, [0, 5, -10, -20]],
        ];
    }

    #[Test]
    #[DataProvider('stagesForWorkspaceUserDataProvider')]
    public function getStagesForWSUserReturnsStagesTheUserMaySendRecordsTo(int $userId, array $expectedStageIds): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/stage_permissions.csv');
        $backendUser = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $backendUser->setWorkspace(1);
        $stages = $this->get(WorkspaceStageRepository::class)->findAllStagesByWorkspace(
            $backendUser,
            $this->get(WorkspaceRepository::class)->findByUid(1)
        );

        $stagesForUser = $this->get(StagesService::class)->getStagesForWSUser($stages);

        self::assertSame($expectedStageIds, array_map(static fn(WorkspaceStage $stage): int => $stage->uid, $stagesForUser));
    }
}
