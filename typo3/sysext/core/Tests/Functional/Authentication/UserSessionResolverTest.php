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

namespace TYPO3\CMS\Core\Tests\Functional\Authentication;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Authentication\AbstractUserAuthentication;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Event\BeforeUserLogoutEvent;
use TYPO3\CMS\Core\Authentication\UserSessionResolver;
use TYPO3\CMS\Core\Authentication\UserSessionState;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Session\UserSessionManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UserSessionResolverTest extends FunctionalTestCase
{
    private UserSessionResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/LocalIdentityProviderUsers.csv');
        $this->subject = $this->get(UserSessionResolver::class);
    }

    #[Test]
    public function requestWithoutSessionCookieResolvesToAnonymousSession(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest());

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Anonymous, $result->state);
        self::assertTrue($result->session->isAnonymous());
        self::assertNull($result->userRecord);
    }

    #[Test]
    public function sessionOfBackendUserResolvesToActiveSessionWithUserRecord(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($this->createSession($user, 100)));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Active, $result->state);
        self::assertSame(100, $result->session->getUserId());
        self::assertSame('rootadmin', $result->userRecord['username'] ?? null);
    }

    #[Test]
    public function sessionOfFrontendUserResolvesToActiveSessionWithUserRecord(): void
    {
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($this->createSession($user, 200)));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Active, $result->state);
        self::assertSame('member', $result->userRecord['username'] ?? null);
    }

    #[Test]
    public function activeSessionIsRefreshedAndUserRecordCarriesPreviousUpdateTime(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 100);
        $previousUpdate = $GLOBALS['EXEC_TIME'] - 120;
        $this->setSessionTimestamp('be_sessions', $previousUpdate);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Active, $result->state);
        self::assertSame($previousUpdate, $result->userRecord['is_online'] ?? null);
        self::assertSame($GLOBALS['EXEC_TIME'], $result->session->getLastUpdated());
    }

    #[Test]
    public function activeSessionIsNotRefreshedIfNotRequested(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 100);
        $previousUpdate = $GLOBALS['EXEC_TIME'] - 120;
        $this->setSessionTimestamp('be_sessions', $previousUpdate);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, false);

        self::assertSame(UserSessionState::Active, $result->state);
        self::assertSame($previousUpdate, $result->session->getLastUpdated());
        self::assertSame($previousUpdate, $this->getSessionTimestamp('be_sessions'));
    }

    #[Test]
    public function sessionOfDisabledUserResolvesToUserNotFoundAndIsKept(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($this->createSession($user, 101)));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::UserNotFound, $result->state);
        self::assertSame(101, $result->session->getUserId());
        self::assertNull($result->userRecord);
        self::assertNotFalse($this->getSessionTimestamp('be_sessions'));
    }

    #[Test]
    public function expiredSessionIsRemovedAndResolvesToAnonymousSession(): void
    {
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 200);
        $this->setSessionTimestamp('fe_sessions', 1);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Expired, $result->state);
        self::assertTrue($result->session->isAnonymous());
        self::assertSame($result->session, $user->getSession());
        self::assertNull($result->userRecord);
        self::assertFalse($this->getSessionTimestamp('fe_sessions'));
    }

    #[Test]
    public function expiredSessionOfDisabledUserIsRemoved(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 101);
        $this->setSessionTimestamp('be_sessions', 1);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Expired, $result->state);
        self::assertFalse($this->getSessionTimestamp('be_sessions'));
    }

    #[Test]
    public function expiredSessionIsReplacedByNewAnonymousSessionIfLogoutIsDisabled(): void
    {
        $this->disableRegularLogoutProcess();
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 200);
        $this->setSessionTimestamp('fe_sessions', 1);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));
        $session->set('foo', 'bar');

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Expired, $result->state);
        self::assertTrue($result->session->isAnonymous());
        self::assertNotSame($session->getIdentifier(), $result->session->getIdentifier());
        self::assertNull($result->session->get('foo'));
        self::assertSame($result->session, $user->getSession());
        self::assertNull($user->user);
    }

    #[Test]
    public function expiredBackendSessionIsRemovedAndUserSettingsAreResetIfLogoutIsDisabled(): void
    {
        $this->disableRegularLogoutProcess();
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')
            ->update('be_users', ['uc' => serialize(['moduleData' => ['foo' => 'bar']])], ['uid' => 100]);
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $user;
        $sessionCookie = $this->createSession($user, 100);
        $this->setSessionTimestamp('be_sessions', 1);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Expired, $result->state);
        self::assertSame([], $user->uc);
        self::assertFalse($this->getSessionTimestamp('be_sessions'));
        $nextUser = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $nextSession = $this->subject->createSessionFromRequest($nextUser, $this->createRequest($sessionCookie));
        self::assertSame(UserSessionState::Anonymous, $this->subject->resolve($nextUser, $nextSession, true)->state);
    }

    #[Test]
    public function expiredBackendSessionReleasesRecordsLockedByItsUser(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $user;
        $sessionCookie = $this->createSession($user, 100);
        $this->setSessionTimestamp('be_sessions', 1);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_lockedrecords');
        $connection->insert('sys_lockedrecords', ['userid' => 100, 'record_table' => 'pages', 'record_uid' => 10]);
        $session = $this->subject->createSessionFromRequest($user, $this->createRequest($sessionCookie));

        $result = $this->subject->resolve($user, $session, true);

        self::assertSame(UserSessionState::Expired, $result->state);
        self::assertSame(0, $connection->count('*', 'sys_lockedrecords', ['userid' => 100]));
    }

    #[Test]
    public function userOfSessionIsFoundForLoginType(): void
    {
        $backendUser = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $frontendUser = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $backendSession = $this->subject->createSessionFromRequest($backendUser, $this->createRequest($this->createSession($backendUser, 100)));
        $frontendSession = $this->subject->createSessionFromRequest($frontendUser, $this->createRequest($this->createSession($frontendUser, 200)));

        self::assertSame('rootadmin', $this->subject->findUserOfSession($backendUser, $backendSession)['username'] ?? null);
        self::assertSame('member', $this->subject->findUserOfSession($frontendUser, $frontendSession)['username'] ?? null);
        self::assertNull($this->subject->findUserOfSession($backendUser, UserSessionManager::create('BE')->createAnonymousSession()));
    }

    #[Test]
    public function loginSessionOfRequestWithoutSessionCookieIsAnonymous(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);

        self::assertTrue($this->subject->createLoginSessionFromRequest($user, $this->createRequest())->isAnonymous());
    }

    #[Test]
    public function loginSessionOfValidSessionIsKeptAsIs(): void
    {
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $sessionCookie = $this->createSession($user, 200);
        $previousUpdate = $GLOBALS['EXEC_TIME'] - 120;
        $this->setSessionTimestamp('fe_sessions', $previousUpdate);

        $session = $this->subject->createLoginSessionFromRequest($user, $this->createRequest($sessionCookie));

        self::assertSame(200, $session->getUserId());
        self::assertSame($previousUpdate, $this->getSessionTimestamp('fe_sessions'));
        self::assertNull($user->user);
    }

    #[Test]
    public function loginSessionOfExpiredSessionIsNewAnonymousSession(): void
    {
        $user = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $user;
        $sessionCookie = $this->createSession($user, 100);
        $this->setSessionTimestamp('be_sessions', 1);

        $session = $this->subject->createLoginSessionFromRequest($user, $this->createRequest($sessionCookie));

        self::assertTrue($session->isAnonymous());
        self::assertFalse($this->getSessionTimestamp('be_sessions'));
    }

    #[Test]
    public function elevatedSessionIsBoundToUserAndKeepsSessionDataAndPermanentFlag(): void
    {
        $user = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $anonymousSession = UserSessionManager::create('FE')->createAnonymousSession();
        $anonymousSession->set('basket', ['article' => 3]);

        $session = $this->subject->elevateToUserSession($user, $anonymousSession, 200, true);

        self::assertSame(200, $session->getUserId());
        self::assertTrue($session->isPermanent());
        self::assertSame(['article' => 3], $session->get('basket'));
    }

    private function disableRegularLogoutProcess(): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set('user-session-resolver-test', static function (BeforeUserLogoutEvent $event): void {
            $event->disableRegularLogoutProcess();
        });
        $this->get(ListenerProvider::class)->addListener(BeforeUserLogoutEvent::class, 'user-session-resolver-test');
    }

    /**
     * @return array{string, string} cookie name and value of the session
     */
    private function createSession(AbstractUserAuthentication $user, int $userId): array
    {
        $sessionManager = UserSessionManager::create($user->loginType);
        $session = $sessionManager->elevateToFixatedUserSession($sessionManager->createAnonymousSession(), $userId);
        return [$user->name, $session->getJwt()];
    }

    /**
     * @param array{string, string}|null $sessionCookie
     */
    private function createRequest(?array $sessionCookie = null): ServerRequest
    {
        $request = new ServerRequest('https://example.com/', 'GET', null, [], ['REMOTE_ADDR' => '127.0.0.1']);
        if ($sessionCookie !== null) {
            $request = $request->withCookieParams([$sessionCookie[0] => $sessionCookie[1]]);
        }
        return $request;
    }

    private function setSessionTimestamp(string $table, int $timestamp): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable($table)
            ->update($table, ['ses_tstamp' => $timestamp], []);
    }

    private function getSessionTimestamp(string $table): int|false
    {
        $timestamp = $this->get(ConnectionPool::class)->getConnectionForTable($table)
            ->select(['ses_tstamp'], $table)->fetchOne();
        return $timestamp === false ? false : (int)$timestamp;
    }
}
