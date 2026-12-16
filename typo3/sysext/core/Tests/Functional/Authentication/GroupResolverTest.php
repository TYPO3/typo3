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
use TYPO3\CMS\Core\Authentication\GroupResolver;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class GroupResolverTest extends FunctionalTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_groups.csv');
    }

    public static function findAllUsersOfGroupsHandlesRecursiveCallsDataProvider(): array
    {
        return [
            'invalid group' => [
                [238],
                [],
            ],
            'direct group with multiple users' => [
                [1],
                [2, 3, 6],
            ],
            'direct group with one users' => [
                [4],
                [3],
            ],
            'direct and indirect subgroup with one users' => [
                [2],
                [3],
            ],
            'subgroup with no direct reference' => [
                [5],
                [3],
            ],
            'subgroup and direct with no direct reference' => [
                [5, 2, 3],
                [3],
            ],
            'no group given' => [
                [],
                [],
            ],
        ];
    }

    /**
     * @param int[] $groupIds
     */
    #[DataProvider('findAllUsersOfGroupsHandlesRecursiveCallsDataProvider')]
    #[Test]
    public function findAllUsersOfGroupsHandlesRecursiveCalls(array $groupIds, array $expectedUsers): void
    {
        $subject = $this->get(GroupResolver::class);
        $users = $subject->findAllUsersInGroups($groupIds, 'be_groups', 'be_users');
        self::assertEquals($expectedUsers, array_map(intval(...), array_column($users, 'uid')));
    }

    public static function resolveGroupsForUserListsSubgroupsBeforeTheirGroupDataProvider(): \Generator
    {
        yield 'no group' => ['', []];
        yield 'unknown group' => ['238', []];
        yield 'hidden group' => ['11', []];
        yield 'group without subgroups' => ['1', [1]];
        yield 'subgroups including their own group are left out' => ['3', [2, 5, 3]];
        yield 'subgroups are listed again for each group including them' => ['1,2,4,6', [1, 5, 3, 2, 4, 5, 3, 2, 6]];
        yield 'hidden and deleted subgroups are left out with their subgroups' => ['10', [15, 13, 10]];
        yield 'subgroups over several levels' => ['17', [15, 13, 10, 16, 17]];
        yield 'group given as subgroup and directly' => ['13,15', [15, 13, 15]];
    }

    #[DataProvider('resolveGroupsForUserListsSubgroupsBeforeTheirGroupDataProvider')]
    #[Test]
    public function resolveGroupsForUserListsSubgroupsBeforeTheirGroup(string $userGroups, array $expectedGroups): void
    {
        $groups = $this->get(GroupResolver::class)->resolveGroupsForUser(['uid' => 42, 'usergroup' => $userGroups], 'be_groups');
        self::assertSame($expectedGroups, array_map(intval(...), array_column($groups, 'uid')));
    }

    public static function resolveGroupsForUserIncludesHiddenGroupsIfRequestedByContextDataProvider(): \Generator
    {
        yield 'hidden group' => ['11', [14, 11]];
        yield 'hidden subgroup, deleted subgroup is left out' => ['10', [14, 11, 15, 13, 10]];
    }

    #[DataProvider('resolveGroupsForUserIncludesHiddenGroupsIfRequestedByContextDataProvider')]
    #[Test]
    public function resolveGroupsForUserIncludesHiddenGroupsIfRequestedByContext(string $userGroups, array $expectedGroups): void
    {
        $context = new Context();
        $context->setAspect('visibility', new VisibilityAspect(includeHiddenContent: true));
        $groups = $this->get(GroupResolver::class)->resolveGroupsForUser(['uid' => 42, 'usergroup' => $userGroups], 'be_groups', $context);
        self::assertSame($expectedGroups, array_map(intval(...), array_column($groups, 'uid')));
    }

    public static function findAllParentGroupIdsFindsGroupsIncludingTheGivenGroupsDataProvider(): \Generator
    {
        yield 'no parent group' => [[1], []];
        yield 'parent groups over several levels, without the given group' => [[5], [2, 3, 6]];
        yield 'given groups are left out' => [[2, 3], [6]];
        yield 'hidden parent groups are left out with their parent groups' => [[13], [10, 16, 17]];
        yield 'parent groups of a hidden group' => [[11], [10, 16, 17]];
    }

    /**
     * @param list<int> $groupIds
     * @param list<int> $expectedGroupIds
     */
    #[DataProvider('findAllParentGroupIdsFindsGroupsIncludingTheGivenGroupsDataProvider')]
    #[Test]
    public function findAllParentGroupIdsFindsGroupsIncludingTheGivenGroups(array $groupIds, array $expectedGroupIds): void
    {
        self::assertSame($expectedGroupIds, $this->get(GroupResolver::class)->findAllParentGroupIds($groupIds, 'be_groups'));
    }
}
