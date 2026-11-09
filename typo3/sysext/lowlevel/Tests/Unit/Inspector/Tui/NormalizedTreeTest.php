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

namespace TYPO3\CMS\Lowlevel\Tests\Unit\Inspector\Tui;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;
use TYPO3\CMS\Lowlevel\Inspector\DataNormalizer;
use TYPO3\CMS\Lowlevel\Inspector\ResolvedLabel;
use TYPO3\CMS\Lowlevel\Inspector\Tui\NormalizedTree;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class NormalizedTreeTest extends UnitTestCase
{
    #[Test]
    public function objectsOfTheCommandBecomeArraysOnce(): void
    {
        $module = new \stdClass();
        $module->identifier = 'web_layout';
        $tree = new NormalizedTree(
            new ArrayTree('Backend routes', ['web_layout' => ['options' => ['module' => $module]]]),
            new DataNormalizer(),
            static fn(mixed $data): mixed => $data
        );
        $first = $tree->load('web_layout');
        self::assertSame(['options' => ['module' => ['identifier' => 'web_layout']]], $first);
        $module->identifier = 'changed';
        self::assertSame($first, $tree->load('web_layout'));
    }

    #[Test]
    public function translatedLabelsAreKeptBesideTheRawData(): void
    {
        $calls = 0;
        $tree = new NormalizedTree(
            new ArrayTree('Backend modules', ['web_layout' => ['title' => 'backend.modules.layout:title']], supportsLabels: true),
            new DataNormalizer(),
            static function (mixed $data) use (&$calls): mixed {
                $calls++;
                return ['title' => new ResolvedLabel('Page', $data['title'])];
            }
        );
        self::assertTrue($tree->supportsLabels());
        self::assertSame(['title' => 'backend.modules.layout:title'], $tree->load('web_layout'));
        self::assertSame('Page', $tree->loadTranslated('web_layout')['title']->text);
        $tree->loadTranslated('web_layout');
        self::assertSame(1, $calls);
        self::assertSame(['title' => 'backend.modules.layout:title'], $tree->load('web_layout'));
    }
}
