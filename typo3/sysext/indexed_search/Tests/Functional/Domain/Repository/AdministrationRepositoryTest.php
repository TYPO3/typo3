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

namespace TYPO3\CMS\IndexedSearch\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\IndexedSearch\Domain\Repository\AdministrationRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AdministrationRepositoryTest extends FunctionalTestCase
{
    private const PHASH_ACCESSIBLE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const PHASH_INACCESSIBLE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const PHASH_DELETED_PAGE = 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee';

    protected array $coreExtensionsToLoad = ['indexed_search'];

    #[Test]
    public function removeIndexedPhashRowRemovesEntryOfAccessiblePageForEditor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(2);
        $this->get(AdministrationRepository::class)->removeIndexedPhashRow(self::PHASH_ACCESSIBLE, 0, 1);

        self::assertFalse($this->phashExists(self::PHASH_ACCESSIBLE));
    }

    #[Test]
    public function removeIndexedPhashRowKeepsEntryOfInaccessiblePageForEditor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(2);
        $this->get(AdministrationRepository::class)->removeIndexedPhashRow(self::PHASH_INACCESSIBLE, 0, 1);

        self::assertTrue($this->phashExists(self::PHASH_INACCESSIBLE));
    }

    #[Test]
    public function removeIndexedPhashRowRemovesEntryOfInaccessiblePageForAdmin(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(1);
        $this->get(AdministrationRepository::class)->removeIndexedPhashRow(self::PHASH_INACCESSIBLE, 0, 1);

        self::assertFalse($this->phashExists(self::PHASH_INACCESSIBLE));
    }

    #[Test]
    public function removeIndexedPhashRowKeepsAllEntriesOfInaccessiblePageForEditor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(2);
        $this->get(AdministrationRepository::class)->removeIndexedPhashRow('ALL', 20, 0);

        self::assertTrue($this->phashExists(self::PHASH_INACCESSIBLE));
    }

    #[Test]
    public function removeIndexedPhashRowRemovesEntriesOfDeletedPageWithoutPermissionCheck(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(2);
        $this->get(AdministrationRepository::class)->removeIndexedPhashRow('ALL', 30, 0, false);

        self::assertFalse($this->phashExists(self::PHASH_DELETED_PAGE));
    }

    private function phashExists(string $phash): bool
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('index_phash');
        $count = $queryBuilder
            ->count('phash')
            ->from('index_phash')
            ->where(
                $queryBuilder->expr()->eq(
                    'phash',
                    $queryBuilder->createNamedParameter($phash, Connection::PARAM_STR)
                )
            )
            ->executeQuery()
            ->fetchOne();
        return (int)$count === 1;
    }
}
