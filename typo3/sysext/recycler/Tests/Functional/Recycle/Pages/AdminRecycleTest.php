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

namespace TYPO3\CMS\Recycler\Tests\Functional\Recycle\Pages;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Recycler\Domain\Model\DeletedRecords;
use TYPO3\CMS\Recycler\Tests\Functional\Recycle\AbstractRecycleTestCase;

final class AdminRecycleTest extends AbstractRecycleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/be_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/be_users.csv');
        // Set up "admin" user
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function retrieveDeletedPagesNoRecursion(): void
    {
        $deletedPages = $this->getDeletedPages(1, 0);
        self::assertCount(1, $deletedPages);
        self::assertArrayHasKey('pages', $deletedPages);
        self::assertCount(3, $deletedPages['pages']);
        self::assertGreaterThan(0, (int)($deletedPages['pages'][0]['uid'] ?? 0));
        self::assertSame(3, (int)$deletedPages['pages'][0]['uid']);
    }

    #[Test]
    public function undeletingAPageUndeletesItsDeletedParentPages(): void
    {
        $affectedRecords = GeneralUtility::makeInstance(DeletedRecords::class)->undeleteData(['pages:5']);

        self::assertSame(2, $affectedRecords);
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $deletedPageIds = $queryBuilder->select('uid')->from('pages')
            ->where($queryBuilder->expr()->eq('deleted', 1))->executeQuery()->fetchFirstColumn();
        self::assertEqualsCanonicalizing([3, 6, 7], array_map(intval(...), $deletedPageIds));
    }

    #[Test]
    public function retrieveDeletedPagesOneLevelRecursion(): void
    {
        $deletedPages = $this->getDeletedPages(1, 1);
        self::assertCount(1, $deletedPages);
        self::assertArrayHasKey('pages', $deletedPages);
        self::assertCount(4, $deletedPages['pages']);
        self::assertGreaterThan(0, (int)($deletedPages['pages'][0]['uid'] ?? 0));
        self::assertSame(3, (int)$deletedPages['pages'][0]['uid']);
    }
}
