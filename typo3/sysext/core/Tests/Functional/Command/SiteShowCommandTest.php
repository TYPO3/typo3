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

namespace TYPO3\CMS\Core\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;

final class SiteShowCommandTest extends AbstractCommandTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->writeSiteConfiguration('show-me', $this->buildSiteConfiguration(8000, 'https://show.me/'));
    }

    #[Test]
    public function identifierIsStillRequiredWithoutInteractiveMode(): void
    {
        $result = $this->executeConsoleCommand('site:show');

        self::assertSame(1, $result['status']);
        self::assertStringContainsString('Not enough arguments (missing: "identifier").', $result['stderr']);
    }

    #[Test]
    public function interactiveModeWithoutLowlevelNamesThePackage(): void
    {
        $result = $this->executeConsoleCommand('site:show -i show-me');

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('Interactive mode needs the package typo3/cms-lowlevel', $result['stderr']);
        self::assertSame('', $result['stdout']);
    }
}
