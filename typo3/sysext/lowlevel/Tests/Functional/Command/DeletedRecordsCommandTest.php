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

namespace TYPO3\CMS\Lowlevel\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Lowlevel\Command\DeletedRecordsCommand;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DeletedRecordsCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['lowlevel'];

    public static function deletedRecordsOfThePageTreeAreFoundDataProvider(): iterable
    {
        yield 'all levels' => [99, 0, ['pages' => [2, 5, 6], 'tt_content' => [10, 11, 13]]];
        yield 'one level' => [1, 0, ['pages' => [2, 5, 6], 'tt_content' => [11, 13]]];
        yield 'maximum timestamp' => [99, 300, ['pages' => [2, 5], 'tt_content' => [10, 13]]];
    }

    #[DataProvider('deletedRecordsOfThePageTreeAreFoundDataProvider')]
    #[Test]
    public function deletedRecordsOfThePageTreeAreFound(int $depth, int $maximumTimestamp, array $expected): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DeletedRecords.csv');
        self::assertSame($expected, $this->findDeletedRecords(1, $depth, $maximumTimestamp));
    }

    #[Test]
    public function versionsReferencingEachOtherDoNotLeadToAnEndlessRecursion(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DeletedRecordsCycle.csv');
        self::assertSame(['pages' => [8]], $this->findDeletedRecords(1, 99, 0));
    }

    private function findDeletedRecords(int $pageId, int $depth, int $maximumTimestamp): array
    {
        $subject = $this->get(DeletedRecordsCommand::class);
        $deletedRecords = new \ReflectionMethod($subject, 'findAllFlaggedRecordsInPage')->invoke($subject, $pageId, $depth, $maximumTimestamp);
        $deletedRecords = array_map(static function (array $uids): array {
            $uids = array_map(intval(...), array_values($uids));
            sort($uids);
            return $uids;
        }, $deletedRecords);
        ksort($deletedRecords);
        return $deletedRecords;
    }
}
