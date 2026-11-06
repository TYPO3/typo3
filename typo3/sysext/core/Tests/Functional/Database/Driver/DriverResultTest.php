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

namespace TYPO3\CMS\Core\Tests\Functional\Database\Driver;

use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DriverResultTest extends FunctionalTestCase
{
    private const BLOB_VALUE = "\x00\x01binary\xff";

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_registry')->insert(
            'sys_registry',
            [
                'entry_namespace' => 'driver-result-test',
                'entry_key' => 'key',
                'entry_value' => self::BLOB_VALUE,
            ],
            ['entry_value' => Connection::PARAM_LOB]
        );
    }

    #[Test]
    public function fetchOneReturnsBlobColumnAsString(): void
    {
        self::assertSame(self::BLOB_VALUE, $this->selectBlobColumn()->fetchOne());
    }

    #[Test]
    public function fetchAssociativeReturnsBlobColumnAsString(): void
    {
        self::assertSame(['entry_value' => self::BLOB_VALUE], $this->selectBlobColumn()->fetchAssociative());
    }

    #[Test]
    public function fetchFirstColumnReturnsBlobColumnAsString(): void
    {
        self::assertSame([self::BLOB_VALUE], $this->selectBlobColumn()->fetchFirstColumn());
    }

    private function selectBlobColumn(): Result
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('sys_registry');
        return $queryBuilder
            ->select('entry_value')
            ->from('sys_registry')
            ->where(
                $queryBuilder->expr()->eq('entry_namespace', $queryBuilder->createNamedParameter('driver-result-test'))
            )
            ->executeQuery();
    }
}
