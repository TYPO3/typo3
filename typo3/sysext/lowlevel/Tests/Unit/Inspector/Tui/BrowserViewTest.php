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
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Lowlevel\Inspector\DataNormalizer;
use TYPO3\CMS\Lowlevel\Inspector\StyledText;
use TYPO3\CMS\Lowlevel\Inspector\TreeRenderer;
use TYPO3\CMS\Lowlevel\Inspector\Tui\BrowserState;
use TYPO3\CMS\Lowlevel\Inspector\Tui\BrowserView;
use TYPO3\CMS\Lowlevel\Inspector\Tui\Key;
use TYPO3\CMS\Lowlevel\Inspector\Tui\NormalizedTree;
use TYPO3\CMS\Lowlevel\Inspector\ValueFormatter;
use TYPO3\CMS\Lowlevel\Tests\Unit\Inspector\Tui\Fixtures\TestTree;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BrowserViewTest extends UnitTestCase
{
    private const string LIST_FOOTER = ' ↑↓ move  → in  ← out  / search  L labels  ? keys  q quit';
    private const string LIST_FOOTER_WITHOUT_LABELS = ' ↑↓ move  → in  ← out  / search  ? keys  q quit';

    private static function state(TestTree $tree, bool $labels = false, ?\Closure $translate = null): BrowserState
    {
        return new BrowserState(new NormalizedTree($tree, new DataNormalizer(), $translate ?? static fn(mixed $data): mixed => $data), $labels);
    }

    private function createState(): BrowserState
    {
        $providers = [
            new BrowsableEntry('alpha', 'Alpha provider', 'Core'),
            new BrowsableEntry('beta', 'Beta provider', 'Core'),
            new BrowsableEntry('gamma', 'Gamma provider', 'Other'),
        ];
        $data = [
            'ctrl' => ['title' => 'Content', 'label' => 'header'],
            'columns' => ['header' => ['label' => 'Header']],
            'list' => ['a', 'b'],
            'text' => "one\ntwo\nthree\e[31m",
        ];
        $load = static fn(string $identifier): array => $identifier === 'gamma'
            ? throw new \RuntimeException('it requires a web request', 1794300002)
            : $data;
        return self::state(new TestTree('Providers', $providers, $load), false);
    }

    /**
     * @return list<string>
     */
    private function render(BrowserState $state, int $width, int $height): array
    {
        $view = new BrowserView(new TreeRenderer(new ValueFormatter()), new ValueFormatter());
        $state->setViewport($view->listRows($width, $height), $view->valueRows($height), $view->valueLineCount($state, $width));
        return array_map(static fn(StyledText $line): string => $line->plain(), $view->render($state, $width, $height));
    }

    #[Test]
    public function providerListShowsGroupsAndTheSelectedProvider(): void
    {
        self::assertSame(
            [
                ' Providers' . str_repeat(' ', 68) . '3 ',
                str_repeat('─', 14) . '┬' . str_repeat('─', 65),
                ' Core         │ Alpha provider',
                '> alpha       │ ctrl = {"title":"Content","label":"header"}',
                '  beta        │ columns header label = "Header"',
                ' Other        │ list = ["a","b"]',
                '  gamma       │ text = "one\\ntwo\\nthree\\u001b[31m"',
                '              │ ',
                str_repeat('─', 14) . '┴' . str_repeat('─', 65),
                self::LIST_FOOTER,
            ],
            $this->render($this->createState(), 80, 10)
        );
    }

    #[Test]
    public function failingProviderShowsItsErrorInThePane(): void
    {
        $state = $this->createState();
        $state->handle('G');
        $lines = $this->render($state, 80, 10);
        self::assertSame(' Core         │ Gamma provider', $lines[2]);
        self::assertSame('  alpha       │ it requires a web request', $lines[3]);
    }

    #[Test]
    public function controlCharactersInLabelsAndErrorsAreShownAsEscapes(): void
    {
        $providers = [
            new BrowsableEntry('alpha', "Alpha\e[2J", "Core\e[31m"),
            new BrowsableEntry('beta', 'Beta', "Core\e[31m"),
        ];
        $load = static fn(string $identifier): array => $identifier === 'beta'
            ? throw new \RuntimeException("x\e[2J", 1794300003)
            : ['a' => 1];
        $state = self::state(new TestTree('Providers', $providers, $load), false);
        $screen = implode("\n", $this->render($state, 80, 10));
        $state->handle('j');
        $screen .= implode("\n", $this->render($state, 80, 10));
        self::assertStringNotContainsString("\e", $screen);
        self::assertStringContainsString(' Core\u001b[31m', $screen);
        self::assertStringContainsString('Alpha\u001b[2J', $screen);
        self::assertStringContainsString('│ x\u001b[2J', $screen);
    }

    #[Test]
    public function levelShowsTheSelectedBranchAsTree(): void
    {
        $state = $this->createState();
        $state->open(['alpha']);
        $lines = $this->render($state, 80, 10);
        self::assertSame(' alpha' . str_repeat(' ', 72) . '4 ', $lines[0]);
        self::assertSame('> ctrl        │ title = "Content"', $lines[2]);
        self::assertSame('  columns     │ label = "header"', $lines[3]);
    }

    #[Test]
    public function narrowTerminalStacksThePaneAndCutsItWithACount(): void
    {
        $state = $this->createState();
        $state->open(['alpha', 'text']);
        self::assertSame(
            [
                ' alpha' . str_repeat(' ', 52) . '4 ',
                str_repeat('─', 60),
                '  columns' . str_repeat(' ', 51),
                '  list' . str_repeat(' ', 54),
                '> text' . str_repeat(' ', 54),
                str_repeat('─', 60),
                ' one',
                ' … 2 more lines, → to open',
                str_repeat('─', 60),
                self::LIST_FOOTER,
            ],
            $this->render($state, 60, 10)
        );
    }

    #[Test]
    public function valueViewShowsLinesWithControlCharactersEscaped(): void
    {
        $state = $this->createState();
        $state->open(['alpha', 'text']);
        $state->handle(Key::Enter);
        $lines = $this->render($state, 60, 10);
        self::assertSame(' alpha › text' . str_repeat(' ', 39) . '3 lines ', $lines[0]);
        self::assertSame([' one', ' two', ' three\u001b[31m', '', '', ''], array_slice($lines, 2, 6));
    }

    #[Test]
    public function helpShowsQuitAndSuspendAtTheMinimumHeight(): void
    {
        $state = $this->createState();
        $state->handle('?');
        $lines = $this->render($state, BrowserView::MIN_WIDTH, BrowserView::MIN_HEIGHT);
        self::assertStringContainsString('quit and print', implode("\n", $lines));
        self::assertStringContainsString('Ctrl-Z', implode("\n", $lines));
        self::assertLessThanOrEqual(BrowserView::MIN_WIDTH, max(array_map(mb_strwidth(...), $lines)));
    }

    #[Test]
    public function tooSmallTerminalShowsAMessage(): void
    {
        self::assertSame(['Terminal too small'], $this->render($this->createState(), 39, 10));
    }

    #[Test]
    public function bidiControlsInLabelsAndValuesAreShownAsEscapes(): void
    {
        $tree = new TestTree('Providers', [new BrowsableEntry('alpha', "Alpha\u{202E}lahpla")], static fn(): array => ['text' => "a\u{202E}b\tc"]);
        $state = self::state($tree, false);
        $screen = implode("\n", $this->render($state, 80, 10));
        $state->open(['alpha', 'text']);
        $state->handle(Key::Enter);
        $screen .= implode("\n", $this->render($state, 80, 10));
        self::assertStringNotContainsString("\u{202E}", $screen);
        self::assertStringContainsString('Alpha\u202elahpla', $screen);
        self::assertStringContainsString(' a\u202eb    c', $screen);
    }

    #[Test]
    public function messageInTheFooterShowsControlCharactersAsEscapes(): void
    {
        $tree = new TestTree('Providers', [new BrowsableEntry('alpha')], static fn(): array => throw new \RuntimeException("x\e[2J", 1795264316));
        $state = self::state($tree, false);
        $state->handle(Key::Enter);
        $lines = $this->render($state, 80, 10);
        self::assertSame(' x\u001b[2J', end($lines));
    }

    #[Test]
    public function treeWithoutLabelsHidesTheLabelKey(): void
    {
        $tree = new TestTree('Sites', [new BrowsableEntry('main')], static fn(): array => ['base' => '/'], false);
        $state = self::state($tree, false);
        $lines = $this->render($state, 80, 10);
        self::assertSame(' Sites' . str_repeat(' ', 72) . '1 ', $lines[0]);
        self::assertSame('> main        │ base = "/"', $lines[2]);
        self::assertSame(self::LIST_FOOTER_WITHOUT_LABELS, $lines[9]);
        $state->handle('?');
        self::assertStringNotContainsString('labels', implode("\n", $this->render($state, 80, 20)));
    }
}
