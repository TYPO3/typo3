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

namespace TYPO3\CMS\Redirects\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\History\Event\BeforeHistoryRollbackStartEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Redirects\Controller\RecordHistoryRollbackController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordHistoryRollbackControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const ADMIN = 1;
    private const EDITOR_WITHOUT_REDIRECT_PERMISSION = 2;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en-US'],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RecordHistoryRollbackController.csv');
        $this->writeSiteConfiguration(
            'testing',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')],
        );
    }

    public static function changesOfRedirectsByAnotherUserDataProvider(): \Generator
    {
        yield 'redirect was created' => [
            static fn(int $pageId, int $uid): array => [['sys_redirect' => ['NEW1' => [
                'pid' => $pageId,
                'source_host' => 'example.com',
                'source_path' => '/created',
                'target' => 'https://example.com/created',
            ]]], []],
        ];
        yield 'redirect was changed' => [
            static fn(int $pageId, int $uid): array => [['sys_redirect' => [$uid => ['target' => 'https://example.com/changed']]], []],
        ];
        yield 'redirect was deleted' => [
            static fn(int $pageId, int $uid): array => [[], ['sys_redirect' => [$uid => ['delete' => 1]]]],
        ];
    }

    #[DataProvider('changesOfRedirectsByAnotherUserDataProvider')]
    #[Test]
    public function revertingPageChangeKeepsRedirectChangesOfAnotherUser(\Closure $change): void
    {
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->processData(['pages' => [1 => ['title' => 'Root changed']]]);
        $correlationId = $this->getCorrelationIdOfLatestHistoryEntry('pages', 1);
        $this->authenticateUser(self::ADMIN);
        $this->processData(...$change(1, 1));
        $redirects = $this->getRedirects();

        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->revert($correlationId);

        self::assertSame($redirects, $this->getRedirects());
        self::assertSame('Root', $this->getPage(1)['title']);
    }

    #[DataProvider('changesOfRedirectsByAnotherUserDataProvider')]
    #[Test]
    public function revertingSlugOfSubPageKeepsRedirectChangesOfAnotherUser(\Closure $change): void
    {
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->processData(['pages' => [2 => ['slug' => '/page-new']]]);
        self::assertSame('/page-new/sub-page', $this->getPage(3)['slug']);
        $correlationId = $this->getCorrelationIdOfLatestHistoryEntry('pages', 3);
        $this->authenticateUser(self::ADMIN);
        $this->processData(...$change(3, 2));
        $redirects = $this->getRedirects();

        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->revert($correlationId);

        self::assertSame($redirects, $this->getRedirects());
        self::assertSame('/page/sub-page', $this->getPage(3)['slug']);
    }

    public static function sourceHostsDataProvider(): \Generator
    {
        yield 'host the user has access to' => ['example.com'];
        yield 'host the user has no access to' => ['other.example'];
    }

    #[DataProvider('sourceHostsDataProvider')]
    #[Test]
    public function revertingPageCreationKeepsPageWithRedirectOfAnotherUser(string $sourceHost): void
    {
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $pageId = $this->processData(['pages' => ['NEW1' => ['pid' => 1, 'title' => 'New page', 'slug' => '/new-page', 'perms_everybody' => 31]]])->substNEWwithIDs['NEW1'];
        $correlationId = $this->getCorrelationIdOfLatestHistoryEntry('pages', $pageId);
        $this->authenticateUser(self::ADMIN);
        $this->createRedirect($pageId, $sourceHost);
        $redirects = $this->getRedirects();

        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->revert($correlationId);

        self::assertSame($redirects, $this->getRedirects());
        self::assertSame(0, (int)$this->getPage($pageId)['deleted']);
    }

    #[DataProvider('sourceHostsDataProvider')]
    #[Test]
    public function revertingSlugOfSubPageKeepsNewPageBelowWithRedirectOfAnotherUser(string $sourceHost): void
    {
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->processData(['pages' => [2 => ['slug' => '/page-new']]]);
        $correlationId = $this->getCorrelationIdOfLatestHistoryEntry('pages', 3);
        $this->authenticateUser(self::ADMIN);
        $pageId = $this->processData(['pages' => ['NEW1' => ['pid' => 3, 'title' => 'New page', 'slug' => '/new-page', 'perms_everybody' => 31]]])->substNEWwithIDs['NEW1'];
        $this->createRedirect($pageId, $sourceHost);
        $redirects = $this->getRedirects();

        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->revert($correlationId);

        self::assertSame($redirects, $this->getRedirects());
        self::assertSame(0, (int)$this->getPage($pageId)['deleted']);
    }

    #[Test]
    public function userWithoutTablePermissionCanRevertAutomaticallyCreatedRedirects(): void
    {
        $redirects = $this->getRedirects();
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->processData(['pages' => [2 => ['slug' => '/page-new']]]);
        self::assertCount(count($redirects) + 2, $this->getRedirects());

        $this->revert($this->getCorrelationIdOfLatestHistoryEntry('sys_redirect'));

        self::assertSame($redirects, $this->getRedirects());
        self::assertFalse($GLOBALS['BE_USER']->check('tables_select', 'sys_redirect'));
        self::assertFalse($GLOBALS['BE_USER']->check('tables_modify', 'sys_redirect'));
    }

    #[Test]
    public function tablePermissionsAreRestoredIfRevertFails(): void
    {
        $this->authenticateUser(self::EDITOR_WITHOUT_REDIRECT_PERMISSION);
        $this->processData(['pages' => [2 => ['slug' => '/page-new']]]);
        $groupData = $GLOBALS['BE_USER']->groupData;
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set('failing-rollback-listener', static function (BeforeHistoryRollbackStartEvent $event): void {
            throw new \RuntimeException('Rollback failed', 1798480001);
        });
        $this->get(ListenerProvider::class)->addListener(BeforeHistoryRollbackStartEvent::class, 'failing-rollback-listener');

        $exceptionCode = 0;
        try {
            $this->revert($this->getCorrelationIdOfLatestHistoryEntry('sys_redirect'));
        } catch (\RuntimeException $exception) {
            $exceptionCode = $exception->getCode();
        }

        self::assertSame(1798480001, $exceptionCode);
        self::assertSame($groupData, $GLOBALS['BE_USER']->groupData);
    }

    private function authenticateUser(int $uid): void
    {
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function processData(array $dataMap, array $commandMap = []): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, $commandMap);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
        return $dataHandler;
    }

    private function createRedirect(int $pageId, string $sourceHost): void
    {
        $this->processData(['sys_redirect' => ['NEW1' => [
            'pid' => $pageId,
            'source_host' => $sourceHost,
            'source_path' => '/created',
            'target' => 'https://example.com/created',
        ]]]);
    }

    private function revert(string $correlationId): void
    {
        $request = (new ServerRequest('https://example.com/typo3/ajax/redirects/revert/correlation', 'POST'))
            ->withParsedBody(['correlation_ids' => [$correlationId]]);
        $this->get(RecordHistoryRollbackController::class)->revertCorrelation($request);
    }

    private function getCorrelationIdOfLatestHistoryEntry(string $table, ?int $uid = null): string
    {
        $identifiers = ['tablename' => $table] + ($uid !== null ? ['recuid' => $uid] : []);
        return (string)$this->getConnectionPool()->getConnectionForTable('sys_history')
            ->select(['correlation_id'], 'sys_history', $identifiers, [], ['uid' => 'DESC'], 1)
            ->fetchOne();
    }

    private function getPage(int $uid): array
    {
        return BackendUtility::getRecord('pages', $uid, '*', '', false);
    }

    private function getRedirects(): array
    {
        return $this->getConnectionPool()->getConnectionForTable('sys_redirect')
            ->select(['uid', 'pid', 'source_path', 'target'], 'sys_redirect', [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
    }
}
