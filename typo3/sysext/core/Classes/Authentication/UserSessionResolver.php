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

namespace TYPO3\CMS\Core\Authentication;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Session\UserSessionManager;

/**
 * Resolves the user session of a request and the local user it is bound to,
 * as the native session and password authenticators of backend and frontend
 * need it. An expired session is removed by logging off the user, the user
 * record of an active session is looked up via the LocalIdentityProvider.
 * The session manager, the cookie name and the user table are derived from
 * the login type of the user object.
 *
 * @internal not part of TYPO3 Core API yet, still experimental as part of the
 *           authentication pipeline groundwork
 */
final readonly class UserSessionResolver
{
    public function __construct(
        private LocalIdentityProvider $identityProvider,
    ) {}

    /**
     * The session referenced by the session cookie of the request, or a new
     * anonymous session.
     */
    public function createSessionFromRequest(AbstractUserAuthentication $user, ServerRequestInterface $request): UserSession
    {
        return UserSessionManager::create($user->loginType)->createFromRequestOrAnonymous($request, $user->name);
    }

    /**
     * The record of the user the session is bound to, regardless of whether the
     * session has expired.
     */
    public function findUserOfSession(AbstractUserAuthentication $user, UserSession $session): ?array
    {
        $userId = (int)$session->getUserId();
        return match ($user->loginType) {
            'BE' => $this->identityProvider->findBackendUserByUid($userId),
            'FE' => $this->identityProvider->findFrontendUserByUid($userId),
            default => throw new \InvalidArgumentException('Unsupported login type "' . $user->loginType . '"', 1794931638),
        };
    }

    /**
     * The session a login proceeds with: the session referenced by the session
     * cookie of the request, or a new anonymous session. An expired session is
     * logged off and replaced by a new anonymous session. The user of a session
     * that is still valid is not looked up, as an existing session always wins
     * over submitted credentials.
     */
    public function createLoginSessionFromRequest(AbstractUserAuthentication $user, ServerRequestInterface $request): UserSession
    {
        $sessionManager = UserSessionManager::create($user->loginType);
        $session = $sessionManager->createFromRequestOrAnonymous($request, $user->name);
        if (!$session->isAnonymous() && $sessionManager->hasExpired($session)) {
            return $this->logoffExpiredSession($user, $session, $sessionManager);
        }
        return $session;
    }

    /**
     * Evaluates the session: an expired session is destroyed by logging off the
     * user. The user object is left without a user record and with a new
     * anonymous session, returned as session of the result, even if a listener
     * disables the regular logout process. The session of an active user is
     * refreshed if requested, the record of the user carries the time of the
     * last session update before the refresh as "is_online".
     */
    public function resolve(AbstractUserAuthentication $user, UserSession $session, bool $refreshSession): ResolvedUserSession
    {
        if ($session->isAnonymous()) {
            return new ResolvedUserSession(UserSessionState::Anonymous, $session);
        }
        $sessionManager = UserSessionManager::create($user->loginType);
        if ($sessionManager->hasExpired($session)) {
            return new ResolvedUserSession(UserSessionState::Expired, $this->logoffExpiredSession($user, $session, $sessionManager));
        }
        $userRecord = $this->findUserOfSession($user, $session);
        if ($userRecord === null) {
            return new ResolvedUserSession(UserSessionState::UserNotFound, $session);
        }
        $userRecord['is_online'] = $session->getLastUpdated();
        if ($refreshSession) {
            $session = $sessionManager->updateSessionTimestamp($session);
        }
        return new ResolvedUserSession(UserSessionState::Active, $session, $userRecord);
    }

    /**
     * Binds the session to the authenticated user with a new session
     * identifier, keeping the data collected in the session before the login.
     */
    public function elevateToUserSession(AbstractUserAuthentication $user, UserSession $session, int $userId, bool $isPermanent = false): UserSession
    {
        $sessionData = $session->getData();
        $session = UserSessionManager::create($user->loginType)->elevateToFixatedUserSession($session, $userId, $isPermanent);
        if ($sessionData !== []) {
            $session->overrideData($sessionData);
        }
        return $session;
    }

    private function logoffExpiredSession(AbstractUserAuthentication $user, UserSession $session, UserSessionManager $sessionManager): UserSession
    {
        $user->initializeFromPipeline($session, $this->findUserOfSession($user, $session));
        $user->logoff();
        // Listeners may disable the regular logout process, the expired
        // session and its user must not survive it nonetheless
        $sessionManager->removeSession($session);
        $user->user = null;
        $user->uc = [];
        $user->createAnonymousSession();
        return $user->getSession();
    }
}
