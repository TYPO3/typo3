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

namespace TYPO3\CMS\Install\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Install\Service\SetupDatabaseService;
use TYPO3\CMS\Install\Tests\Functional\Database\DefaultConnectionConfigurationTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * SQLite does not support listing databases.
 */
#[Group('not-sqlite')]
final class SetupDatabaseServiceTest extends FunctionalTestCase
{
    use DefaultConnectionConfigurationTrait;

    protected array $coreExtensionsToLoad = ['install'];

    private function assertDatabaseListContainsTheTestDatabase(string $databaseName): void
    {
        $databases = array_column($this->get(SetupDatabaseService::class)->getDatabaseList(), null, 'name');
        self::assertArrayHasKey($databaseName, $databases);
        // A failing connection to the database would list it as read-only without tables
        self::assertFalse($databases[$databaseName]['readonly']);
        self::assertGreaterThan(0, $databases[$databaseName]['tables']);
    }

    #[Test]
    public function getDatabaseListContainsTheConfiguredDatabase(): void
    {
        $this->assertDatabaseListContainsTheTestDatabase($GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['dbname']);
    }

    #[Test]
    public function getDatabaseListHandlesPortConfiguredAsString(): void
    {
        $databaseName = $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['dbname'];
        $this->configureDefaultConnectionPortAsString();
        $this->assertDatabaseListContainsTheTestDatabase($databaseName);
    }

    #[Test]
    public function getDatabaseListHandlesUrlBasedConnectionConfiguration(): void
    {
        $databaseName = $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['dbname'];
        $this->configureDefaultConnectionAsUrl();
        $this->assertDatabaseListContainsTheTestDatabase($databaseName);
    }
}
