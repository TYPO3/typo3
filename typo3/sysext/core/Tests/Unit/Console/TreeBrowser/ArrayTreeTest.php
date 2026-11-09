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
use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ArrayTreeTest extends UnitTestCase
{
    #[Test]
    public function entriesFollowTheKeysWithTheirLabelsAndGroups(): void
    {
        $tree = new ArrayTree(
            'Backend routes',
            ['web_layout' => ['path' => '/module/web/layout'], 'about' => ['path' => '/about'], 7 => 'seven'],
            ['web_layout' => 'ANY /module/web/layout'],
            ['web_layout' => 'Module', 'about' => 'Route'],
        );
        self::assertSame('Backend routes', $tree->getTitle());
        self::assertEquals(
            [
                new BrowsableEntry('web_layout', 'ANY /module/web/layout', 'Module'),
                new BrowsableEntry('about', '', 'Route'),
                new BrowsableEntry('7'),
            ],
            $tree->getEntries()
        );
        self::assertSame(['path' => '/about'], $tree->load('about'));
        self::assertSame('seven', $tree->load('7'));
    }

    #[Test]
    public function treeSupportsLabelsWhenTheCommandSaysSo(): void
    {
        self::assertTrue(new ArrayTree('Modules', ['web' => ['title' => 'core.modules:web']], supportsLabels: true)->supportsLabels());
    }

    #[Test]
    public function treeSupportsNoLabelsByDefault(): void
    {
        $tree = new ArrayTree('Sites', ['main' => ['base' => '/']]);
        self::assertFalse($tree->supportsLabels());
        self::assertSame(['base' => '/'], $tree->load('main'));
    }

    #[Test]
    public function unknownEntryCannotBeLoaded(): void
    {
        $this->expectExceptionCode(1795264317);
        new ArrayTree('Sites', ['main' => []])->load('blog');
    }
}
