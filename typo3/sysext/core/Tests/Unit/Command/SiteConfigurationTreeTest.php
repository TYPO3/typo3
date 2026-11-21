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

namespace TYPO3\CMS\Core\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Command\SiteConfigurationTree;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteConfigurationTreeTest extends UnitTestCase
{
    /**
     * @return array<string, Site>
     */
    private static function sites(): array
    {
        $languages = [
            ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
            ['languageId' => 1, 'title' => 'Deutsch', 'base' => '/de/', 'locale' => 'de_DE.UTF-8'],
        ];
        return [
            'main' => new Site('main', 1, ['base' => 'https://example.com/', 'languages' => $languages]),
            'blog' => new Site('blog', 2, ['base' => 'https://blog.example.com/', 'languages' => [$languages[0]]]),
        ];
    }

    #[Test]
    public function sitesAreEntriesWithTheirBaseAsLabel(): void
    {
        $tree = new SiteConfigurationTree()->create(self::sites());
        self::assertSame('Sites', $tree->getTitle());
        self::assertEquals(
            [new BrowsableEntry('main', 'https://example.com/'), new BrowsableEntry('blog', 'https://blog.example.com/')],
            $tree->getEntries()
        );
        self::assertSame('https://example.com/', $tree->load('main')['base']);
        self::assertFalse($tree->supportsLabels());
    }

    #[Test]
    public function selectionIsPrintedAsYaml(): void
    {
        $subject = new SiteConfigurationTree();
        $tree = $subject->create(self::sites());
        self::assertSame("languageId: 1\ntitle: Deutsch\nbase: /de/\nlocale: de_DE.UTF-8", $subject->dump($tree, ['main', 'languages', 1]));
        self::assertSame('Deutsch', $subject->dump($tree, ['main', 'languages', 1, 'title']));
        $blog = $subject->dump($tree, ['blog']);
        self::assertStringStartsWith('base: ', $blog);
        self::assertStringContainsString('https://blog.example.com/', $blog);
    }
}
