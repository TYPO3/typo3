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

namespace TYPO3\CMS\Core\Tests\Unit\Utility;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\CommandUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
#[BackupGlobals(true)]
final class CommandUtilityTest extends UnitTestCase
{
    /**
     * Data provider for getConfiguredApps
     */
    public static function getConfiguredAppsDataProvider(): array
    {
        $defaultExpected = [
            'perl' => [
                'app' => 'perl',
                'path' => '/usr/bin/',
                'valid' => true,
            ],
            'unzip' => [
                'app' => 'unzip',
                'path' => '/usr/local/bin/',
                'valid' => true,
            ],
        ];
        return [
            'returns empty array for empty string' => [
                '',
                [],
            ],
            'separated by comma' => [
                'perl=/usr/bin/perl,unzip=/usr/local/bin/unzip',
                $defaultExpected,
            ],
            'separated by new line' => [
                'perl=/usr/bin/perl ' . LF . ' unzip=/usr/local/bin/unzip',
                $defaultExpected,
            ],
            'separated by new line with spaces' => [
                'perl = /usr/bin/perl ' . LF . ' unzip = /usr/local/bin/unzip',
                $defaultExpected,
            ],
            'separated by new line with spaces and empty rows' => [
                LF . 'perl = /usr/bin/perl ' . LF . LF . ' unzip = /usr/local/bin/unzip' . LF,
                $defaultExpected,
            ],
            'separated by char(10)' => [
                'perl=/usr/bin/perl\'.chr(10).\'unzip=/usr/local/bin/unzip',
                $defaultExpected,
            ],
            'separated by LF as string' => [
                'perl=/usr/bin/perl\' . LF . \'unzip=/usr/local/bin/unzip',
                $defaultExpected,
            ],
        ];
    }

    /**
     * @param array $globalsBinSetup
     * @param array $expected
     * @todo When specifying parameter types test bench errors occur
     */
    #[DataProvider('getConfiguredAppsDataProvider')]
    #[Test]
    public function getConfiguredApps($globalsBinSetup, $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['binSetup'] = $globalsBinSetup;
        $commandUtilityMock = $this->getAccessibleMock(CommandUtility::class, null);
        $result = $commandUtilityMock->_call('getConfiguredApps');
        self::assertSame($expected, $result);
    }

    /**
     * Data provider unQuoteFilenameUnquotesCorrectly
     */
    public static function unQuoteFilenameUnquotesCorrectlyDataProvider(): array
    {
        return [
            // Some theoretical tests first
            [
                '',
                [],
            ],
            [
                'aa bb "cc" "dd"',
                ['aa', 'bb', '"cc"', '"dd"'],
            ],
            [
                'aa bb "cc dd"',
                ['aa', 'bb', '"cc dd"'],
            ],
            [
                '\'aa bb\' "cc dd"',
                ['\'aa bb\'', '"cc dd"'],
            ],
            [
                '\'aa bb\' cc "dd"',
                ['\'aa bb\'', 'cc', '"dd"'],
            ],
            // Now test against some real world examples
            [
                '/opt/local/bin/gm.exe convert +profile \'*\' -geometry 170x136!  -negate "C:/Users/Someuser.Domain/Documents/Htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]" "C:/Users/Someuser.Domain/Documents/Htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                [
                    '/opt/local/bin/gm.exe',
                    'convert',
                    '+profile',
                    '\'*\'',
                    '-geometry',
                    '170x136!',
                    '-negate',
                    '"C:/Users/Someuser.Domain/Documents/Htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]"',
                    '"C:/Users/Someuser.Domain/Documents/Htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                ],
            ],
            [
                'C:/opt/local/bin/gm.exe convert +profile \'*\' -geometry 170x136!  -negate "C:/Program Files/Apache2/htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]" "C:/Program Files/Apache2/htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                [
                    'C:/opt/local/bin/gm.exe',
                    'convert',
                    '+profile',
                    '\'*\'',
                    '-geometry',
                    '170x136!',
                    '-negate',
                    '"C:/Program Files/Apache2/htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]"',
                    '"C:/Program Files/Apache2/htdocs/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                ],
            ],
            [
                '/usr/bin/gm convert +profile \'*\' -geometry 170x136!  -negate "/Shared Items/Data/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]" "/Shared Items/Data/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                [
                    '/usr/bin/gm',
                    'convert',
                    '+profile',
                    '\'*\'',
                    '-geometry',
                    '170x136!',
                    '-negate',
                    '"/Shared Items/Data/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]"',
                    '"/Shared Items/Data/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                ],
            ],
            [
                '/usr/bin/gm convert +profile \'*\' -geometry 170x136!  -negate "/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]" "/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                [
                    '/usr/bin/gm',
                    'convert',
                    '+profile',
                    '\'*\'',
                    '-geometry',
                    '170x136!',
                    '-negate',
                    '"/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]"',
                    '"/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif"',
                ],
            ],
            [
                '/usr/bin/gm convert +profile \'*\' -geometry 170x136!  -negate \'/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]\' \'/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif\'',
                [
                    '/usr/bin/gm',
                    'convert',
                    '+profile',
                    '\'*\'',
                    '-geometry',
                    '170x136!',
                    '-negate',
                    '\'/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif[0]\'',
                    '\'/Network/Servers/server01.internal/Projects/typo3temp/var/transient/61401f5c16c63d58e1d92e8a2449f2fe_maskNT.gif\'',
                ],
            ],
        ];
    }

    /**
     * Tests if the commands are exploded and unquoted correctly
     */
    #[DataProvider('unQuoteFilenameUnquotesCorrectlyDataProvider')]
    #[Test]
    public function unQuoteFilenameUnquotesCorrectly(string $source, array $expectedQuoted): void
    {
        $commandUtilityMock = $this->getAccessibleMock(CommandUtility::class, null);
        $actualQuoted = $commandUtilityMock->_call('unQuoteFilenames', $source);
        self::assertEquals($expectedQuoted, $actualQuoted);
    }

    /**
     * Test to ensure that, the error isn't happening
     * Error: Typed static property TYPO3\CMS\Core\Utility\CommandUtility::$paths must not be
     * accessed before initialization
     */
    #[Test]
    public function getCommandWithPhpReturnsPathToPhpExecutable(): void
    {
        $command = CommandUtility::getCommand('php');

        self::assertIsString($command);
        self::assertNotEmpty($command);
        self::assertStringContainsString('php', $command);
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    #[Test]
    public function getCommandReturnsPathOfCommandOnlyFoundByWhich(): void
    {
        // A directory on PATH, but not in the search paths of CommandUtility
        $directory = sys_get_temp_dir() . '/typo3-command-utility-' . bin2hex(random_bytes(4));
        $command = basename($directory);
        mkdir($directory);
        file_put_contents($directory . '/' . $command, "#!/bin/sh\nexit 0\n");
        chmod($directory . '/' . $command, 0755);
        $originalPath = (string)getenv('PATH');
        putenv('PATH=' . $directory . ':' . $originalPath);
        try {
            self::assertTrue(CommandUtility::checkCommand($command));
            self::assertSame($directory . '/' . $command, CommandUtility::getCommand($command));
            self::assertSame($directory . '/' . $command, CommandUtility::getCommand($command));
        } finally {
            putenv('PATH=' . $originalPath);
            unlink($directory . '/' . $command);
            rmdir($directory);
        }
    }

    public static function escapeShellArgumentKeepsAllBytesDataProvider(): array
    {
        return [
            'empty string' => ['', "''"],
            'plain ascii' => ['image.jpg', "'image.jpg'"],
            'path with spaces' => ['/var/www/file admin/a b.jpg', "'/var/www/file admin/a b.jpg'"],
            'single quote' => ["it's.jpg", "'it'\\''s.jpg'"],
            'shell metacharacters' => ['$(rm -rf /);`id`|&>"', "'$(rm -rf /);`id`|&>\"'"],
            'umlauts' => ['/var/www/fileadmin/äöü.txt', "'/var/www/fileadmin/äöü.txt'"],
            'leading multibyte character' => ['ätest.pdf', "'ätest.pdf'"],
            'mixed latin' => ['Ünïcödé', "'Ünïcödé'"],
            'japanese' => ['/a/日本語ファイル.pdf', "'/a/日本語ファイル.pdf'"],
            'invalid utf-8 byte' => ["a\xFFb", "'a\xFFb'"],
        ];
    }

    #[DataProvider('escapeShellArgumentKeepsAllBytesDataProvider')]
    #[RequiresOperatingSystem('Linux|Darwin')]
    #[Test]
    public function escapeShellArgumentKeepsAllBytesRegardlessOfLocale(string $input, string $expected): void
    {
        $currentLocale = (string)setlocale(LC_CTYPE, '0');
        setlocale(LC_CTYPE, 'C');
        try {
            self::assertSame($expected, CommandUtility::escapeShellArgument($input));
            self::assertSame([$expected, $expected], CommandUtility::escapeShellArguments([$input, $input]));
        } finally {
            setlocale(LC_CTYPE, $currentLocale);
        }
    }

    #[Test]
    public function escapeShellArgumentThrowsOnNullByte(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1791464840);
        CommandUtility::escapeShellArgument("a\0b");
    }
}
