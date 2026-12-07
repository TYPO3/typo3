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

namespace TYPO3\CMS\Backend\Tests\Unit\Search\Event;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Search\Event\BeforeSearchInDatabaseRecordProviderEvent;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\DemandProperty;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\DemandPropertyName;
use TYPO3\CMS\Backend\Search\LiveSearch\SearchDemand\SearchDemand;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BeforeSearchInDatabaseRecordProviderEventTest extends UnitTestCase
{
    #[Test]
    public function getSearchPageIdsReturnsGivenPageIds(): void
    {
        $event = new BeforeSearchInDatabaseRecordProviderEvent([1, 2], $this->createSearchDemand());

        self::assertSame([1, 2], $event->getSearchPageIds());
        self::assertFalse($event->hasCustomSearchPageIds());
    }

    private function createSearchDemand(): SearchDemand
    {
        return new SearchDemand([
            new DemandProperty(DemandPropertyName::query, 'foo'),
        ]);
    }

    #[Test]
    public function getSearchPageIdsResolvesPageIdsOnceWhenRead(): void
    {
        $resolver = $this->createResolver();
        $event = new BeforeSearchInDatabaseRecordProviderEvent($resolver(...), $this->createSearchDemand());

        self::assertSame(0, $resolver->calls);
        self::assertSame([1, 2], $event->getSearchPageIds());
        self::assertSame([1, 2], $event->getSearchPageIds());
        self::assertSame(1, $resolver->calls);
        self::assertFalse($event->hasCustomSearchPageIds());
    }

    private function createResolver(): object
    {
        return new class {
            public int $calls = 0;

            public function __invoke(): array
            {
                $this->calls++;
                return [1, 2];
            }
        };
    }

    #[Test]
    public function setSearchPageIdsReplacesPageIdsWithoutResolvingThem(): void
    {
        $resolver = $this->createResolver();
        $event = new BeforeSearchInDatabaseRecordProviderEvent($resolver(...), $this->createSearchDemand());

        $event->setSearchPageIds([3]);

        self::assertSame([3], $event->getSearchPageIds());
        self::assertTrue($event->hasCustomSearchPageIds());
        self::assertSame(0, $resolver->calls);
    }
}
