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

namespace TYPO3\CMS\IndexedSearch\Tests\Functional\Hook;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\IndexedSearch\Hook\DeleteIndexedData;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DeleteIndexedDataTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['indexed_search'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'indexed_search' => [
                'deleteFromIndexAfterEditing' => 1,
            ],
        ],
    ];

    #[Test]
    public function deleteRemovesIndexOfPageDeletedByEditor(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Repository/RemoveIndexedPhashRow.csv');
        $this->setUpBackendUser(2);

        // DataHandler clears the cache of a page after it has been deleted, the page record is no longer accessible then
        (new DeleteIndexedData())->delete(['uid_page' => 30]);

        self::assertFalse($this->phashExists('eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee'));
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
