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

namespace TYPO3\CMS\Core\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Domain\Repository\RecordAncestryRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordAncestryRepositoryTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RecordAncestryCategories.csv');
    }

    public static function findAncestorUidsDataProvider(): \Generator
    {
        yield 'ancestors from the parent up, without the record itself' => [4, 0, [3, 2, 1]];
        yield 'hidden records are part of the ancestry' => [3, 0, [2, 1]];
        yield 'record on the top level' => [1, 0, []];
        yield 'deleted parent ends the ancestry' => [6, 0, []];
        yield 'deleted record has no ancestry' => [5, 0, []];
        yield 'parent cycle ends without the record itself' => [7, 0, [8]];
        yield 'not existing record' => [99, 0, []];
        yield 'invalid uid' => [0, 0, []];
        yield 'live position of a record moved in a workspace' => [10, 0, [1]];
        yield 'workspace position of a record moved in a workspace' => [10, 1, [9]];
        yield 'records new in a workspace' => [13, 1, [12, 9]];
        yield 'record new in a workspace is not found live' => [13, 0, []];
    }

    /**
     * @param list<int> $expectedUids
     */
    #[DataProvider('findAncestorUidsDataProvider')]
    #[Test]
    public function findAncestorUidsReturnsTheAncestorsOfARecord(int $uid, int $workspaceId, array $expectedUids): void
    {
        self::assertSame(
            $expectedUids,
            $this->get(RecordAncestryRepository::class)->findAncestorUids('sys_category', 'parent', $uid, $workspaceId)
        );
    }
}
