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

namespace TYPO3\CMS\Core\Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LabelFileResolver;
use TYPO3\CMS\Core\Localization\TranslationDomainResolver;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class LabelFileResolverTest extends UnitTestCase
{
    private const string FORMER_FILE = 'EXT:beuser/Resources/Private/Language/locallang.xlf';
    private const string CURRENT_FILE = 'EXT:beuser/Resources/Private/Language/messages.xlf';

    private function createSubject(): LabelFileResolver
    {
        return new LabelFileResolver(self::createStub(PackageManager::class), new TranslationDomainResolver());
    }

    #[Test]
    #[IgnoreDeprecations]
    public function overridesRegisteredForFormerPathOfMovedFileAreApplied(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'] = [
            self::FORMER_FILE => ['EXT:my_extension/general.xlf'],
            'de' => [
                self::FORMER_FILE => ['EXT:my_extension/de.xlf'],
            ],
        ];
        $this->expectUserDeprecationMessageMatches('/locallang\.xlf" used as key in .*resourceOverrides.* has been moved to .*messages\.xlf/');

        $subject = $this->createSubject();
        self::assertSame(['EXT:my_extension/general.xlf'], $subject->getOverrideFilePaths(self::CURRENT_FILE, 'default'));
        self::assertSame(['EXT:my_extension/de.xlf'], $subject->getOverrideFilePaths(self::CURRENT_FILE, 'de'));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function overridesRegisteredForCurrentPathAndDomainAreLoadedAfterThoseOfFormerPath(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'] = [
            'beuser.messages' => ['EXT:my_extension/domain.xlf'],
            self::CURRENT_FILE => ['EXT:my_extension/current.xlf'],
            self::FORMER_FILE => ['EXT:my_extension/former.xlf'],
        ];

        self::assertSame(
            ['EXT:my_extension/former.xlf', 'EXT:my_extension/current.xlf', 'EXT:my_extension/domain.xlf'],
            $this->createSubject()->getOverrideFilePaths(self::CURRENT_FILE, 'default')
        );
    }
}
