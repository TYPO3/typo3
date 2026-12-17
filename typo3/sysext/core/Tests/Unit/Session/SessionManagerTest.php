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

namespace TYPO3\CMS\Core\Tests\Unit\Session;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Session\Backend\SessionBackendInterface;
use TYPO3\CMS\Core\Session\Backend\UserAwareSessionBackendInterface;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class SessionManagerTest extends UnitTestCase
{
    #[Test]
    public function getSessionBackendThrowsExceptionForMissingConfiguration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1482234750);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['session']['myNewIdentifier'] = 'I am not an array';
        $subject = new SessionManager(self::createStub(ContainerInterface::class));
        $subject->getSessionBackend('myNewidentifier');
    }

    #[Test]
    public function getSessionBackendThrowsExceptionIfBackendDoesNotImplementInterface(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1482235035);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['session']['myidentifier'] = [
            'backend'  => \stdClass::class,
            'options' => [],
        ];
        new SessionManager(self::createStub(ContainerInterface::class))->getSessionBackend('myidentifier');
    }

    #[Test]
    public function invalidateAllSessionsByUserIdDoesNotLoadSessionsOfOtherUsers(): void
    {
        $backend = $this->createMockForIntersectionOfInterfaces([SessionBackendInterface::class, UserAwareSessionBackendInterface::class]);
        $backend->expects($this->once())->method('getByUserId')->with(1)->willReturn([
            ['ses_id' => 'session1', 'ses_userid' => 1],
        ]);
        $backend->expects($this->never())->method('getAll');
        $backend->expects($this->once())->method('remove')->with('session1');

        new SessionManager(self::createStub(ContainerInterface::class))->invalidateAllSessionsByUserId($backend, 1);
    }

    #[Test]
    public function invalidateAllSessionsByUserIdFiltersSessionsIfBackendIsNotUserAware(): void
    {
        $backend = $this->createMock(SessionBackendInterface::class);
        $backend->method('getAll')->willReturn([
            ['ses_id' => 'session1', 'ses_userid' => 1],
            ['ses_id' => 'session2', 'ses_userid' => 2],
        ]);
        $backend->expects($this->once())->method('remove')->with('session1');

        new SessionManager(self::createStub(ContainerInterface::class))->invalidateAllSessionsByUserId($backend, 1);
    }

    #[Test]
    public function invalidateAllSessionsByUserIdRenewsCurrentSessionInsteadOfRemovingIt(): void
    {
        $backend = $this->createMockForIntersectionOfInterfaces([SessionBackendInterface::class, UserAwareSessionBackendInterface::class]);
        $sessions = [
            ['ses_id' => 'currentSession', 'ses_userid' => 1],
            ['ses_id' => 'otherSession', 'ses_userid' => 1],
        ];
        $backend->method('getAll')->willReturn($sessions);
        $backend->method('getByUserId')->willReturn($sessions);
        $backend->expects($this->once())->method('remove')->with('otherSession');
        $userAuthentication = $this->createMock(BackendUserAuthentication::class);
        $userAuthentication->user = ['uid' => 1];
        $userAuthentication->method('getSession')->willReturn(UserSession::createNonFixated('currentSession'));
        $userAuthentication->expects($this->once())->method('enforceNewSessionId');

        new SessionManager(self::createStub(ContainerInterface::class))->invalidateAllSessionsByUserId($backend, 1, $userAuthentication);
    }
}
