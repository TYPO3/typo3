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

namespace TYPO3\CMS\Backend\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Configuration\SiteTcaConfiguration;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteTcaConfigurationTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    protected function tearDown(): void
    {
        unset($GLOBALS['SiteConfiguration']);
        parent::tearDown();
    }

    #[Test]
    public function configurationFilesCannotOverwriteVariablesOfTheLoader(): void
    {
        $packageManagerStub = self::createStub(PackageManager::class);
        $packageManagerStub->method('getActivePackages')->willReturn([
            $this->createPackage('overwriting'),
            $this->createPackage('regular'),
        ]);
        GeneralUtility::setSingletonInstance(PackageManager::class, $packageManagerStub);

        $tca = new SiteTcaConfiguration()->getTca();

        self::assertSame(['base', 'override'], array_keys($tca['site_scoped']['columns']));
    }

    private function createPackage(string $name): PackageInterface
    {
        $package = self::createStub(PackageInterface::class);
        $package->method('getPackagePath')->willReturn(__DIR__ . '/Fixtures/ScopedRequire/' . $name . '/');
        return $package;
    }
}
