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

namespace TYPO3\CMS\Install\Tests\Functional\Report;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Install\Report\SecurityStatusReport;
use TYPO3\CMS\Install\Service\EnableFileService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SecurityStatusReportTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['reports'];

    protected function tearDown(): void
    {
        EnableFileService::removeInstallToolEnableFile();
        parent::tearDown();
    }

    /**
     * The scheduler task runs the providers on CLI without a request. The "_cli_" user has no session,
     * so no link carrying a request token can be generated there.
     */
    #[Test]
    public function getStatusWithoutRequestReportsPermanentlyEnabledInstallToolForCommandLineUser(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        $GLOBALS['BE_USER']->authenticate();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        $enableFile = EnableFileService::getBestLocationForInstallToolEnableFile();
        @mkdir(dirname($enableFile), 0777, true);
        file_put_contents($enableFile, 'KEEP_FILE');

        $status = new SecurityStatusReport($this->get(UriBuilder::class))->getStatus()['installToolProtection'];

        self::assertSame(ContextualFeedbackSeverity::WARNING, $status->getSeverity());
        self::assertStringContainsString($enableFile, $status->getMessage());
        self::assertStringNotContainsString('<a ', $status->getMessage());
    }
}
