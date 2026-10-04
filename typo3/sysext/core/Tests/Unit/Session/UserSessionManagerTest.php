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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Authentication\IpLocker;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Security\JwtTrait;
use TYPO3\CMS\Core\Session\Backend\Exception\SessionNotFoundException;
use TYPO3\CMS\Core\Session\Backend\SessionBackendInterface;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Session\UserSessionManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class UserSessionManagerTest extends UnitTestCase
{
    use JwtTrait;

    public static function willExpireDataProvider(): array
    {
        return [
            [
                'sessionLifetime' => 120,
                'gracePeriod' => 120,
                'expectedResult' => true,
            ],
            [
                'sessionLifetime' => 120,
                'gracePeriod' => 60,
                'expectedResult' => false,
            ],
            [
                'sessionLifetime' => 120,
                'gracePeriod' => 240,
                'expectedResult' => true,
            ],
        ];
    }

    #[DataProvider('willExpireDataProvider')]
    #[Test]
    public function willExpireWillExpire(int $sessionLifetime, int $gracePeriod, bool $expectedResult): void
    {
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            $sessionLifetime,
            new IpLocker(0, 0),
            'FE',
            self::createFrozenClock(1700000000)
        );
        $session = $subject->createAnonymousSession();
        self::assertEquals($expectedResult, $subject->willExpire($session, $gracePeriod));
    }

    public static function getRemainingLifetimeDataProvider(): array
    {
        return [
            'fresh session has the full lifetime left' => [
                'sessionLifetime' => 120,
                'secondsSinceLastUpdate' => 0,
                'expectedResult' => 120,
            ],
            'remaining lifetime shrinks with time' => [
                'sessionLifetime' => 120,
                'secondsSinceLastUpdate' => 50,
                'expectedResult' => 70,
            ],
            'expired session has no lifetime left' => [
                'sessionLifetime' => 120,
                'secondsSinceLastUpdate' => 200,
                'expectedResult' => 0,
            ],
            'lifetime zero means always expired' => [
                'sessionLifetime' => 0,
                'secondsSinceLastUpdate' => 0,
                'expectedResult' => 0,
            ],
        ];
    }

    #[DataProvider('getRemainingLifetimeDataProvider')]
    #[Test]
    public function getRemainingLifetimeReturnsSecondsUntilExpiry(int $sessionLifetime, int $secondsSinceLastUpdate, int $expectedResult): void
    {
        $sessionBackendStub = self::createStub(SessionBackendInterface::class);
        $subject = new UserSessionManager(
            $sessionBackendStub,
            $sessionLifetime,
            new IpLocker(0, 0),
            'BE',
            self::createFrozenClock(1700000000 + $secondsSinceLastUpdate)
        );
        $session = UserSession::createNonFixated('some-session-id', 1700000000);
        self::assertSame($expectedResult, $subject->getRemainingLifetime($session));
    }

    #[Test]
    public function hasExpiredIsCalculatedCorrectly(): void
    {
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            60,
            new IpLocker(0, 0),
            'FE',
            self::createFrozenClock(1700000000)
        );
        $expiredSession = UserSession::createFromRecord('random-string', ['ses_tstamp' => 1700000000 - 500]);
        self::assertTrue($subject->hasExpired($expiredSession));
        $newSession = UserSession::createFromRecord('random-string', ['ses_tstamp' => 1700000000]);
        self::assertFalse($subject->hasExpired($newSession));
    }

    #[Test]
    public function elevateToFixatedUserSessionUsesClockForSessionTimestamp(): void
    {
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $sessionBackendMock->expects($this->once())->method('set')
            ->with('random-string', self::callback(static fn(array $sessionRecord): bool => $sessionRecord['ses_tstamp'] === 1700000000))
            ->willReturnArgument(1);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            60,
            new IpLocker(0, 0),
            'FE',
            self::createFrozenClock(1700000000)
        );
        $subject->setLogger(new NullLogger());
        $session = UserSession::createNonFixated('random-string', 1700000000 - 500);
        $elevatedSession = $subject->elevateToFixatedUserSession($session, 13);
        self::assertSame(1700000000, $elevatedSession->getLastUpdated());
    }

    private static function createFrozenClock(int $timestamp): ClockInterface
    {
        return new class ($timestamp) implements ClockInterface {
            public function __construct(private readonly int $timestamp) {}

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('@' . $this->timestamp);
            }
        };
    }

    #[Test]
    public function createFromRequestOrAnonymousCreatesProperSessionObjectForValidSessionJwt(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'secret-encryption-key-test';
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $sessionBackendMock->method('get')->with('valid-session')->willReturn([
            'ses_id' => 'valid-session',
            'ses_userid' => 13,
            'ses_data' => serialize(['propertyA' => 42, 'propertyB' => 'great']),
            'ses_tstamp' => time(),
            'ses_iplock' => '[DISABLED]',
        ]);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            50,
            new IpLocker(0, 0),
            'FE'
        );
        $subject->setLogger(new NullLogger());
        $cookieDomain = 'example.org';
        $validSessionJwt = self::encodeHashSignedJwt(
            [
                'identifier' => 'valid-session',
                'time' => (new \DateTimeImmutable())->format(\DateTimeImmutable::RFC3339),
                'scope' => [
                    'domain' => $cookieDomain,
                    'path' => '/',
                ],
            ],
            self::createSigningKeyFromEncryptionKey(UserSession::class)
        );

        $normalizedParams = $this->createMock(NormalizedParams::class);
        $normalizedParams->method('getRequestHostOnly')->willReturn($cookieDomain);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(static fn(string $name): mixed => match ($name) {
            'normalizedParams' => $normalizedParams,
            default => null,
        });
        $request->method('getCookieParams')->willReturn(['bar' => $validSessionJwt]);
        $persistedSession = $subject->createFromRequestOrAnonymous($request, 'bar');
        self::assertEquals(13, $persistedSession->getUserId());
        self::assertFalse($persistedSession->isAnonymous());
        self::assertFalse($persistedSession->isNew());
        self::assertEquals(42, $persistedSession->get('propertyA'));
        self::assertEquals('great', $persistedSession->get('propertyB'));
        self::assertNull($persistedSession->get('propertyC'));
    }

    #[Test]
    public function createFromRequestOrAnonymousCreatesProperSessionObjectForInvalidSession(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'secret-encryption-key-test';
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $sessionBackendMock->method('get')->with('invalid-session')->willThrowException(
            new SessionNotFoundException('Session not found', 1669358326)
        );
        $subject = new UserSessionManager(
            $sessionBackendMock,
            50,
            new IpLocker(0, 0),
            'FE'
        );
        $subject->setLogger(new NullLogger());

        $cookieDomain = 'example.org';
        $normalizedParams = $this->createMock(NormalizedParams::class);
        $normalizedParams->method('getRequestHostOnly')->willReturn($cookieDomain);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(static fn(string $name): mixed => match ($name) {
            'normalizedParams' => $normalizedParams,
            default => null,
        });
        $request->method('getCookieParams')->willReturnOnConsecutiveCalls([], ['foo' => 'invalid-session']);
        $anonymousSession = $subject->createFromRequestOrAnonymous($request, 'foo');
        self::assertTrue($anonymousSession->isNew());
        self::assertTrue($anonymousSession->isAnonymous());

        $anonymousSessionFromInvalidBackendRequest = $subject->createFromRequestOrAnonymous($request, 'foo');
        self::assertTrue($anonymousSessionFromInvalidBackendRequest->isNew());
        self::assertTrue($anonymousSessionFromInvalidBackendRequest->isAnonymous());
    }

    #[Test]
    public function updateSessionWillSetLastUpdated(): void
    {
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $sessionBackendMock->method('update')->with(self::anything(), self::anything())->willReturn([
            'ses_id' => 'valid-session',
            'ses_userid' => 13,
            'ses_data' => serialize(['propertyA' => 42, 'propertyB' => 'great']),
            'ses_tstamp' => 7654321,
            'ses_iplock' => '[DISABLED]',
        ]);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            60,
            new IpLocker(0, 0),
            'FE'
        );
        $session = UserSession::createFromRecord('random-string', ['ses_tstamp' => time() - 500]);
        $session = $subject->updateSession($session);
        self::assertSame(7654321, $session->getLastUpdated());
    }

    #[Test]
    public function fixateAnonymousSessionWillUpdateSessionObject(): void
    {
        $sessionBackendMock = $this->createMock(SessionBackendInterface::class);
        $sessionBackendMock->method('set')->with(self::anything(), self::anything())->willReturn([
            'ses_id' => 'valid-session',
            'ses_userid' => 0,
            'ses_data' => serialize(['propertyA' => 42, 'propertyB' => 'great']),
            'ses_tstamp' => 7654321,
            'ses_iplock' => IpLocker::DISABLED_LOCK_VALUE,
        ]);
        $subject = new UserSessionManager(
            $sessionBackendMock,
            60,
            new IpLocker(0, 0),
            'FE'
        );
        $session = UserSession::createFromRecord('random-string', ['ses_tstamp' => time() - 500]);
        $session = $subject->fixateAnonymousSession($session);
        self::assertSame(IpLocker::DISABLED_LOCK_VALUE, $session->getIpLock());
        self::assertNull($session->getUserId());
        self::assertSame(7654321, $session->getLastUpdated());
    }
}
