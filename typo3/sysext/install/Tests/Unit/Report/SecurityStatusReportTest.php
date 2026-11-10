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

namespace TYPO3\CMS\Install\Tests\Unit\Report;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Install\Report\SecurityStatusReport;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class SecurityStatusReportTest extends UnitTestCase
{
    #[Test]
    public function getStatusWithoutRequestSkipsServerResponseCheck(): void
    {
        $GLOBALS['LANG'] = self::createStub(LanguageService::class);

        $result = new SecurityStatusReport(self::createStub(UriBuilder::class))->getStatus();

        self::assertSame(['installToolProtection'], array_keys($result));
    }
}
