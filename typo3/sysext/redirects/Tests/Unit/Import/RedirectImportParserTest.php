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

namespace TYPO3\CMS\Redirects\Tests\Unit\Import;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Redirects\Import\RedirectImportParser;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RedirectImportParserTest extends UnitTestCase
{
    private RedirectImportParser $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new RedirectImportParser();
    }

    #[Test]
    public function emptyInputResultsInNoItems(): void
    {
        self::assertSame([], $this->subject->parse("  \n \n"));
    }

    #[Test]
    public function sourceAndTargetAreTakenFromTheFirstTwoColumns(): void
    {
        $items = $this->subject->parse('/old;https://example.com/new');

        self::assertCount(1, $items);
        self::assertSame('/old', $items[0]->getSource());
        self::assertSame('https://example.com/new', $items[0]->getTarget());
    }

    #[Test]
    public function surplusColumnsAreIgnored(): void
    {
        $items = $this->subject->parse('/old;https://example.com/new;301;1');

        self::assertCount(1, $items);
        self::assertSame('https://example.com/new', $items[0]->getTarget());
    }

    #[Test]
    public function tabIsAcceptedWhenThereIsNoSemicolonAtAll(): void
    {
        $items = $this->subject->parse("/old\t/new");

        self::assertSame('/old', $items[0]->getSource());
        self::assertSame('/new', $items[0]->getTarget());
    }

    #[Test]
    public function semicolonWinsOverAnEmbeddedTab(): void
    {
        $items = $this->subject->parse("/old;/new\twith-tab");

        self::assertSame('/old', $items[0]->getSource());
        self::assertSame("/new\twith-tab", $items[0]->getTarget());
    }

    #[Test]
    public function lineNumbersFollowTheInputEvenWhenLinesAreSkipped(): void
    {
        $input = "/a;/1\n\n/b;/2\n\n\n/c;/3";

        $items = $this->subject->parse($input);

        self::assertSame([1, 3, 6], array_map(static fn($item): int => $item->getLine(), $items));
    }

    #[Test]
    public function headerRowIsSkipped(): void
    {
        $items = $this->subject->parse("source;target\n/old;/new");

        self::assertCount(1, $items);
        self::assertSame('/old', $items[0]->getSource());
        self::assertSame(2, $items[0]->getLine());
    }

    #[Test]
    public function headerRowIsOnlySkippedInTheFirstLine(): void
    {
        $items = $this->subject->parse("/old;/new\nsource;target");

        self::assertCount(2, $items);
    }

    #[Test]
    public function windowsAndMacLineEndingsAreHandled(): void
    {
        $items = $this->subject->parse("/a;/1\r\n/b;/2\r/c;/3");

        self::assertCount(3, $items);
        self::assertSame('/2', $items[1]->getTarget());
    }

    #[Test]
    public function byteOrderMarkIsStripped(): void
    {
        $items = $this->subject->parse("\xEF\xBB\xBF/old;/new");

        self::assertSame('/old', $items[0]->getSource());
    }

    #[Test]
    public function enclosedValuesKeepTheDelimiter(): void
    {
        $items = $this->subject->parse('"/old;with;semicolons";/new');

        self::assertSame('/old;with;semicolons', $items[0]->getSource());
    }

    #[Test]
    public function valuesAreTrimmed(): void
    {
        $items = $this->subject->parse('  /old  ;  /new  ');

        self::assertSame('/old', $items[0]->getSource());
        self::assertSame('/new', $items[0]->getTarget());
    }

    #[Test]
    public function lineWithSourceOnlyIsKeptSoItCanBeReported(): void
    {
        $items = $this->subject->parse('/old');

        self::assertCount(1, $items);
        self::assertSame('', $items[0]->getTarget());
    }

    #[Test]
    public function numberOfLinesIsNotLimited(): void
    {
        $input = implode("\n", array_map(
            static fn(int $i): string => '/old-' . $i . ';/new-' . $i,
            range(1, 2500)
        ));

        $items = $this->subject->parse($input);

        self::assertCount(2500, $items);
        self::assertSame(2500, $items[2499]->getLine());
    }
}
