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

namespace TYPO3\CMS\Backend\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\Command\AbstractCommandTestCase;

final class DebugBackendModulesCommandTest extends AbstractCommandTestCase
{
    #[Test]
    public function interactiveModeRefusesCsvExport(): void
    {
        $result = $this->executeConsoleCommand('debug:backend:modules --interactive --csv-export');

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('--csv-export does not apply to --interactive', $result['stderr']);
    }

    #[Test]
    public function interactiveModeWithoutLowlevelNamesThePackage(): void
    {
        $result = $this->executeConsoleCommand('debug:backend:modules -i --core-only');

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('Interactive mode needs the package typo3/cms-lowlevel', $result['stderr']);
        self::assertSame('', $result['stdout']);
    }
}
