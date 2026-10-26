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

namespace TYPO3\CMS\Workspaces\Tests\Functional\DataHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Controller\WorkspacesAjaxController;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Non-admin users may only send a workspace record of their current workspace to
 * its current stage, any stage before it or the stage directly after it. Workspace
 * owners may send it to any stage of the workspace.
 */
final class ChangeStagePermissionTest extends FunctionalTestCase
{
    private const MEMBER = 2;
    private const REVIEWER = 3;
    private const OWNER = 4;
    private const LIVE_EDITOR = 5;
    private const SECOND_REVIEWER = 6;

    protected array $coreExtensionsToLoad = ['workspaces'];
    protected array $testExtensionsToLoad = ['typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_csv'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/stage_permissions.csv');
    }

    private function setUpUserInWorkspace(int $userId, int $workspaceId): void
    {
        $backendUser = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $backendUser->setWorkspace($workspaceId);
        self::assertSame($workspaceId, $backendUser->workspace);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspaceId));
    }

    private function processCommandMap(array $commandMap): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commandMap);
        $dataHandler->process_cmdmap();
        return $dataHandler;
    }

    private function fetchStage(int $uid, string $table = 'tt_content'): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable($table)
            ->select(['t3ver_stage'], $table, ['uid' => $uid])
            ->fetchOne();
    }

    #[Test]
    public function memberCanSendRecordToNextStage(): void
    {
        $this->setUpUserInWorkspace(self::MEMBER, 1);
        $this->processCommandMap(['tt_content' => [2 => ['change_stage' => ['stage' => 5]]]]);
        self::assertSame(5, $this->fetchStage(2));
    }

    #[Test]
    public function memberCanSendRecordToReadyToPublishInWorkspaceWithoutCustomStages(): void
    {
        $this->setUpUserInWorkspace(self::MEMBER, 2);
        $this->processCommandMap(['tt_content' => [4 => ['change_stage' => ['stage' => -10]]]]);
        self::assertSame(-10, $this->fetchStage(4));
    }

    public static function stagesNotOfferedToMemberDataProvider(): array
    {
        return [
            'ready to publish behind a review stage' => [-10],
            'publish execute pseudo stage' => [-20],
            'negative stage unknown to the workspace' => [-5],
            'stage unknown to the workspace' => [4711],
            'stage of another workspace the user is responsible for' => [6],
        ];
    }

    #[Test]
    #[DataProvider('stagesNotOfferedToMemberDataProvider')]
    public function memberCannotSendRecordToStageNotOfferedToThem(int $stage): void
    {
        $this->setUpUserInWorkspace(self::MEMBER, 1);
        $dataHandler = $this->processCommandMap(['tt_content' => [2 => ['change_stage' => ['stage' => $stage]]]]);
        self::assertSame(0, $this->fetchStage(2));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    #[Test]
    public function legacySetStageCommandIsRestrictedToStagesOfferedToMember(): void
    {
        $this->setUpUserInWorkspace(self::MEMBER, 1);
        $dataHandler = $this->processCommandMap(['tt_content' => [2 => ['version' => ['action' => 'setStage', 'stageId' => -10]]]]);
        self::assertSame(0, $this->fetchStage(2));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    #[Test]
    public function reviewerCanSendRecordFromTheirStageToNextStage(): void
    {
        $this->setUpUserInWorkspace(self::REVIEWER, 1);
        $this->processCommandMap(['tt_content' => [6 => ['change_stage' => ['stage' => -10]]]]);
        self::assertSame(-10, $this->fetchStage(6));
    }

    #[Test]
    public function reviewerCanSendRecordFromTheirStageBackToEditStage(): void
    {
        $this->setUpUserInWorkspace(self::REVIEWER, 1);
        $this->processCommandMap(['tt_content' => [6 => ['change_stage' => ['stage' => 0]]]]);
        self::assertSame(0, $this->fetchStage(6));
    }

    #[Test]
    public function ownerCanSendRecordToAnyStageOfTheWorkspace(): void
    {
        $this->setUpUserInWorkspace(self::OWNER, 1);
        $this->processCommandMap(['tt_content' => [2 => ['change_stage' => ['stage' => -10]]]]);
        self::assertSame(-10, $this->fetchStage(2));
    }

    public static function stagesNotOfferedToOwnerDataProvider(): array
    {
        return [
            'publish execute pseudo stage' => [-20],
            'stage of another workspace' => [6],
        ];
    }

    #[Test]
    #[DataProvider('stagesNotOfferedToOwnerDataProvider')]
    public function ownerCannotSendRecordToStageOutsideTheWorkspace(int $stage): void
    {
        $this->setUpUserInWorkspace(self::OWNER, 1);
        $dataHandler = $this->processCommandMap(['tt_content' => [2 => ['change_stage' => ['stage' => $stage]]]]);
        self::assertSame(0, $this->fetchStage(2));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    public static function stageChangesInLiveWorkspaceDataProvider(): array
    {
        $changeStage = ['change_stage' => ['stage' => 5]];
        $legacySetStage = ['version' => ['action' => 'setStage', 'stageId' => 5]];
        return [
            'user without workspace membership, change_stage' => [self::LIVE_EDITOR, $changeStage],
            'user without workspace membership, legacy setStage' => [self::LIVE_EDITOR, $legacySetStage],
            'member of the workspace, change_stage' => [self::MEMBER, $changeStage],
            'member of the workspace, legacy setStage' => [self::MEMBER, $legacySetStage],
        ];
    }

    #[Test]
    #[DataProvider('stageChangesInLiveWorkspaceDataProvider')]
    public function userInLiveWorkspaceCannotChangeStageOfWorkspaceRecord(int $userId, array $command): void
    {
        $this->setUpUserInWorkspace($userId, 0);
        $dataHandler = $this->processCommandMap(['tt_content' => [2 => $command]]);
        self::assertSame(0, $this->fetchStage(2));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    #[Test]
    public function reviewerCannotChangeStageOfRecordInStageTheyAreNotResponsibleFor(): void
    {
        $this->setUpUserInWorkspace(self::REVIEWER, 4);
        $dataHandler = $this->processCommandMap(['tt_content' => [10 => ['change_stage' => ['stage' => 7]]]]);
        self::assertSame(8, $this->fetchStage(10));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    public static function stagesBeyondTheNextStageDataProvider(): array
    {
        return [
            'their own stage' => [8],
            'ready to publish' => [-10],
        ];
    }

    #[Test]
    #[DataProvider('stagesBeyondTheNextStageDataProvider')]
    public function reviewerOfLaterStageCannotSendRecordFromEditStageBeyondTheNextStage(int $stage): void
    {
        $this->setUpUserInWorkspace(self::SECOND_REVIEWER, 4);
        $dataHandler = $this->processCommandMap(['tt_content' => [8 => ['change_stage' => ['stage' => $stage]]]]);
        self::assertSame(0, $this->fetchStage(8));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    #[Test]
    public function reviewerOfLaterStageCanSendRecordFromEditStageToNextStage(): void
    {
        $this->setUpUserInWorkspace(self::SECOND_REVIEWER, 4);
        $this->processCommandMap(['tt_content' => [8 => ['change_stage' => ['stage' => 7]]]]);
        self::assertSame(7, $this->fetchStage(8));
    }

    public static function stagesAdjacentToStageOfSecondReviewerDataProvider(): array
    {
        return [
            'previous stage' => [7],
            'next stage' => [-10],
        ];
    }

    #[Test]
    #[DataProvider('stagesAdjacentToStageOfSecondReviewerDataProvider')]
    public function reviewerCanSendRecordFromTheirStageToAdjacentStage(int $stage): void
    {
        $this->setUpUserInWorkspace(self::SECOND_REVIEWER, 4);
        $this->processCommandMap(['tt_content' => [10 => ['change_stage' => ['stage' => $stage]]]]);
        self::assertSame($stage, $this->fetchStage(10));
    }

    #[Test]
    public function reviewerCanSendRecordFromTheirStageBackToEditStageBeyondThePreviousStage(): void
    {
        $this->setUpUserInWorkspace(self::SECOND_REVIEWER, 4);
        $dataHandler = $this->processCommandMap(['tt_content' => [10 => ['change_stage' => ['stage' => 0]]]]);
        self::assertSame(0, $this->fetchStage(10));
        self::assertSame([], $dataHandler->errorLog);
    }

    public static function currentStageOfRecordDataProvider(): array
    {
        return [
            'member, record in edit stage' => [self::MEMBER, 1, 2, 0],
            'reviewer, record in their stage' => [self::SECOND_REVIEWER, 4, 10, 8],
        ];
    }

    #[Test]
    #[DataProvider('currentStageOfRecordDataProvider')]
    public function userCanSendRecordToItsCurrentStage(int $userId, int $workspaceId, int $uid, int $stage): void
    {
        $this->setUpUserInWorkspace($userId, $workspaceId);
        $dataHandler = $this->processCommandMap(['tt_content' => [$uid => ['change_stage' => ['stage' => $stage]]]]);
        self::assertSame($stage, $this->fetchStage($uid));
        self::assertSame([], $dataHandler->errorLog);
    }

    public static function stageChangesOfModuleDataProvider(): array
    {
        return [
            'allowed stage change' => [7, 7, true],
            'stage change skipping a review stage' => [-10, 0, false],
        ];
    }

    #[Test]
    #[DataProvider('stageChangesOfModuleDataProvider')]
    public function moduleReportsWhetherStageChangeWasDone(int $stage, int $expectedStage, bool $expectedSuccess): void
    {
        $this->setUpUserInWorkspace(self::SECOND_REVIEWER, 4);
        $body = new Stream('php://temp', 'rw');
        $body->write((string)json_encode([
            'method' => 'sendToSpecificStageExecute',
            'data' => [[
                'comments' => '',
                'affects' => [
                    'nextStage' => $stage,
                    'elements' => [['table' => 'tt_content', 'uid' => 8]],
                ],
            ]],
        ]));
        $body->rewind();
        $request = new ServerRequest('https://localhost/typo3/ajax/workspace/dispatch', 'POST', $body);
        $response = $this->get(WorkspacesAjaxController::class)->dispatch($request);
        $result = json_decode((string)$response->getBody(), true)[0]['result'];
        self::assertSame($expectedStage, $this->fetchStage(8));
        self::assertSame($expectedSuccess, $result['success']);
        self::assertSame(!$expectedSuccess, ($result['error'] ?? '') !== '');
    }

    #[Test]
    public function ownerCanSendRecordFromEditStageToAnyStageOfTheWorkspace(): void
    {
        $this->setUpUserInWorkspace(self::OWNER, 4);
        $this->processCommandMap(['tt_content' => [8 => ['change_stage' => ['stage' => 8]]]]);
        self::assertSame(8, $this->fetchStage(8));
    }

    #[Test]
    public function memberCanChangeStageWithoutLanguageService(): void
    {
        $this->setUpUserInWorkspace(self::MEMBER, 1);
        unset($GLOBALS['LANG']);
        $this->processCommandMap(['tt_content' => [2 => ['change_stage' => ['stage' => 5]]]]);
        self::assertSame(5, $this->fetchStage(2));
    }

    #[Test]
    public function reviewerOfEarlierStageCannotSendRecordToStageAfterTheNextOne(): void
    {
        $this->setUpUserInWorkspace(self::REVIEWER, 4);
        $dataHandler = $this->processCommandMap(['tt_content' => [8 => ['change_stage' => ['stage' => -10]]]]);
        self::assertSame(0, $this->fetchStage(8));
        self::assertNotEmpty($dataHandler->errorLog);
    }

    public static function stageOfInlineChildDataProvider(): array
    {
        return [
            'child in the stage of its parent is sent along' => [7, 8, false],
            'child in edit stage keeps its stage' => [0, 0, true],
        ];
    }

    #[Test]
    #[DataProvider('stageOfInlineChildDataProvider')]
    public function inlineChildIsCheckedOnItsOwnWhenParentIsSentToNextStage(int $childStage, int $expectedChildStage, bool $expectedError): void
    {
        $this->setUpUserInWorkspace(1, 4);
        $map = new ActionService()->createNewRecords(1, [
            'tt_content' => ['header' => 'Parent', 'tx_testirrecsv_hotels' => '__nextUid'],
            'tx_testirrecsv_hotel' => ['title' => 'Child'],
        ]);
        $parentVersionId = (int)$map['tt_content'][0];
        $childVersionId = (int)$map['tx_testirrecsv_hotel'][0];
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', ['t3ver_stage' => 7], ['uid' => $parentVersionId]);
        $this->getConnectionPool()->getConnectionForTable('tx_testirrecsv_hotel')
            ->update('tx_testirrecsv_hotel', ['t3ver_stage' => $childStage], ['uid' => $childVersionId]);
        $this->get(ReferenceIndex::class)->updateIndex(false);

        $this->setUpUserInWorkspace(self::REVIEWER, 4);
        $dataHandler = $this->processCommandMap(['tt_content' => [$parentVersionId => ['change_stage' => ['stage' => 8]]]]);

        self::assertSame(8, $this->fetchStage($parentVersionId));
        self::assertSame($expectedChildStage, $this->fetchStage($childVersionId, 'tx_testirrecsv_hotel'));
        self::assertSame($expectedError, $dataHandler->errorLog !== []);
    }
}
