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

namespace TYPO3\CMS\Core\Tests\Unit\ExpressionLanguage;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\ExpressionLanguage\ProviderConfigurationLoader;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ProviderConfigurationLoaderTest extends UnitTestCase
{
    #[Test]
    public function configurationFilesCannotOverwriteVariablesOfTheLoader(): void
    {
        $packageManagerStub = self::createStub(PackageManager::class);
        $packageManagerStub->method('getActivePackages')->willReturn([
            $this->createPackage('overwriting'),
            $this->createPackage('regular'),
        ]);
        $cacheStub = self::createStub(PhpFrontend::class);
        $cacheStub->method('require')->willReturn(false);

        $subject = new ProviderConfigurationLoader($packageManagerStub, $cacheStub, 'aCacheIdentifier');

        self::assertSame(
            ['typoscript' => ['OverwritingProvider', 'RegularProvider']],
            $subject->getExpressionLanguageProviders()
        );
    }

    private function createPackage(string $name): PackageInterface
    {
        $package = self::createStub(PackageInterface::class);
        $package->method('getPackagePath')->willReturn(__DIR__ . '/Fixtures/ScopedRequire/' . $name . '/');
        return $package;
    }
}
