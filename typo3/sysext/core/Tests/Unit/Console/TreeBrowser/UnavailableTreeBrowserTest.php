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

namespace TYPO3\CMS\Core\Tests\Unit\Console\TreeBrowser;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;
use TYPO3\CMS\Core\Console\TreeBrowser\UnavailableTreeBrowser;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UnavailableTreeBrowserTest extends UnitTestCase
{
    #[Test]
    public function problemNamesThePackageThatBrowses(): void
    {
        self::assertSame(
            'Interactive mode needs the package typo3/cms-lowlevel. Leave it out for the table.',
            new UnavailableTreeBrowser()->problem(new ArrayInput([]), new BufferedOutput(), 'Leave it out for the table.')
        );
    }

    #[Test]
    public function runRefusesToStart(): void
    {
        $this->expectExceptionCode(1795497901);
        new UnavailableTreeBrowser()->run(new ArrayTree('Sites', []), new ArrayInput([]), new BufferedOutput());
    }
}
