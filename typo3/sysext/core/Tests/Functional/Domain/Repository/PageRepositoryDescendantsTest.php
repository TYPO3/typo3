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
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Tests\Functional\Domain\Repository\Fixtures\QueryCountingMiddleware;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageRepositoryDescendantsTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'globalDriverMiddlewares' => [
                'typo3-tests/query-counting' => [
                    'target' => QueryCountingMiddleware::class,
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FrontendPageTree.csv');
    }

    public static function descendantPageIdsAreResolvedDataProvider(): iterable
    {
        yield 'all levels' => [0, 99, 0, [], false, [2, 4, 8, 13, 21, 22, 20, 21, 22, 15, 16]];
        yield 'one level' => [0, 1, 0, [], false, [2, 13, 20, 15]];
        yield 'begin at second level' => [0, 99, 1, [], false, [4, 8, 21, 22, 21, 22, 16]];
        yield 'excluded page' => [0, 99, 0, [15], false, [2, 4, 8, 13, 21, 22, 20, 21, 22]];
        yield 'enable fields bypassed' => [0, 99, 0, [], true, [2, 3, 4, 5, 6, 7, 8, 9, 10, 13, 21, 22, 20, 21, 22, 15, 16]];
        yield 'workspace' => [1, 99, 0, [], false, [2, 31, 13, 21, 22, 20, 21, 22, 15, 16]];
    }

    #[Test]
    #[DataProvider('descendantPageIdsAreResolvedDataProvider')]
    public function descendantPageIdsAreResolved(int $workspaceId, int $depth, int $begin, array $excludePageIds, bool $bypassEnableFieldsCheck, array $expected): void
    {
        $subject = $this->createSubject($workspaceId);
        self::assertSame($expected, $subject->getDescendantPageIdsRecursive(1, $depth, $begin, $excludePageIds, $bypassEnableFieldsCheck));
    }

    #[Test]
    public function descendantPageIdsOfAMountPointAreThoseOfTheMountedPage(): void
    {
        self::assertSame([21, 22], $this->createSubject(0)->getDescendantPageIdsRecursive(13, 99));
        self::assertSame([20, 21, 22], $this->createSubject(0)->getDescendantPageIdsRecursive(14, 99));
    }

    #[Test]
    public function pageIdsOfSeveralPagesAreResolved(): void
    {
        self::assertSame([2, 4, 15, 16], array_values($this->createSubject(0)->getPageIdsRecursive([2, 15], 99)));
    }

    #[Test]
    public function numberOfQueriesDoesNotDependOnTheNumberOfPages(): void
    {
        $subject = $this->createSubject(0);
        QueryCountingMiddleware::$count = 0;
        $subject->getDescendantPageIdsRecursive(2, 99);
        self::assertSame(3, QueryCountingMiddleware::$count);
    }

    private function createSubject(int $workspaceId): PageRepository
    {
        $context = clone $this->get(Context::class);
        $context->setAspect('workspace', new WorkspaceAspect($workspaceId));
        return GeneralUtility::makeInstance(PageRepository::class, $context);
    }
}
