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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Workspaces\Command\WorkspaceVersionRecordsCommand;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WorkspaceVersionRecordsCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    #[Test]
    public function versionsOfThePageTreeAreFound(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/VersionRecords.csv');
        $foundRecords = $this->findVersions(1, 99);
        self::assertSame(['pages' => [3, 4, 5], 'tt_content' => [11]], $foundRecords['all_versioned_records']);
        self::assertSame(['pages' => [4]], $foundRecords['versions_in_live']);
        self::assertSame(['pages' => [5]], $foundRecords['invalid_workspace']);
    }

    #[Test]
    public function versionsReferencingEachOtherDoNotLeadToAnEndlessRecursion(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/VersionRecordsCycle.csv');
        self::assertSame(['pages' => [8, 9]], $this->findVersions(1, 99)['all_versioned_records']);
    }

    private function findVersions(int $pageId, int $depth): array
    {
        $subject = $this->get(WorkspaceVersionRecordsCommand::class);
        new \ReflectionProperty($subject, 'allWorkspaces')->setValue($subject, [0 => 'Live', 1 => 'Workspace']);
        new \ReflectionMethod($subject, 'traversePageTreeForVersionedRecords')->invoke($subject, $pageId, $depth);
        $foundRecords = new \ReflectionProperty($subject, 'foundRecords')->getValue($subject);
        foreach ($foundRecords as &$recordsByTable) {
            $recordsByTable = array_map(static function (array $uids): array {
                $uids = array_map(intval(...), array_values($uids));
                sort($uids);
                return $uids;
            }, $recordsByTable);
            ksort($recordsByTable);
        }
        return $foundRecords;
    }
}
