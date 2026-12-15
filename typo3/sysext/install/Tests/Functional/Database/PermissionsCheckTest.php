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

namespace TYPO3\CMS\Install\Tests\Functional\Database;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Install\Database\PermissionsCheck;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PermissionsCheckTest extends FunctionalTestCase
{
    use DefaultConnectionConfigurationTrait;

    protected array $coreExtensionsToLoad = ['install'];

    /**
     * Only the SELECT check is used, as the other checks expect the empty
     * database of an installation, while the test instance has all tables.
     */
    private function checkSelect(): array
    {
        return $this->get(PermissionsCheck::class)
            ->checkSelect()
            ->getMessages();
    }

    #[Test]
    public function checkSelectPassesWithTheDefaultConnectionConfiguration(): void
    {
        self::assertSame([], $this->checkSelect());
    }

    #[Test]
    #[Group('not-sqlite')]
    public function checkSelectPassesWithPortConfiguredAsString(): void
    {
        $this->configureDefaultConnectionPortAsString();
        self::assertSame([], $this->checkSelect());
    }

    #[Test]
    public function checkSelectPassesWithUrlBasedConnectionConfiguration(): void
    {
        $this->configureDefaultConnectionAsUrl();
        self::assertSame([], $this->checkSelect());
    }
}
