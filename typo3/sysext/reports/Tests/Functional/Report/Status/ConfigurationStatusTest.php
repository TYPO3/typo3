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

namespace TYPO3\CMS\Reports\Tests\Functional\Report\Status;

use Doctrine\DBAL\Platforms\MariaDBPlatform as DoctrineMariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform as DoctrineMySQLPlatform;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Report\Status\ConfigurationStatus;
use TYPO3\CMS\Reports\Status;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConfigurationStatusTest extends FunctionalTestCase
{
    // "scheduler" is loaded to cover tx_scheduler_task.parameters: a "type => json"
    // column that is declared in TCA only and not part of any ext_tables.sql.
    protected array $coreExtensionsToLoad = ['reports', 'scheduler'];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'Connections' => [
                'Default' => [
                    'defaultTableOptions' => [
                        'charset' => 'utf8mb4',
                        'collation' => 'utf8mb4_unicode_ci',
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $platform = $this->getDefaultConnection()->getDatabasePlatform();
        if (!$platform instanceof DoctrineMariaDBPlatform && !$platform instanceof DoctrineMySQLPlatform) {
            self::markTestSkipped('Test only relevant for MySQL and MariaDB.');
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
    }

    #[Test]
    public function columnCollationDeclaredInTableDefinitionIsNotReportedAsError(): void
    {
        $this->setDatabaseDefaultCharsetUtf8mb4();
        // sys_refindex.hash is declared with "CHARACTER SET ascii COLLATE ascii_bin" in
        // ext_tables.sql and thereby deviates from defaultTableOptions on purpose. On
        // MariaDB, the TCA-only json column tx_scheduler_task.parameters gets utf8mb4_bin.
        $result = $this->getMysqlDatabaseUtf8Status();
        self::assertSame(ContextualFeedbackSeverity::OK, $result->getSeverity());
    }

    #[Test]
    public function undeclaredColumnCollationIsReportedAsError(): void
    {
        $this->setDatabaseDefaultCharsetUtf8mb4();
        $connection = $this->getDefaultConnection();
        $connection->executeStatement(
            'ALTER TABLE be_users MODIFY username varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_swedish_ci DEFAULT \'\' NOT NULL'
        );
        try {
            $result = $this->getMysqlDatabaseUtf8Status();
            self::assertSame(ContextualFeedbackSeverity::ERROR, $result->getSeverity());
        } finally {
            $connection->executeStatement(
                'ALTER TABLE be_users MODIFY username varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT \'\' NOT NULL'
            );
        }
    }

    /**
     * Depending on the server version, the test database may have been created
     * with a non utf8 default character set (e.g. latin1 on MariaDB < 10.6),
     * which would make the check under test bail out early.
     */
    private function setDatabaseDefaultCharsetUtf8mb4(): void
    {
        $connection = $this->getDefaultConnection();
        $connection->executeStatement(
            'ALTER DATABASE ' . $connection->quoteIdentifier($connection->getDatabase())
            . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
    }

    private function getMysqlDatabaseUtf8Status(): Status
    {
        return $this->get(ConfigurationStatus::class)->getStatus()['mysqlDatabaseUsesUtf8'];
    }

    private function getDefaultConnection(): Connection
    {
        return $this->get(ConnectionPool::class)->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
    }
}
