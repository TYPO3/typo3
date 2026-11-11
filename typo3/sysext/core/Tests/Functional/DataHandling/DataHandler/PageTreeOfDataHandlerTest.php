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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\DataHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Covers the subpages the DataHandler copies and deletes along with a page.
 */
final class PageTreeOfDataHandlerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PageTreeOfDataHandler.csv');
    }

    public static function pagesToCopyAreFoundParentFirstAndInReverseOrderDataProvider(): iterable
    {
        yield 'admin' => [1, 0, 0, [9 => 1, 3 => 1, 2 => 1, 4 => 2]];
        yield 'page copied into the tree is left out' => [1, 0, 2, [9 => 1, 3 => 1]];
        yield 'user without access to a page' => [2, 0, 0, [3 => 1, 2 => 1, 4 => 2]];
        yield 'workspace' => [1, 1, 0, [9 => 1, 3 => 1, 5 => 3, 2 => 1, 4 => 2]];
    }

    #[DataProvider('pagesToCopyAreFoundParentFirstAndInReverseOrderDataProvider')]
    #[Test]
    public function pagesToCopyAreFoundParentFirstAndInReverseOrder(int $backendUserId, int $workspaceId, int $rootId, array $expected): void
    {
        $subject = $this->createDataHandler($backendUserId, $workspaceId);
        self::assertSame($expected, $subject->int_pageTreeInfo([], 1, 99, $rootId));
    }

    #[Test]
    public function pagesToCopyAreLimitedToTheGivenLevels(): void
    {
        self::assertSame([9 => 1, 3 => 1, 2 => 1], $this->createDataHandler(1, 0)->int_pageTreeInfo([], 1, 1, 0));
    }

    public static function pagesToDeleteAreFoundDeepestFirstDataProvider(): iterable
    {
        yield 'without deleted pages' => [true, [4, 2, 6, 5, 3, 9]];
        yield 'with deleted pages' => [false, [4, 8, 7, 2, 6, 5, 3, 9]];
    }

    #[DataProvider('pagesToDeleteAreFoundDeepestFirstDataProvider')]
    #[Test]
    public function pagesToDeleteAreFoundDeepestFirst(bool $useDeletedRestriction, array $expected): void
    {
        $subject = $this->createDataHandler(1, 0);
        $pages = new \ReflectionMethod($subject, 'getSubPagesOfPage')->invoke($subject, 1, $useDeletedRestriction);
        self::assertSame($expected, array_map(static fn(array $page): int => (int)$page['uid'], $pages));
        self::assertSame('First', array_column($pages, 'title', 'uid')[2]);
    }

    private function createDataHandler(int $backendUserId, int $workspaceId): DataHandler
    {
        $backendUser = $this->setUpBackendUser($backendUserId);
        $backendUser->workspace = $workspaceId;
        $subject = $this->get(DataHandler::class);
        $subject->start([], [], $backendUser);
        return $subject;
    }
}
