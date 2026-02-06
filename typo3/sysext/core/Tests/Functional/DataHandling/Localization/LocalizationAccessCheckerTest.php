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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\Localization\LocalizationAccessChecker;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LocalizationAccessCheckerTest extends FunctionalTestCase
{
    public static function recordsOnRootLevelDataProvider(): array
    {
        return [
            'admin may localize record of table allowed on root level' => [
                'backendUserId' => 1,
                'table' => 'tt_content',
                'rootLevel' => -1,
                'expected' => true,
            ],
            'admin may not localize record of table not allowed on root level' => [
                'backendUserId' => 1,
                'table' => 'tt_content',
                'rootLevel' => 0,
                'expected' => false,
            ],
            'editor may not localize record on root level' => [
                'backendUserId' => 2,
                'table' => 'tt_content',
                'rootLevel' => -1,
                'expected' => false,
            ],
            'editor may localize record of table ignoring the root level restriction' => [
                'backendUserId' => 2,
                'table' => 'sys_file_metadata',
                'rootLevel' => null,
                'expected' => true,
            ],
        ];
    }

    #[Test]
    #[DataProvider('recordsOnRootLevelDataProvider')]
    public function recordsOnRootLevelAreLocalizableAsInDataHandler(int $backendUserId, string $table, ?int $rootLevel, bool $expected): void
    {
        if ($rootLevel !== null) {
            $GLOBALS['TCA'][$table]['ctrl']['rootLevel'] = $rootLevel;
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser($backendUserId);
        $record = [
            'uid' => 1,
            'pid' => 0,
            'CType' => 'text',
            'sys_language_uid' => 0,
            'editlock' => 0,
        ];

        $result = $this->get(LocalizationAccessChecker::class)->isRecordLocalizable($table, $record, 1, 0, [], $backendUser);

        self::assertSame($expected, $result);
    }

    public static function tableRestrictionsDataProvider(): array
    {
        return [
            'table in live workspace' => [
                'tableControl' => [],
                'workspaceId' => 0,
                'liveEdit' => 0,
                'expected' => true,
            ],
            'read-only table' => [
                'tableControl' => ['readOnly' => true],
                'workspaceId' => 0,
                'liveEdit' => 0,
                'expected' => false,
            ],
            'workspace aware table in workspace' => [
                'tableControl' => ['versioningWS' => true],
                'workspaceId' => 1,
                'liveEdit' => 0,
                'expected' => true,
            ],
            'table not workspace aware in workspace' => [
                'tableControl' => ['versioningWS' => false],
                'workspaceId' => 1,
                'liveEdit' => 0,
                'expected' => false,
            ],
            'table not workspace aware in workspace with live edit' => [
                'tableControl' => ['versioningWS' => false],
                'workspaceId' => 1,
                'liveEdit' => 1,
                'expected' => true,
            ],
        ];
    }

    #[Test]
    #[DataProvider('tableRestrictionsDataProvider')]
    public function readOnlyAndWorkspaceRestrictionsOfTableAreRespected(array $tableControl, int $workspaceId, int $liveEdit, bool $expected): void
    {
        $GLOBALS['TCA']['tt_content']['ctrl'] = array_replace($GLOBALS['TCA']['tt_content']['ctrl'], ['rootLevel' => -1], $tableControl);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->workspace = $workspaceId;
        $backendUser->workspaceRec = ['uid' => $workspaceId, 'live_edit' => $liveEdit];
        $record = [
            'uid' => 1,
            'pid' => 0,
            'CType' => 'text',
            'sys_language_uid' => 0,
            'editlock' => 0,
        ];

        $result = $this->get(LocalizationAccessChecker::class)->isRecordLocalizable('tt_content', $record, 1, 0, [], $backendUser);

        self::assertSame($expected, $result);
    }

    #[Test]
    public function pagesAreNotLocalizable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $record = [
            'uid' => 1,
            'pid' => 0,
            'sys_language_uid' => 0,
        ];

        $result = $this->get(LocalizationAccessChecker::class)->checkLocalizationAccess('pages', $record, 1, 0, [], $backendUser);

        self::assertFalse($result->isAllowed);
    }

    #[Test]
    public function recordWithoutRawRecordIsNotLocalizable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $record = self::createStub(RecordInterface::class);
        $record->method('getRawRecord')->willReturn(null);
        $GLOBALS['TCA']['tt_content']['ctrl']['rootLevel'] = -1;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $result = $this->get(LocalizationAccessChecker::class)->checkLocalizationAccess('tt_content', $record, 1, 0, [], $backendUser);

        self::assertFalse($result->isAllowed);
    }
}
