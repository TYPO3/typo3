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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Workspaces\Controller\WorkspacesAjaxController;
use TYPO3\CMS\Workspaces\Service\WorkspaceService;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WorkspacesAjaxControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/workspaces/Tests/Functional/Controller/Fixtures/Folders/fileadmin/user_upload' => 'fileadmin/user_upload',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
    }

    #[Test]
    public function previewPublishesTheCollectionOfAPage(): void
    {
        $this->setUpWorkspaceUser(1);

        $response = $this->get(WorkspacesAjaxController::class)->preview($this->createPublishRequest());

        $result = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['success' => true], $result[0]['result'] ?? null);
        self::assertSame('Dummy WS 91', BackendUtility::getRecord('pages', 2)['title'] ?? null);
    }

    #[Test]
    public function previewDoesNotPublishForAMemberWithoutPublishAccess(): void
    {
        // A member of the workspace without access to live is no owner and may not publish
        $this->importCSVDataSet(__DIR__ . '/Fixtures/workspace_member.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')->update('sys_workspace', ['members' => 'be_users_2'], ['uid' => 91]);
        $this->setUpWorkspaceUser(2);

        $this->get(WorkspacesAjaxController::class)->preview($this->createPublishRequest());

        self::assertSame('Dummy 1-2', BackendUtility::getRecord('pages', 2)['title'] ?? null);
        self::assertSame(91, (int)(BackendUtility::getRecord('pages', 102)['t3ver_wsid'] ?? 0));
    }

    #[Test]
    public function moduleRouteDoesNotPublishTheCollectionOfAPage(): void
    {
        $this->setUpWorkspaceUser(1);

        $response = $this->get(WorkspacesAjaxController::class)->dispatch($this->createPublishRequest());

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('Dummy 1-2', BackendUtility::getRecord('pages', 2)['title'] ?? null);
    }

    public static function publishActionDataProvider(): array
    {
        return [
            'row' => ['dispatch', 'publishSingleRecord', static fn(int $versionId): array => ['pages', $versionId]],
            'selection' => ['dispatch', 'executeSelectionAction', static fn(int $versionId): array => [
                ['action' => 'publish', 'selection' => [['table' => 'pages', 'versionId' => $versionId]]],
            ]],
            'publish stage of a row' => ['dispatch', 'publishRecordExecute', static fn(int $versionId): array => [
                ['affects' => ['table' => 'pages', 'uid' => $versionId], 'comments' => ''],
            ]],
            'publish stage of the selection' => ['dispatch', 'publishCollectionExecute', static fn(int $versionId): array => [
                ['affects' => ['elements' => [['table' => 'pages', 'uid' => $versionId, 't3ver_oid' => 3]]], 'comments' => ''],
            ]],
            'publish stage in the preview' => ['preview', 'publishPageCollectionExecute', static fn(int $versionId): array => [
                ['affects' => ['pages' => [['uid' => $versionId]]], 'stageId' => -20, 'comments' => ''],
            ]],
        ];
    }

    /**
     * Page 4 is moved to a page which is new in the workspace and not published,
     * so the deletion of its parent page 3 is refused.
     *
     * @param \Closure(int): array $createData
     */
    #[DataProvider('publishActionDataProvider')]
    #[Test]
    public function publishActionReportsRefusedPublish(string $route, string $method, \Closure $createData): void
    {
        $this->setUpWorkspaceUser(1, 92);
        $actionService = new ActionService();
        $newPageId = (int)$actionService->createNewRecord('pages', 1, ['title' => 'New in workspace', 'hidden' => 0])['pages'][0];
        $actionService->moveRecord('pages', 4, $newPageId);
        $actionService->deleteRecord('pages', 3);
        $versionId = (int)(BackendUtility::getWorkspaceVersionOfRecord(92, 'pages', 3, 'uid')['uid'] ?? 0);

        $result = $this->dispatchCall($route, $method, $createData($versionId));

        self::assertStringContainsString('The deletion of page 3 can not be published before pages:4', $result['error'] ?? '');
        self::assertSame(2, (int)(BackendUtility::getRecord('pages', 3)['pid'] ?? 0));
    }

    #[Test]
    public function publishEntireWorkspacePublishesTranslationOfDeletedPageInLaterBatch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_deleted_translated_page.csv');
        $this->setUpWorkspaceUser(1, 90);

        $results = $this->runMassAction('publishEntireWorkspace');

        $lastResult = end($results);
        self::assertFalse($lastResult['error']);
        self::assertSame(32, $lastResult['total']);
        self::assertSame(32, $lastResult['processed']);
        self::assertSame(1, (int)BackendUtility::getRecord('pages', 1000, '*', '', false)['deleted']);
        self::assertSame(1, (int)BackendUtility::getRecord('pages', 1050, '*', '', false)['deleted']);
        self::assertSame('Page 1039 modified', BackendUtility::getRecord('pages', 1039)['title'] ?? null);
        self::assertSame(0, $this->countVersionsInWorkspace('pages', 90));
    }

    #[Test]
    public function publishEntireWorkspacePublishesChangedContentOfDeletedPageInLaterBatch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_content_on_deleted_page.csv');
        $this->setUpWorkspaceUser(1, 90);

        $results = $this->runMassAction('publishEntireWorkspace');

        $lastResult = end($results);
        self::assertFalse($lastResult['error']);
        self::assertSame(32, $lastResult['total']);
        self::assertSame(32, $lastResult['processed']);
        self::assertSame(1, (int)BackendUtility::getRecord('pages', 1000, '*', '', false)['deleted']);
        self::assertSame('Page 1039 modified', BackendUtility::getRecord('pages', 1039)['title'] ?? null);
        self::assertSame(0, $this->countVersionsInWorkspace('pages', 90));
        self::assertSame(0, $this->countVersionsInWorkspace('tt_content', 90));
        self::assertSame(1, (int)BackendUtility::getRecord('tt_content', 1, '*', '', false)['deleted']);
    }

    /**
     * The legacy "version" command is keyed by the live uid and names the workspace
     * version in "swapWith". Translation 1050 is queued last, its version is published
     * along with deleted page 1000 in the first batch.
     */
    #[Test]
    public function publishEntireWorkspacePublishesLegacyVersionCommandsInBatches(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_deleted_translated_page.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_moved_and_new_page.csv');
        $backendUser = $this->setUpWorkspaceUser(1, 90);
        $versionIds = [1000 => 2000];
        for ($liveId = 1010; $liveId <= 1039; $liveId++) {
            $versionIds[$liveId] = $liveId + 991;
        }
        $versionIds += [1100 => 2100, 2101 => 2101, 1050 => 2050];
        $commandMap = [
            'pages' => array_map(static fn(int $versionId): array => ['version' => ['action' => 'swap', 'swapWith' => $versionId]], $versionIds),
        ];
        $backendUser->setAndSaveSessionData('workspaceMassAction', [$commandMap]);
        $backendUser->setAndSaveSessionData('workspaceMassAction_total', 34);
        $backendUser->setAndSaveSessionData('workspaceMassAction_processed', 0);

        $results = $this->runMassAction('publishEntireWorkspace', ['total' => 34, 'processed' => 0]);

        $lastResult = end($results);
        self::assertFalse($lastResult['error']);
        self::assertSame(34, $lastResult['total']);
        self::assertSame(34, $lastResult['processed']);
        self::assertSame(1, (int)BackendUtility::getRecord('pages', 1000, '*', '', false)['deleted']);
        self::assertSame(1, (int)BackendUtility::getRecord('pages', 1050, '*', '', false)['deleted']);
        self::assertSame('Page 1010 modified', BackendUtility::getRecord('pages', 1010)['title'] ?? null);
        self::assertSame('Page 1039 modified', BackendUtility::getRecord('pages', 1039)['title'] ?? null);
        self::assertSame(5, (int)(BackendUtility::getRecord('pages', 1100)['pid'] ?? 0));
        self::assertSame(0, (int)(BackendUtility::getRecord('pages', 2101)['t3ver_wsid'] ?? -1));
        self::assertSame(0, $this->countVersionsInWorkspace('pages', 90));
    }

    #[Test]
    public function discardEntireWorkspaceDiscardsTranslationOfDeletedPageInLaterBatch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_deleted_translated_page.csv');
        $this->setUpWorkspaceUser(1, 90);

        $results = $this->runMassAction('discardEntireWorkspace');

        $lastResult = end($results);
        self::assertFalse($lastResult['error']);
        self::assertSame(32, $lastResult['total']);
        self::assertSame(32, $lastResult['processed']);
        self::assertSame(0, (int)BackendUtility::getRecord('pages', 1000, '*', '', false)['deleted']);
        self::assertSame(0, (int)BackendUtility::getRecord('pages', 1050, '*', '', false)['deleted']);
        self::assertSame('Page 1039', BackendUtility::getRecord('pages', 1039)['title'] ?? null);
        self::assertSame(0, $this->countVersionsInWorkspace('pages', 90));
    }

    #[Test]
    public function publishEntireWorkspaceReportsProgressAndErrorOfFailingBatch(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_changed_pages.csv');
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1100, 'pid' => 1, 'title' => 'Page 1100']);
        $connection->insert('pages', ['uid' => 2100, 'pid' => 1, 'title' => 'Page 1100 modified', 't3ver_oid' => 1100, 't3ver_wsid' => 90]);
        $backendUser = $this->setUpWorkspaceUser(1, 90);
        $initResult = $this->dispatchMassAction('publishEntireWorkspace', ['init' => true]);
        $firstResult = $this->dispatchMassAction('publishEntireWorkspace', $initResult);
        // Restricting publishing to the publish stage lets the remaining batch fail
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')->update('sys_workspace', ['publish_access' => 1], ['uid' => 90]);

        $secondResult = $this->dispatchMassAction('publishEntireWorkspace', $firstResult);

        self::assertSame(['total' => 31, 'processed' => 30, 'error' => false], $firstResult);
        self::assertSame(31, $secondResult['total']);
        self::assertSame(30, $secondResult['processed']);
        self::assertIsString($secondResult['error']);
        self::assertStringContainsString('Publish', $secondResult['error']);
        self::assertNull($backendUser->getSessionData('workspaceMassAction'));
        self::assertSame('Page 1100', BackendUtility::getRecord('pages', 1100)['title'] ?? null);
    }

    /**
     * The workspace is published in several requests. The new pages put the move of page 4 into
     * a later request than the deletion of its parent page 3, if they were published in this order.
     */
    #[Test]
    public function publishEntireWorkspaceKeepsSubpageMovedAwayFromDeletedPage(): void
    {
        $this->setUpWorkspaceUser(1);
        $dataMap = [];
        for ($i = 1; $i <= 35; $i++) {
            $dataMap['pages']['NEW' . $i] = ['pid' => 5, 'title' => 'New page ' . $i];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();
        $actionService = new ActionService();
        $actionService->moveRecord('pages', 4, 5);
        $actionService->deleteRecord('pages', 3);

        $results = $this->runMassAction('publishEntireWorkspace');

        $result = end($results);
        self::assertFalse($result['error']);
        self::assertSame($result['total'], $result['processed']);

        self::assertGreaterThan(35, $result['total']);
        self::assertNull(BackendUtility::getRecord('pages', 3));
        self::assertSame(5, (int)(BackendUtility::getRecord('pages', 4)['pid'] ?? 0));
        self::assertSame([], $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(91));
    }

    /**
     * The changed file reference of page 1200 is published with the first request. The deletion
     * of page 1200 is its parent, so it would be published along with it, before the move of
     * content element 10, which is left for the second request.
     */
    #[Test]
    public function publishEntireWorkspaceKeepsContentMovedAwayFromDeletedPageWithChangedMedia(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/mass_action_moved_content_on_page_with_media.csv');
        $this->get(ReferenceIndex::class)->updateRefIndexTable('pages', 1200);
        $this->setUpWorkspaceUser(1, 92);
        $dataMap = [];
        for ($i = 1; $i <= 35; $i++) {
            $dataMap['tt_content']['NEW' . $i] = ['pid' => 5, 'header' => 'New content ' . $i];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();
        $actionService = new ActionService();
        $actionService->modifyRecord('sys_file_reference', 1, ['title' => 'Changed media of page 1200']);
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 1200);

        $results = $this->runMassAction('publishEntireWorkspace');

        $result = end($results);
        self::assertFalse($result['error']);
        self::assertSame($result['total'], $result['processed']);
        self::assertNull(BackendUtility::getRecord('pages', 1200));
        self::assertSame(1, (int)(BackendUtility::getRecord('sys_file_reference', 1, '*', '', false)['deleted'] ?? 0));
        self::assertSame(5, (int)(BackendUtility::getRecord('tt_content', 10)['pid'] ?? 0));
        self::assertSame([], $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(92));
    }

    /**
     * The second request holds the last new pages, the move of content element 10 and the
     * deletion of page 3. The pages come first in that request, still the deletion is
     * processed after the move.
     */
    #[Test]
    public function publishEntireWorkspaceProcessesMovesBeforePageDeletionsOfTheSameRequest(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../DataHandler/Fixtures/ContentOnSubpage.csv');
        $this->setUpWorkspaceUser(1);
        $dataMap = [];
        for ($i = 1; $i <= 35; $i++) {
            $dataMap['pages']['NEW' . $i] = ['pid' => 5, 'title' => 'New page ' . $i];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();
        $actionService = new ActionService();
        $actionService->moveRecord('tt_content', 10, 5);
        $actionService->deleteRecord('pages', 3);

        $results = $this->runMassAction('publishEntireWorkspace');

        $result = end($results);
        self::assertFalse($result['error']);
        self::assertSame([0, 30, $result['total']], array_column($results, 'processed'));
        self::assertNull(BackendUtility::getRecord('pages', 3));
        self::assertSame(5, (int)(BackendUtility::getRecord('tt_content', 10)['pid'] ?? 0));
        self::assertSame([], $this->get(WorkspaceService::class)->getCmdArrayForPublishWS(91));
    }

    private function setUpWorkspaceUser(int $uid, int $workspaceId = 91): BackendUserAuthentication
    {
        $backendUser = $this->setUpBackendUser($uid);
        $backendUser->setWorkspace($workspaceId);
        self::assertSame($workspaceId, $backendUser->workspace);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        return $backendUser;
    }

    /**
     * Drives a mass action the same way the workspaces module does: an
     * initial call, followed by calls until all records are processed.
     */
    private function runMassAction(string $method, array $initialData = ['init' => true]): array
    {
        $results = [$this->dispatchMassAction($method, $initialData)];
        for ($i = 0; $i < 10; $i++) {
            $lastResult = end($results);
            if ($lastResult['error'] !== false || $lastResult['processed'] >= $lastResult['total']) {
                break;
            }
            $results[] = $this->dispatchMassAction($method, $lastResult);
        }
        return $results;
    }

    private function dispatchMassAction(string $method, array $data): array
    {
        $body = $this->get(StreamFactory::class)->createStream(json_encode([
            'method' => $method,
            'data' => [(object)$data],
        ], JSON_THROW_ON_ERROR));
        $body->rewind();
        $request = new ServerRequest('https://example.com/typo3/ajax/workspace/dispatch', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withBody($body);
        $response = $this->get(WorkspacesAjaxController::class)->dispatch($request);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)[0]['result'];
    }

    /**
     * @param list<mixed> $data
     */
    private function dispatchCall(string $route, string $method, array $data): array
    {
        $body = $this->get(StreamFactory::class)->createStream(json_encode([
            ['method' => $method, 'data' => $data],
        ], JSON_THROW_ON_ERROR));
        $body->rewind();
        $request = new ServerRequest('https://example.com/typo3/ajax/workspace/' . $route, 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withBody($body);
        $controller = $this->get(WorkspacesAjaxController::class);
        $response = $route === 'preview' ? $controller->preview($request) : $controller->dispatch($request);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)[0]['result'];
    }

    private function countVersionsInWorkspace(string $table, int $workspaceId): int
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        return (int)$queryBuilder
            ->count('uid')
            ->from($table)
            ->where($queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
    }

    private function createPublishRequest(): ServerRequest
    {
        return $this->createRequest(
            'publishPageCollectionExecute',
            ['affects' => ['pages' => [['uid' => 102]]], 'stageId' => -20, 'comments' => '']
        );
    }

    private function createRequest(string $method, array|object $data): ServerRequest
    {
        $body = $this->get(StreamFactory::class)->createStream(json_encode([
            [
                'action' => 'RemoteServer',
                'method' => $method,
                'data' => [$data],
                'type' => 'rpc',
                'tid' => 1,
            ],
        ], JSON_THROW_ON_ERROR));
        $body->rewind();
        return new ServerRequest('https://example.com/typo3/ajax/workspace/preview', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withBody($body);
    }
}
