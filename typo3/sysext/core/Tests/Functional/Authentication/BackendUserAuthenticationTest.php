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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Mfa\MfaRequiredException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendUserAuthenticationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_defaulttsconfig',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/sys_filemounts.csv');
    }

    #[Test]
    public function getFileMountRecordsReturnsFilemounts(): void
    {
        $backendUser = $this->setUpBackendUser(3);
        self::assertCount(3, $backendUser->getFileMountRecords());
    }

    public static function allowedFileExtensionsOfFileMountsOfTheSameFolderAreMergedDataProvider(): \Generator
    {
        yield 'both restricted' => ['jpg', 'png', 'jpg,png'];
        yield 'later one unrestricted' => ['jpg', '', ''];
        yield 'earlier one unrestricted' => ['', 'jpg', ''];
    }

    #[DataProvider('allowedFileExtensionsOfFileMountsOfTheSameFolderAreMergedDataProvider')]
    #[Test]
    public function allowedFileExtensionsOfFileMountsOfTheSameFolderAreMerged(string $allowedFileExtensions, string $otherAllowedFileExtensions, string $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/sys_filemounts_same_folder.csv');
        $connection = $this->getConnectionPool()->getConnectionForTable('sys_filemounts');
        $connection->update('sys_filemounts', ['allowed_file_extensions' => $allowedFileExtensions], ['uid' => 1]);
        $connection->update('sys_filemounts', ['allowed_file_extensions' => $otherAllowedFileExtensions], ['uid' => 4]);
        $backendUser = $this->setUpBackendUser(8);

        $fileMountRecords = $backendUser->getFileMountRecords();

        self::assertSame($expected, $fileMountRecords['1:content']['allowed_file_extensions']);
    }

    #[Test]
    public function getFileMountRecordsAreResolvedPerBackendUser(): void
    {
        self::assertCount(3, $this->setUpBackendUser(3)->getFileMountRecords());
        self::assertSame([], $this->setUpBackendUser(2)->getFileMountRecords());
    }

    #[Test]
    public function readOnlyMountPointWithStorageIsAddedToFileMountRecords(): void
    {
        $backendUser = $this->setUpBackendUser(3);
        $backendUser->user['TSconfig'] = 'options.folderTree.altElementBrowserMountPoints = 1:/read-only/';
        $backendUser->fetchGroupData();

        $fileMountRecords = $backendUser->getFileMountRecords();

        self::assertCount(4, $fileMountRecords);
        self::assertSame(1, $fileMountRecords['1/read-only/-readonly']['base']);
        self::assertSame('1:/read-only/', $fileMountRecords['1/read-only/-readonly']['identifier']);
        self::assertTrue($fileMountRecords['1/read-only/-readonly']['read_only']);
    }

    #[Test]
    public function readOnlyMountPointWithoutStorageUsesDefaultStorage(): void
    {
        $backendUser = $this->setUpBackendUser(3);
        $backendUser->user['TSconfig'] = 'options.folderTree.altElementBrowserMountPoints = /read-only/';
        $backendUser->fetchGroupData();

        $fileMountRecords = $backendUser->getFileMountRecords();

        self::assertSame(1, $fileMountRecords['1/read-only/-readonly']['base']);
        self::assertSame('1:/read-only/', $fileMountRecords['1/read-only/-readonly']['identifier']);
    }

    #[Test]
    public function getTranslatedPageOnWebMountIsInWebMountForNonAdminUser(): void
    {
        $subject = $this->setUpBackendUser(2);
        self::assertNotNull($subject->isInWebMount(2));
    }

    #[Test]
    public function userTsConfigIsResolvedProperlyWithPrioritization(): void
    {
        // Uses ext:test_defaulttsconfig/Configuration/user.tsconfig
        $subject = $this->setUpBackendUser(2);
        $subject->user['TSconfig'] = 'custom.property = from user';
        $subject->userGroupsUID[] = 13;
        $subject->userGroups[13]['TSconfig'] = "custom.property = from group\ncustom.groupProperty = 13";
        $subject->fetchGroupData();
        $result = $subject->getTSConfig();
        self::assertEquals('from user', $result['custom.']['property']);
        self::assertEquals('13', $result['custom.']['groupProperty']);
        self::assertEquals('installation-wide-configuration', $result['custom.']['generic']);
    }

    #[Test]
    public function getWebmountsFilterOutInaccessiblePages(): void
    {
        $subject = $this->setUpBackendUser(2);
        $result = $subject->getWebmounts();
        self::assertNotContains(3, $result, 'Deleted page is not filtered out');
        self::assertNotContains(4, $result, 'Page user has no permission to read is not filtered out');
        self::assertNotContains(5, $result, 'Not existing page is not filtered out');
        self::assertContains(40, $result, 'Accessible Page Tree Entry Points, child of a not accessible page is not shown');
        self::assertEquals([1, 40], $result);
    }

    #[Test]
    public function loadGroupsWithProperSettingsAndOrder(): void
    {
        $subject = $this->setUpBackendUser(3);
        $subject->fetchGroupData();
        self::assertEquals('content_status,web_layout,records,file_filelist', $subject->groupData['modules']);
        self::assertEquals([1, 4, 5, 3, 2, 6], $subject->userGroupsUID);
        self::assertEquals(['groupValue' => 'from_group_6', 'userValue' => 'from_user_3'], $subject->getTSConfig()['test.']['default.']);
    }

    #[Test]
    public function mfaRequiredExceptionIsThrown(): void
    {
        $this->expectException(MfaRequiredException::class);
        // This will set up a user and therefore implicit call the ->checkAuthentication() method
        // which should fail since the user in the fixture has MFA activated but not yet passed.
        $this->setUpBackendUser(4);
    }

    public static function isImportEnabledDataProvider(): array
    {
        return [
            'admin user' => [
                1,
                true,
            ],
            'editor user' => [
                2,
                false,
            ],
            'editor user - enableImportForNonAdminUser = 1' => [
                6,
                true,
            ],
        ];
    }

    #[DataProvider('isImportEnabledDataProvider')]
    #[Test]
    public function isImportEnabledReturnsExpectedValues(int $userId, bool $expected): void
    {
        $subject = $this->setUpBackendUser($userId);
        self::assertEquals($expected, $subject->isImportEnabled());
    }

    public static function isExportEnabledDataProvider(): array
    {
        return [
            'admin user' => [
                1,
                true,
            ],
            'editor user' => [
                2,
                false,
            ],
            'editor user - enableExportForNonAdminUser = 1' => [
                6,
                true,
            ],
        ];
    }

    #[DataProvider('isExportEnabledDataProvider')]
    #[Test]
    public function isExportEnabledReturnsExpectedValues(int $userId, bool $expected): void
    {
        $subject = $this->setUpBackendUser($userId);
        self::assertEquals($expected, $subject->isExportEnabled());
    }

    #[Test]
    public function userTsConfigConditionMatchesAdminUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users_tsconfig_conditions.csv');
        $userTsConfig = $this->setUpBackendUser(10)->getTSConfig();
        self::assertSame('yes', $userTsConfig['isAdminMatched'] ?? null);
        self::assertArrayNotHasKey('isNotAdminMatched', $userTsConfig);
        self::assertSame('yes', $userTsConfig['isLoggedInMatched'] ?? null);
    }

    #[Test]
    public function userTsConfigConditionMatchesNonAdminUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users_tsconfig_conditions.csv');
        $userTsConfig = $this->setUpBackendUser(11)->getTSConfig();
        self::assertArrayNotHasKey('isAdminMatched', $userTsConfig);
        self::assertSame('yes', $userTsConfig['isNotAdminMatched'] ?? null);
        self::assertSame('yes', $userTsConfig['isLoggedInMatched'] ?? null);
    }

    public static function userTsConfigConditionMatchesWorkspaceOfUserDataProvider(): \Generator
    {
        yield 'user in live workspace' => [0, 1, ['isLiveMatched' => 'yes']];
        yield 'user in custom workspace' => [1, 0, ['isWorkspaceMatched' => 'yes']];
    }

    #[DataProvider('userTsConfigConditionMatchesWorkspaceOfUserDataProvider')]
    #[Test]
    public function userTsConfigConditionMatchesWorkspaceOfUser(int $workspaceOfUser, int $workspaceOfContext, array $expected): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update('be_users', [
            'workspace_id' => $workspaceOfUser,
            'TSconfig' => "[workspace.isLive]\nisLiveMatched = yes\n[END]\n[workspace.workspaceId == 1]\nisWorkspaceMatched = yes\n[END]",
        ], ['uid' => 3]);
        $context = $this->get(Context::class);
        $context->setAspect('workspace', new WorkspaceAspect($workspaceOfContext));
        $subject = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $subject->setBeUserByUid(3);
        $subject->fetchGroupData();
        self::assertSame($expected, array_intersect_key($subject->getTSConfig(), ['isLiveMatched' => true, 'isWorkspaceMatched' => true]));
        // The workspace of the request is kept
        self::assertSame($workspaceOfContext, $context->getPropertyFromAspect('workspace', 'id'));
    }

    /**
     * The backend user module loads the group data of other users. The user TSconfig
     * conditions of such a user are evaluated against that user. After that, the backend
     * user aspect must point to the current backend user again.
     */
    #[Test]
    public function fetchGroupDataOfAnotherUserKeepsBackendUserAspectOfCurrentUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users_tsconfig_conditions.csv');
        $this->setUpBackendUser(11);
        $otherUser = GeneralUtility::makeInstance(BackendUserAuthentication::class);
        $otherUser->setBeUserByUid(10);
        $otherUser->fetchGroupData();
        $otherUserTsConfig = $otherUser->getTSConfig();
        self::assertSame('yes', $otherUserTsConfig['isAdminMatched'] ?? null);
        self::assertArrayNotHasKey('isNotAdminMatched', $otherUserTsConfig);
        $backendUserAspect = $this->get(Context::class)->getAspect('backend.user');
        self::assertSame(11, $backendUserAspect->get('id'));
        self::assertFalse($backendUserAspect->isAdmin());
    }

    #[Test]
    public function adminInSwitchUserModeIsSystemMaintainerInDevelopmentContext(): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->setSessionData('backuserid', 2);
        $this->withApplicationContext('Development', static function () use ($backendUser): void {
            self::assertTrue($backendUser->isSystemMaintainer());
        });
    }

    #[Test]
    public function adminInSwitchUserModeIsNoSystemMaintainerInProductionContext(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['systemMaintainers'] = [1];
        $backendUser = $this->setUpBackendUser(1);
        $this->withApplicationContext('Production', static function () use ($backendUser): void {
            self::assertTrue($backendUser->isSystemMaintainer());
            $backendUser->setSessionData('backuserid', 2);
            self::assertFalse($backendUser->isSystemMaintainer());
        });
    }

    private function withApplicationContext(string $context, \Closure $callback): void
    {
        $original = Environment::getContext();
        $initialize = static fn(ApplicationContext $applicationContext) => Environment::initialize(
            $applicationContext,
            Environment::isCli(),
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
        $initialize(new ApplicationContext($context));
        try {
            $callback();
        } finally {
            $initialize($original);
        }
    }
}
