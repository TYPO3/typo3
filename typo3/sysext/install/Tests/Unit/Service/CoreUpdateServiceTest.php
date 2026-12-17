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

namespace TYPO3\CMS\Install\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Install\CoreVersion\CoreRelease;
use TYPO3\CMS\Install\Service\CoreUpdateService;
use TYPO3\CMS\Install\Service\CoreVersionService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CoreUpdateServiceTest extends UnitTestCase
{
    protected bool $backupEnvironment = true;

    #[Test]
    public function getMessagesReturnsPreviouslySetMessage(): void
    {
        $instance = $this->getAccessibleMock(CoreUpdateService::class, null, [], '', false);
        $aMessage = new FlashMessageQueue('install');
        $instance->_set('messages', $aMessage);
        self::assertSame($aMessage, $instance->getMessages());
    }

    #[Test]
    public function isCoreUpdateEnabledReturnsTrueForEnvironmentVariableNotSet(): void
    {
        if (defined('TYPO3_COMPOSER_MODE') && TYPO3_COMPOSER_MODE) {
            self::markTestSkipped('This test is only available in Non-Composer mode.');
        }
        $instance = $this->getAccessibleMock(CoreUpdateService::class, null, [], '', false);
        putenv('TYPO3_DISABLE_CORE_UPDATER');
        putenv('REDIRECT_TYPO3_DISABLE_CORE_UPDATER');
        self::assertTrue($instance->isCoreUpdateEnabled());
    }

    #[Test]
    public function isCoreUpdateEnabledReturnsFalseFor_TYPO3_DISABLE_CORE_UPDATER_EnvironmentVariableSet(): void
    {
        $instance = $this->getAccessibleMock(CoreUpdateService::class, null, [], '', false);
        putenv('TYPO3_DISABLE_CORE_UPDATER=1');
        putenv('REDIRECT_TYPO3_DISABLE_CORE_UPDATER');
        self::assertFalse($instance->isCoreUpdateEnabled());
    }

    #[Test]
    public function isCoreUpdateEnabledReturnsFalseFor_REDIRECT_TYPO3_DISABLE_CORE_UPDATER_EnvironmentVariableSet(): void
    {
        $instance = $this->getAccessibleMock(CoreUpdateService::class, null, [], '', false);
        putenv('TYPO3_DISABLE_CORE_UPDATER');
        putenv('REDIRECT_TYPO3_DISABLE_CORE_UPDATER=1');
        self::assertFalse($instance->isCoreUpdateEnabled());
    }

    #[Test]
    public function activateVersionCreatesWorkingRelativeSymlinkIfPublicPathContainsSymlink(): void
    {
        $basePath = Environment::getVarPath() . '/tests/' . StringUtility::getUniqueId('core-update-');
        $this->testFilesToDelete[] = $basePath;
        GeneralUtility::mkdir_deep($basePath . '/customer/htdocs');
        GeneralUtility::mkdir_deep($basePath . '/customer/typo3_src-1.0.0');
        GeneralUtility::mkdir_deep($basePath . '/customer/typo3_src-1.0.1');
        $basePath = realpath($basePath);
        symlink($basePath, $basePath . '/softlink');
        $publicPath = $basePath . '/softlink/customer/htdocs';
        symlink('../typo3_src-1.0.0', $publicPath . '/typo3_src');
        Environment::initialize(
            Environment::getContext(),
            Environment::isCli(),
            false,
            $publicPath,
            $publicPath,
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );

        $subject = new CoreUpdateService(new CoreVersionService());
        $result = $subject->activateVersion(new CoreRelease('1.0.1', new \DateTimeImmutable(), 'regular', ''));

        self::assertTrue($result);
        self::assertSame('../typo3_src-1.0.1', readlink($publicPath . '/typo3_src'));
        self::assertSame($basePath . '/customer/typo3_src-1.0.1', realpath($publicPath . '/typo3_src'));
    }
}
