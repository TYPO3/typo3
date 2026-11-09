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

namespace TYPO3\CMS\Lowlevel\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\Command\AbstractCommandTestCase;

final class CliCommandTest extends AbstractCommandTestCase
{
    protected array $coreExtensionsToLoad = [
        'lowlevel',
    ];

    public static function commandTestDataProvider(): array
    {
        return [
            ['command' => 'cleanup:localprocessedfiles %s', 'args' => ['-v'], 'expectedExitCode' => 0],
            ['command' => 'cleanup:flexforms', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'cleanup:deletedrecords', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'cleanup:orphanrecords', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'cleanup:missingfiles', 'args' => ['-n'], 'expectedExitCode' => 0],
            ['command' => 'syslog:list', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'list', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'lowlevel:inspect', 'args' => [], 'expectedExitCode' => 0],
            ['command' => 'lowlevel:inspect %s', 'args' => ['beUserUc'], 'expectedExitCode' => 0],
            ['command' => 'lowlevel:inspect %s', 'args' => ['toolbaritems'], 'expectedExitCode' => 0],
            ['command' => 'lowlevel:inspect %s %s', 'args' => ['tca', '--flat'], 'expectedExitCode' => 0],
            ['command' => 'lowlevel:inspect %s', 'args' => ['--interactive'], 'expectedExitCode' => 2],
            ['command' => 'lowlevel:inspect %s %s', 'args' => ['-i', '-n'], 'expectedExitCode' => 2],
        ];
    }

    #[DataProvider('commandTestDataProvider')]
    #[Test]
    public function cliCommand(string $command, array $args, int $expectedExitCode): void
    {
        $result = $this->executeConsoleCommand($command, ...$args);

        self::assertSame($expectedExitCode, $result['status'], json_encode($result, JSON_PRETTY_PRINT));
    }
}
