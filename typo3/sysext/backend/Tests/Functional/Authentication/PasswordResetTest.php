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

namespace TYPO3\CMS\Backend\Tests\Functional\Authentication;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use TYPO3\CMS\Backend\Authentication\PasswordReset;
use TYPO3\CMS\Backend\Command\ResetPasswordCommand;
use TYPO3\CMS\Backend\Controller\ResetPasswordController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\RateLimiter\Storage\CachingFrameworkStorage;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Core\SysLog\Action\Login as SystemLogLoginAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PasswordResetTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();
    }

    #[Test]
    public function isNotEnabledWorks(): void
    {
        $subject = $this->get(PasswordReset::class);
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = false;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = false;
        self::assertFalse($subject->isEnabled());
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        self::assertFalse($subject->isEnabled());
    }

    #[Test]
    public function isNotEnabledWithNoUsers(): void
    {
        $subject = $this->get(PasswordReset::class);
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = false;
        self::assertFalse($subject->isEnabled());
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        self::assertFalse($subject->isEnabled());
    }

    #[Test]
    public function isEnabledExcludesAdministrators(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users_only_admins.csv');
        $subject = $this->get(PasswordReset::class);
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = false;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = false;
        self::assertFalse($subject->isEnabled());
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = false;
        self::assertFalse($subject->isEnabled());
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        self::assertTrue($subject->isEnabled());
    }

    #[Test]
    public function isEnabledForUserTest(): void
    {
        $subject = $this->get(PasswordReset::class);
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = false;

        // False since no users exist
        self::assertFalse($subject->isEnabledForUser(3));

        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');

        // False since reset for admins is not enabled
        self::assertFalse($subject->isEnabledForUser(1));
        // False since user has no email set
        self::assertFalse($subject->isEnabledForUser(2));
        // False since user has no password set
        self::assertFalse($subject->isEnabledForUser(4));
        // False since user is disabled
        self::assertFalse($subject->isEnabledForUser(7));

        // Now true since user with email+password exist
        self::assertTrue($subject->isEnabledForUser(3));

        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        // True since "passwordResetForAdmins" is now set
        self::assertTrue($subject->isEnabledForUser(1));
    }

    #[Test]
    public function noEmailIsFound(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'null';
        $emailAddress = 'does-not-exist@example.com';
        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock->expects($this->atLeastOnce())->method('warning')->with(
            'Password reset requested for email {email} but no valid users',
            ['email' => 'does-not-exist@example.com']
        );
        $subject = new PasswordReset(
            $loggerMock,
            $this->get(MailerInterface::class),
            $this->get(TemplatedEmailFactory::class),
            new HashService(),
            new Random(),
            $this->get(ConnectionPool::class),
            new NoopEventDispatcher(),
            new PasswordHashFactory(),
            $this->get(UriBuilder::class),
            $this->get(SessionManager::class),
            $this->createRateLimiterFactory(),
            $this->createRateLimiterFactory(),
        );
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $subject->initiateReset($request, new Context(), $emailAddress);
    }

    #[Test]
    public function ambiguousEmailIsTriggeredForMultipleValidUsers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'null';
        $emailAddress = 'duplicate@example.com';
        $logger = new class implements LoggerInterface {
            use LoggerTrait;
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };
        $subject = new PasswordReset(
            $logger,
            $this->get(MailerInterface::class),
            $this->get(TemplatedEmailFactory::class),
            new HashService(),
            new Random(),
            $this->get(ConnectionPool::class),
            new NoopEventDispatcher(),
            new PasswordHashFactory(),
            $this->get(UriBuilder::class),
            $this->get(SessionManager::class),
            $this->createRateLimiterFactory(),
            $this->createRateLimiterFactory(),
        );
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $request = new ServerRequest('https://localhost/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams);
        $subject->initiateReset($request, new Context(), $emailAddress);
        self::assertEquals('warning', $logger->records[0]['level']);
        self::assertEquals($emailAddress, $logger->records[0]['context']['email']);
    }

    #[Test]
    public function passwordResetEmailIsTriggeredForValidUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'null';
        $emailAddress = 'editor-with-email@example.com';
        $username = 'editor-with-email';
        $logger = new class implements LoggerInterface {
            use LoggerTrait;
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };
        $subject = new PasswordReset(
            $logger,
            $this->get(MailerInterface::class),
            $this->get(TemplatedEmailFactory::class),
            new HashService(),
            new Random(),
            $this->get(ConnectionPool::class),
            new NoopEventDispatcher(),
            new PasswordHashFactory(),
            $this->get(UriBuilder::class),
            $this->get(SessionManager::class),
            $this->createRateLimiterFactory(),
            $this->createRateLimiterFactory(),
        );
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $request = new ServerRequest('https://localhost/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams);
        $subject->initiateReset($request, new Context(), $emailAddress);
        self::assertEquals('info', $logger->records[0]['level']);
        self::assertEquals($emailAddress, $logger->records[0]['context']['email']);
        self::assertEquals($username, $logger->records[0]['context']['username']);
    }

    #[Test]
    public function invalidTokenCannotResetPassword(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'null';
        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock->expects($this->exactly(2))->method('warning')->with('Password reset not possible. Valid user for token not found.');
        $subject = new PasswordReset(
            $loggerMock,
            $this->get(MailerInterface::class),
            $this->get(TemplatedEmailFactory::class),
            new HashService(),
            new Random(),
            $this->get(ConnectionPool::class),
            new NoopEventDispatcher(),
            new PasswordHashFactory(),
            $this->get(UriBuilder::class),
            $this->get(SessionManager::class),
            $this->createRateLimiterFactory(),
            $this->createRateLimiterFactory(),
        );
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withQueryParams(['t' => 'token', 'i' => 'identity', 'e' => 13465444]);
        $subject->resetPassword($request, new Context());
        // Now with a password
        $request = $request->withParsedBody(['password' => 'str0NGpassw0RD!', 'passwordrepeat' => 'str0NGpassw0RD!']);
        $subject->resetPassword($request, new Context());
        self::assertSame([], $this->getPasswordResetSystemLogEntries());
    }

    public static function invalidPasswordIsLoggedToSystemLogDataProvider(): array
    {
        return [
            'empty password' => ['', '', 'emptyPassword'],
            'password repeat does not match' => ['str0NGpassw0RD!', 'str0NGpassw0RD?', 'passwordMismatch'],
            'password policy not fulfilled' => ['short', 'short', 'passwordPolicy'],
        ];
    }

    #[DataProvider('invalidPasswordIsLoggedToSystemLogDataProvider')]
    #[Test]
    public function invalidPasswordIsLoggedToSystemLog(string $password, string $passwordRepeat, string $expectedReason): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $request = $this->createResetPasswordRequest($this->createResetTokenForUser(3, 'editor-with-email@example.com', time() + 3600))
            ->withParsedBody(['password' => $password, 'passwordrepeat' => $passwordRepeat]);

        self::assertFalse($this->get(PasswordReset::class)->resetPassword($request, new Context()));

        $entries = $this->getPasswordResetSystemLogEntries();
        self::assertCount(1, $entries);
        self::assertSame(3, (int)$entries[0]['userid']);
        self::assertSame(3, (int)$entries[0]['recuid']);
        self::assertSame(SystemLogErrorClassification::WARNING, (int)$entries[0]['error']);
        self::assertSame('192.0.2.1', $entries[0]['IP']);
        $logData = json_decode($entries[0]['log_data'], true);
        self::assertSame('editor-with-email', $logData['username']);
        self::assertSame($expectedReason, $logData['reason']);
    }

    #[Test]
    public function tamperedTokenIsLoggedToSystemLog(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $queryParams = $this->createResetTokenForUser(3, 'editor-with-email@example.com', time() + 3600);
        $queryParams['t'] = 'tampered' . $queryParams['t'];
        $request = $this->createResetPasswordRequest($queryParams);

        self::assertFalse($this->get(PasswordReset::class)->isValidResetTokenFromRequest($request, new Context()));

        $entries = $this->getPasswordResetSystemLogEntries();
        self::assertCount(1, $entries);
        self::assertSame(3, (int)$entries[0]['userid']);
        self::assertSame(SystemLogErrorClassification::SECURITY_NOTICE, (int)$entries[0]['error']);
        self::assertSame('invalidToken', json_decode($entries[0]['log_data'], true)['reason']);
    }

    #[Test]
    public function tamperedExpirationDateIsLoggedToSystemLog(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $queryParams = $this->createResetTokenForUser(3, 'editor-with-email@example.com', time() - 3600);
        $queryParams['e'] = time() + 3600;
        $request = $this->createResetPasswordRequest($queryParams)
            ->withParsedBody(['password' => 'str0NGpassw0RD!', 'passwordrepeat' => 'str0NGpassw0RD!']);

        self::assertFalse($this->get(PasswordReset::class)->resetPassword($request, new Context()));

        $entries = $this->getPasswordResetSystemLogEntries();
        self::assertCount(1, $entries);
        self::assertSame(SystemLogErrorClassification::SECURITY_NOTICE, (int)$entries[0]['error']);
        self::assertSame('invalidToken', json_decode($entries[0]['log_data'], true)['reason']);
    }

    #[Test]
    public function expiredTokenIsLoggedToSystemLog(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $request = $this->createResetPasswordRequest($this->createResetTokenForUser(3, 'editor-with-email@example.com', time() - 3600));

        self::assertFalse($this->get(PasswordReset::class)->isValidResetTokenFromRequest($request, new Context()));

        $entries = $this->getPasswordResetSystemLogEntries();
        self::assertCount(1, $entries);
        self::assertSame(3, (int)$entries[0]['userid']);
        self::assertSame(SystemLogErrorClassification::WARNING, (int)$entries[0]['error']);
        self::assertSame('expiredToken', json_decode($entries[0]['log_data'], true)['reason']);
    }

    #[Test]
    public function validTokenIsNotLoggedToSystemLog(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $request = $this->createResetPasswordRequest($this->createResetTokenForUser(3, 'editor-with-email@example.com', time() + 3600));

        self::assertTrue($this->get(PasswordReset::class)->isValidResetTokenFromRequest($request, new Context()));
        self::assertSame([], $this->getPasswordResetSystemLogEntries());
    }

    /**
     * The identity of a reset link is the SHA1 of email address and uid, so anybody who knows
     * the email address can send links for a user who never requested a reset.
     */
    #[Test]
    public function userWithoutPendingResetIsNotLoggedToSystemLog(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $request = $this->createResetPasswordRequest([
            't' => 'guessed',
            'e' => time() + 3600,
            'i' => hash(HashAlgo::SHA1->value, 'editor-with-email@example.com3'),
        ]);

        self::assertFalse($this->get(PasswordReset::class)->isValidResetTokenFromRequest($request, new Context()));
        self::assertSame([], $this->getPasswordResetSystemLogEntries());
    }

    #[Test]
    public function repeatedFailedResetsAreLoggedToSystemLogUpToTheRateLimit(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $queryParams = $this->createResetTokenForUser(3, 'editor-with-email@example.com', time() + 3600);
        $queryParams['t'] = 'tampered' . $queryParams['t'];
        $request = $this->createResetPasswordRequest($queryParams);
        $subject = $this->get(PasswordReset::class);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            self::assertFalse($subject->isValidResetTokenFromRequest($request, new Context()));
        }

        self::assertCount(5, $this->getPasswordResetSystemLogEntries());
    }

    #[Test]
    public function passwordResetFinishActionLogsTamperedTokenOnce(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['BE_USER'] = new BackendUserAuthentication();
        $GLOBALS['BE_USER']->initializeUserSessionManager();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        $queryParams = $this->createResetTokenForUser(3, 'editor-with-email@example.com', time() + 3600);
        $queryParams['t'] = 'tampered' . $queryParams['t'];
        $request = $this->createResetPasswordRequest($queryParams)
            ->withParsedBody(['password' => 'str0NGpassw0RD!', 'passwordrepeat' => 'str0NGpassw0RD!'])
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'localhost', 'SCRIPT_NAME' => '/typo3/index.php', 'REMOTE_ADDR' => '192.0.2.1']))
            ->withAttribute('route', new Route('/login/password-reset/finish', ['packageName' => 'typo3/cms-backend']));

        $body = (string)$this->get(ResetPasswordController::class)->passwordResetFinishAction($request)->getBody();

        self::assertStringContainsString('The password reset link is invalid or has expired.', $body);
        $entries = $this->getPasswordResetSystemLogEntries();
        self::assertCount(1, $entries);
        self::assertSame('invalidToken', json_decode($entries[0]['log_data'], true)['reason']);
    }

    public static function mailFailureDoesNotChangeResponseDataProvider(): array
    {
        return [
            'one user with this email address' => ['editor-with-email@example.com'],
            'several users with this email address' => ['duplicate@example.com'],
        ];
    }

    #[DataProvider('mailFailureDoesNotChangeResponseDataProvider')]
    #[Test]
    public function mailFailureDoesNotChangeResponse(string $emailAddress): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->configureUnreachableMailServer();
        $GLOBALS['BE_USER'] = new BackendUserAuthentication();
        $GLOBALS['BE_USER']->initializeUserSessionManager();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');

        $expected = $this->initiatePasswordReset('does-not-exist@example.com');
        $actual = $this->initiatePasswordReset($emailAddress);

        self::assertSame(200, $actual->getStatusCode());
        self::assertSame($expected->getStatusCode(), $actual->getStatusCode());
        self::assertSame($expected->getHeaders(), $actual->getHeaders());
        self::assertSame(
            str_replace('does-not-exist@example.com', $emailAddress, (string)$expected->getBody()),
            (string)$actual->getBody()
        );
        self::assertStringContainsString($emailAddress, (string)$actual->getBody());
    }

    #[Test]
    public function resetPasswordCommandReportsMailFailure(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->configureUnreachableMailServer();
        $commandTester = new CommandTester(new ResetPasswordCommand(new Context(), $this->get(PasswordReset::class)));

        $this->expectException(TransportExceptionInterface::class);
        $commandTester->execute(['backendurl' => 'https://localhost/typo3/', 'email' => 'editor-with-email@example.com']);
    }

    private function configureUnreachableMailServer(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'smtp';
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_smtp_server'] = '127.0.0.1:1';
    }

    private function initiatePasswordReset(string $emailAddress): ResponseInterface
    {
        $serverParams = ['HTTP_HOST' => 'localhost', 'SCRIPT_NAME' => '/typo3/index.php', 'REMOTE_ADDR' => '192.0.2.1'];
        $request = new ServerRequest('https://localhost/typo3/', 'POST', null, [], $serverParams);
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($serverParams))
            ->withAttribute('route', new Route('/login/password-reset/initiate-reset', ['packageName' => 'typo3/cms-backend']))
            ->withParsedBody(['email' => $emailAddress]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $this->get(ResetPasswordController::class)->initiatePasswordResetAction($request);
    }

    /**
     * @return array{t: string, e: int, i: string}
     */
    private function createResetTokenForUser(int $userId, string $emailAddress, int $expirationTimestamp): array
    {
        $token = 'token-for-user-' . $userId;
        $hash = new HashService()->hmac($token . '|' . $expirationTimestamp . '|' . $emailAddress . '|' . $userId, 'password-reset', HashAlgo::SHA3_256);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update(
            'be_users',
            ['password_reset_token' => new PasswordHashFactory()->getDefaultHashInstance('BE')->getHashedPassword($hash)],
            ['uid' => $userId]
        );
        return ['t' => $token, 'e' => $expirationTimestamp, 'i' => hash(HashAlgo::SHA1->value, $emailAddress . $userId)];
    }

    private function createResetPasswordRequest(array $queryParams): ServerRequest
    {
        return new ServerRequest('https://localhost/typo3/', 'POST', null, [], ['REMOTE_ADDR' => '192.0.2.1'])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withQueryParams($queryParams);
    }

    private function getPasswordResetSystemLogEntries(): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('sys_log');
        return $queryBuilder
            ->select('*')
            ->from('sys_log')
            ->where(
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter(SystemLogType::LOGIN, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('action', $queryBuilder->createNamedParameter(SystemLogLoginAction::PASSWORD_RESET_FAILED, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * This test uses the given RateLimiterFactory configuration allowing 3 password reset attempts within a
     * sliding window timeframe of 30 minutes.
     */
    #[Test]
    public function passwordResetEmailIsRateLimitedForValidUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordReset'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['BE']['passwordResetForAdmins'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'null';
        $emailAddress = 'editor-with-email@example.com';
        $logger = new class implements LoggerInterface {
            use LoggerTrait;
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => $level,
                    'message' => $message,
                    'context' => $context,
                ];
            }
        };

        // Flush system caches to have a clear state in case of requests affecting the rate limit test
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->flushCaches();

        $subject = new PasswordReset(
            $logger,
            $this->get(MailerInterface::class),
            $this->get(TemplatedEmailFactory::class),
            new HashService(),
            new Random(),
            $this->get(ConnectionPool::class),
            new NoopEventDispatcher(),
            new PasswordHashFactory(),
            $this->get(UriBuilder::class),
            $this->get(SessionManager::class),
            $this->createRateLimiterFactory(),
            $this->createRateLimiterFactory(),
        );
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $request = new ServerRequest('https://localhost/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams);
        $subject->initiateReset($request, new Context(), $emailAddress); // 1st successful password reset
        $subject->initiateReset($request, new Context(), $emailAddress); // 2nd successful password reset
        $subject->initiateReset($request, new Context(), $emailAddress); // 3rd successful password reset
        $subject->initiateReset($request, new Context(), $emailAddress); // Rate limiter steps in, no email sent
        // 3rd successful password reset
        self::assertEquals('info', $logger->records[2]['level']);
        self::assertEquals($emailAddress, $logger->records[2]['context']['email']);
        // blocked 4th attempt due to rate limiter
        self::assertEquals('alert', $logger->records[3]['level']);
        self::assertEquals($emailAddress, $logger->records[3]['context']['email']);
    }

    private function createRateLimiterFactory(): RateLimiterFactory
    {
        return new RateLimiterFactory(
            $this->get(CachingFrameworkStorage::class),
            ['id' => 'backend', 'policy' => 'sliding_window', 'limit' => 3, 'interval' => '30 minutes'],
        );
    }
}
