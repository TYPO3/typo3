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

namespace TYPO3\CMS\Backend\Tests\Functional\Security\SudoMode;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Security\SudoMode\PasswordVerification;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PasswordVerificationTest extends FunctionalTestCase
{
    private const string ADMIN_PASSWORD = 'admin-password-1234';
    private const string EDITOR_PASSWORD = 'editor-password-1234';

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertBackendUser(1, 'admin', self::ADMIN_PASSWORD, true);
        $this->insertBackendUser(2, 'editor', self::EDITOR_PASSWORD, false);
    }

    #[Test]
    public function acceptsOriginalUserPasswordInSwitchUserMode(): void
    {
        $this->setUpSwitchedBackendUser();

        $verified = $this->get(PasswordVerification::class)
            ->verifyBackendUserPassword(self::ADMIN_PASSWORD, $GLOBALS['BE_USER']);

        self::assertTrue($verified);
    }

    #[Test]
    public function rejectsImpersonatedUserPasswordInSwitchUserMode(): void
    {
        $this->setUpSwitchedBackendUser();

        $verified = $this->get(PasswordVerification::class)
            ->verifyBackendUserPassword(self::EDITOR_PASSWORD, $GLOBALS['BE_USER']);

        self::assertFalse($verified);
    }

    #[Test]
    public function rejectsImpersonatedUserPasswordIfOriginalUserIsGone(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->setAndSaveSessionData('backuserid', 99);

        $verified = $this->get(PasswordVerification::class)
            ->verifyBackendUserPassword(self::EDITOR_PASSWORD, $GLOBALS['BE_USER']);

        self::assertFalse($verified);
    }

    #[Test]
    public function acceptsCurrentUserPasswordWithoutSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);

        $verified = $this->get(PasswordVerification::class)
            ->verifyBackendUserPassword(self::EDITOR_PASSWORD, $GLOBALS['BE_USER']);

        self::assertTrue($verified);
    }

    #[Test]
    public function rejectsOtherUserPasswordWithoutSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);

        $verified = $this->get(PasswordVerification::class)
            ->verifyBackendUserPassword(self::ADMIN_PASSWORD, $GLOBALS['BE_USER']);

        self::assertFalse($verified);
    }

    private function setUpSwitchedBackendUser(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->setAndSaveSessionData('backuserid', 1);
    }

    private function insertBackendUser(int $uid, string $username, string $password, bool $admin): void
    {
        $passwordHash = $this->get(PasswordHashFactory::class)
            ->getDefaultHashInstance('BE')
            ->getHashedPassword($password);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->insert('be_users', [
            'uid' => $uid,
            'username' => $username,
            'password' => $passwordHash,
            'admin' => (int)$admin,
        ]);
    }
}
