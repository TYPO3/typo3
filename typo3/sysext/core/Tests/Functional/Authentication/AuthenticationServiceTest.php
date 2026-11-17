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
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Authentication\AuthenticationService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PhpassPasswordHash;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Testcase for class \TYPO3\CMS\Core\Authentication\AuthenticationService
 */
final class AuthenticationServiceTest extends FunctionalTestCase
{
    private AuthenticationService $subject;

    protected function setUp(): void
    {
        $this->subject = new AuthenticationService();
        $this->subject->setLogger(new NullLogger());
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
    }

    #[Test]
    public function getUserReturnsOnlyNotDeletedRecords(): void
    {
        $this->subject->pObj = new BackendUserAuthentication();
        $this->subject->login = [
            'status' => 'login',
            'uname' => 'test1',
            'uident' => 'password',
            'uident_text' => 'password',
        ];
        $this->subject->db_user = [
            'table' => 'be_users',
            'userid_column' => 'uid',
            'enable_clause' => '',
            'username_column' => 'username',
        ];
        $result = $this->subject->getUser();
        self::assertSame('test1', $result['username']);
        self::assertSame(0, (int)$result['deleted']);
    }

    #[Test]
    public function authUserIsNotResponsibleForPasswordWithoutSuitableHashMethod(): void
    {
        $this->initializeAuthUser('password');
        self::assertSame(100, $this->subject->authUser(['uid' => 1, 'password' => 'aPlainTextPassword']));
    }

    #[Test]
    public function authUserRefusesPasswordNotMatchingTheHash(): void
    {
        $this->initializeAuthUser('notMyPassword');
        $passwordHash = new PhpassPasswordHash()->getHashedPassword('myPassword');
        self::assertSame(0, $this->subject->authUser(['uid' => 1, 'password' => $passwordHash]));
    }

    #[Test]
    public function authUserAcceptsPasswordMatchingTheHash(): void
    {
        $this->initializeAuthUser('myPassword');
        $passwordHash = $this->get(PasswordHashFactory::class)->getDefaultHashInstance('BE')->getHashedPassword('myPassword');
        $storedHash = $this->getStoredPasswordHash(1);

        self::assertSame(200, $this->subject->authUser(['uid' => 1, 'password' => $passwordHash]));

        self::assertSame($storedHash, $this->getStoredPasswordHash(1));
    }

    #[Test]
    public function authUserReplacesOutdatedHashOfAcceptedPassword(): void
    {
        $this->initializeAuthUser('myPassword');
        $passwordHash = new PhpassPasswordHash()->getHashedPassword('myPassword');

        self::assertSame(200, $this->subject->authUser(['uid' => 1, 'password' => $passwordHash]));

        $storedHash = $this->getStoredPasswordHash(1);
        $defaultHashInstance = $this->get(PasswordHashFactory::class)->getDefaultHashInstance('BE');
        self::assertTrue($defaultHashInstance->isValidSaltedPW($storedHash));
        self::assertTrue($defaultHashInstance->checkPassword('myPassword', $storedHash));
    }

    private function initializeAuthUser(string $submittedPassword): void
    {
        $this->subject->initAuth(
            'authUserBE',
            ['uident_text' => $submittedPassword, 'uname' => 'test1'],
            ['db_user' => ['table' => 'be_users'], 'HTTP_HOST' => '', 'REMOTE_ADDR' => '192.168.1.1'],
            new BackendUserAuthentication()
        );
    }

    private function getStoredPasswordHash(int $uid): string
    {
        return (string)$this->get(ConnectionPool::class)->getConnectionForTable('be_users')
            ->select(['password'], 'be_users', ['uid' => $uid])->fetchOne();
    }
}
