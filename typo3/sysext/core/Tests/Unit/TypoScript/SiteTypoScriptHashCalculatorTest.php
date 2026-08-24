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

namespace TYPO3\CMS\Core\Tests\Unit\TypoScript;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\Entity\SiteTypoScript;
use TYPO3\CMS\Core\TypoScript\SiteTypoScriptHashCalculator;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteTypoScriptHashCalculatorTest extends UnitTestCase
{
    public static function changedSiteDataProvider(): array
    {
        $typoScript = new SiteTypoScript(constants: 'constants', setup: 'setup');
        return [
            'settings' => [self::createSite(['foo' => 'second'], $typoScript)],
            'constants' => [self::createSite(['foo' => 'first'], new SiteTypoScript(constants: 'changed', setup: 'setup'))],
            'setup' => [self::createSite(['foo' => 'first'], new SiteTypoScript(constants: 'constants', setup: 'changed'))],
            'no TypoScript' => [self::createSite(['foo' => 'first'], null)],
            'sets' => [self::createSite(['foo' => 'first'], $typoScript, ['vendor/set'])],
        ];
    }

    #[Test]
    #[DataProvider('changedSiteDataProvider')]
    public function hashChangesWithSite(Site $changedSite): void
    {
        $subject = new SiteTypoScriptHashCalculator();
        $site = self::createSite(['foo' => 'first'], new SiteTypoScript(constants: 'constants', setup: 'setup'));
        self::assertNotSame($subject->getHash($site), $subject->getHash($changedSite));
    }

    #[Test]
    public function hashIsStableForSameContent(): void
    {
        $subject = new SiteTypoScriptHashCalculator();
        self::assertSame(
            $subject->getHash(self::createSite(['foo' => 'first'], new SiteTypoScript(setup: 'setup'))),
            $subject->getHash(self::createSite(['foo' => 'first'], new SiteTypoScript(setup: 'setup')))
        );
    }

    #[Test]
    public function hashIsEmptyForNullSite(): void
    {
        self::assertSame('', (new SiteTypoScriptHashCalculator())->getHash(new NullSite()));
    }

    #[Test]
    public function hashCarriedBySiteIsNotCalculatedAgain(): void
    {
        $site = new Site('main', 1, ['base' => '/'], null, null, null, 'carriedHash');
        self::assertSame('carriedHash', (new SiteTypoScriptHashCalculator())->getHash($site));
    }

    private static function createSite(array $settings, ?SiteTypoScript $typoScript, array $sets = []): Site
    {
        return new Site('main', 1, ['base' => '/', 'dependencies' => $sets], SiteSettings::createFromSettingsTree($settings), $typoScript);
    }
}
