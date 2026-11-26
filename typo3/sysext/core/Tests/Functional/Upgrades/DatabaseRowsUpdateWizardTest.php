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

namespace TYPO3\CMS\Core\Tests\Functional\Upgrades;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Upgrades\DatabaseRowsUpdateWizard;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DatabaseRowsUpdateWizardTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_rowupdater',
    ];

    #[Test]
    public function rowUpdaterChangesAreWrittenToDatabase(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->insert('tt_content', ['uid' => 1, 'pid' => 0, 'header' => 'Original']);

        $subject = $this->get(DatabaseRowsUpdateWizard::class);
        self::assertTrue($subject->updateNecessary());
        $subject->executeUpdate();
        self::assertFalse($subject->updateNecessary());

        self::assertSame('Updated by row updater', $this->getAllRecords('tt_content')[0]['header']);
    }

    #[Test]
    public function rowsBeyondOneChunkAreUpdated(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $rows = [];
        for ($uid = 1; $uid <= 5001; $uid++) {
            $rows[] = [$uid, 0, 'Original'];
            if (count($rows) === 500) {
                $connection->bulkInsert('tt_content', $rows, ['uid', 'pid', 'header']);
                $rows = [];
            }
        }
        $connection->bulkInsert('tt_content', $rows, ['uid', 'pid', 'header']);

        $this->get(DatabaseRowsUpdateWizard::class)->executeUpdate();

        $headers = array_column($this->getAllRecords('tt_content'), 'header', 'uid');
        self::assertCount(5001, $headers);
        self::assertSame(['Updated by row updater'], array_values(array_unique($headers)));
    }

    #[Test]
    public function updateResumesAfterStoredStartPosition(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $connection->bulkInsert('tt_content', [[1, 0, 'Original'], [2, 0, 'Original'], [3, 0, 'Original']], ['uid', 'pid', 'header']);
        $this->get(Registry::class)->set('installUpdateRows', 'rowUpdatePosition', ['table' => 'tt_content', 'uid' => 2]);

        $this->get(DatabaseRowsUpdateWizard::class)->executeUpdate();

        self::assertSame(
            [1 => 'Original', 2 => 'Original', 3 => 'Updated by row updater'],
            array_column($this->getAllRecords('tt_content'), 'header', 'uid')
        );
        self::assertSame([], $this->get(Registry::class)->get('installUpdateRows', 'rowUpdatePosition', []));
    }

    #[Test]
    public function rowOfTableWithSoftDeleteCapabilityIsUpdated(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Original', 'deleted' => 0]);

        $this->get(DatabaseRowsUpdateWizard::class)->executeUpdate();

        $rows = $this->getAllRecords('pages');
        self::assertCount(1, $rows);
        self::assertSame(1, (int)$rows[0]['deleted']);
    }

    #[Test]
    public function rowOfTableWithoutSoftDeleteCapabilityIsHardDeleted(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_file')->insert('sys_file', [
            'uid' => 1,
            'pid' => 0,
            'storage' => 0,
            'identifier' => '/test.txt',
            'identifier_hash' => 'abc',
            'folder_hash' => 'def',
            'extension' => 'txt',
            'name' => 'test.txt',
        ]);

        $this->get(DatabaseRowsUpdateWizard::class)->executeUpdate();

        self::assertCount(0, $this->getAllRecords('sys_file'));
    }
}
