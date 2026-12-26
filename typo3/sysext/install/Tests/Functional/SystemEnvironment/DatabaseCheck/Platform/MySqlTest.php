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

namespace TYPO3\CMS\Install\Tests\Functional\SystemEnvironment\DatabaseCheck\Platform;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Install\SystemEnvironment\DatabaseCheck\Platform\MySql;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[Group('not-sqlite')]
#[Group('not-postgres')]
final class MySqlTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['install'];

    #[Test]
    public function getStatusReportsNoIssueForUtf8DatabaseOnServerWithOtherDefaultCharset(): void
    {
        $connectionPool = $this->get(ConnectionPool::class);
        $connection = $connectionPool->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
        $connection->executeStatement(
            'ALTER DATABASE ' . $connection->quoteIdentifier($connection->getDatabase()) . ' CHARACTER SET utf8mb4'
        );
        $connection->executeStatement('SET SESSION character_set_server = latin1');

        $issues = array_filter(
            new MySql($connectionPool)->getStatus()->getAllMessages(),
            static fn(FlashMessage $message): bool => $message->getSeverity() !== ContextualFeedbackSeverity::OK
        );

        self::assertSame([], array_map(static fn(FlashMessage $message): string => $message->getTitle(), array_values($issues)));
    }
}
