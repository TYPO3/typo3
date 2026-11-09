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

namespace TYPO3\CMS\Lowlevel\Inspector\Tui;

use Symfony\Component\Console\Helper\Helper;
use TYPO3\CMS\Lowlevel\Inspector\ResolvedLabel;
use TYPO3\CMS\Lowlevel\Inspector\StyledText;
use TYPO3\CMS\Lowlevel\Inspector\TreeRenderer;
use TYPO3\CMS\Lowlevel\Inspector\ValueFormatter;

/**
 * Turns the browser state into the lines of one screen.
 *
 * A screen has a header, a separator, the body, a separator and a footer. The body
 * holds the list of the current level and a pane with the selected entry, side by
 * side from 80 columns on and stacked below.
 *
 * @internal
 */
final readonly class BrowserView
{
    public const int MIN_WIDTH = 40;
    public const int MIN_HEIGHT = 10;
    private const int SIDE_BY_SIDE_WIDTH = 80;
    private const int CHROME_ROWS = 4;
    private const array HELP = [
        ['↑ ↓  k j', 'move'],
        ['→ Enter  l', 'in, or open a single value'],
        ['← ⌫  h', 'out'],
        ['q', 'quit and print the selection'],
        ['Ctrl-Z', 'suspend, fg resumes'],
        ['PgUp PgDn  Space b', 'page'],
        ['Home End  g G', 'first / last'],
        ['/', 'search keys and values below this level'],
        ['n N', 'next / previous hit'],
        ['Esc', 'end the search, close a value or this help'],
        ['L', 'raw or translated labels'],
        ['?', 'this help'],
    ];

    public function __construct(
        private TreeRenderer $treeRenderer,
        private ValueFormatter $formatter,
    ) {}

    public function listRows(int $width, int $height): int
    {
        $body = $height - self::CHROME_ROWS;
        return $width >= self::SIDE_BY_SIDE_WIDTH ? $body : intdiv($body, 2);
    }

    public function valueRows(int $height): int
    {
        return $height - self::CHROME_ROWS;
    }

    /**
     * Number of lines of the selected single value in the full-screen value view.
     */
    public function valueLineCount(BrowserState $state, int $width): int
    {
        return $state->mode() === BrowserMode::Value ? count($this->valueLines($state->selectedValue(), $width - 1)) : 0;
    }

    /**
     * @return list<StyledText>
     */
    public function render(BrowserState $state, int $width, int $height): array
    {
        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT) {
            return [new StyledText()->append('Terminal too small', StyledText::STYLE_MESSAGE)];
        }
        [$body, $footer] = match ($state->mode()) {
            BrowserMode::Help => [$this->helpBody($state, $width, $height), $this->footer('any key closes  q quit', $width)],
            BrowserMode::Value => [$this->valueBody($state, $width, $height), $this->footer('↑↓ scroll  ← back' . $this->labelsHint($state) . '  ? keys  q quit', $width)],
            default => [$this->listBody($state, $width, $height), $this->listFooter($state, $width)],
        };
        $sideBySide = $width >= self::SIDE_BY_SIDE_WIDTH && in_array($state->mode(), [BrowserMode::List, BrowserMode::SearchInput], true);
        $split = $sideBySide ? $this->listWidth($state, $width) : null;
        return [
            $this->header($state, $width),
            $this->separator($width, $split, '┬'),
            ...$body,
            $this->separator($width, $split, '┴'),
            $footer,
        ];
    }

    private function header(BrowserState $state, int $width): StyledText
    {
        $info = match (true) {
            $state->mode() === BrowserMode::Help => '',
            $state->mode() === BrowserMode::Value => sprintf('%d lines', $this->valueLineCount($state, $width)),
            $state->searchTerm() !== '' => sprintf('/%s  %d of %d', $state->searchTerm(), $state->hit() + 1, $state->hitCount()),
            default => (string)count($state->entries()),
        };
        if ($state->labels()) {
            $info .= '  labels';
        }
        $info = new StyledText()->append($info . ' ', StyledText::STYLE_DIM);
        if ($info->width() > intdiv($width, 2)) {
            $info = $info->truncate(intdiv($width, 2));
        }
        $title = new StyledText()->append(' ')->concat($this->title($state));
        $available = $width - $info->width() - 1;
        if ($title->width() > $available) {
            $title = $title->truncate($available);
        }
        return $title->append(str_repeat(' ', max(0, $width - $title->width() - $info->width())))->concat($info);
    }

    private function title(BrowserState $state): StyledText
    {
        if ($state->mode() === BrowserMode::Help) {
            return new StyledText()->append('Keys', StyledText::STYLE_HEADING);
        }
        $path = $state->path();
        if ($state->mode() === BrowserMode::Value) {
            $path[] = $state->selectedKey();
        }
        if ($path === []) {
            return new StyledText()->append($this->printable($state->title()), StyledText::STYLE_HEADING);
        }
        $title = new StyledText();
        foreach ($path as $index => $key) {
            if ($index > 0) {
                $title = $title->append(' › ', StyledText::STYLE_DIM);
            }
            $title = $title->append($this->formatter->quote($key ?? ''), StyledText::STYLE_KEY);
        }
        return $title;
    }

    private function separator(int $width, ?int $split, string $junction): StyledText
    {
        $line = $split === null ? str_repeat('─', $width) : str_repeat('─', $split) . $junction . str_repeat('─', $width - $split - 1);
        return new StyledText()->append($line, StyledText::STYLE_DIM);
    }

    /**
     * @return list<StyledText>
     */
    private function listBody(BrowserState $state, int $width, int $height): array
    {
        $rows = $this->valueRows($height);
        $listRows = $this->listRows($width, $height);
        if ($width >= self::SIDE_BY_SIDE_WIDTH) {
            $listWidth = $this->listWidth($state, $width);
            $list = $this->listLines($state, $listWidth, $listRows);
            $pane = $this->paneLines($state, $width - $listWidth - 2, $rows);
            $body = [];
            for ($row = 0; $row < $rows; $row++) {
                $body[] = $list[$row]
                    ->append('│', StyledText::STYLE_DIM)
                    ->append(' ')
                    ->concat($pane[$row] ?? new StyledText());
            }
            return $body;
        }
        $paneRows = $rows - $listRows - 1;
        $pane = array_map(
            static fn(StyledText $line): StyledText => new StyledText()->append(' ')->concat($line),
            $this->paneLines($state, $width - 1, $paneRows)
        );
        return [
            ...$this->listLines($state, $width, $listRows),
            $this->separator($width, null, ''),
            ...$pane,
            ...array_fill(0, $paneRows - count($pane), new StyledText()),
        ];
    }

    private function listWidth(BrowserState $state, int $width): int
    {
        $widest = 0;
        foreach ($state->rows() as $row) {
            $widest = max($widest, Helper::width($this->rowLabel($row)));
        }
        return max(14, min($widest + 3, intdiv($width, 3)));
    }

    /**
     * @return list<StyledText>
     */
    private function listLines(BrowserState $state, int $width, int $count): array
    {
        $lines = [];
        $rows = $state->rows();
        if ($rows === []) {
            $lines[] = $this->cell(new StyledText()->append('  (empty)', StyledText::STYLE_DIM), $width);
        }
        foreach (array_slice($rows, $state->offset(), $count) as $row) {
            if ($row['index'] === null) {
                $lines[] = $this->cell(new StyledText()->append($this->rowLabel($row), StyledText::STYLE_HEADING), $width);
            } elseif ($row['index'] === $state->selected()) {
                $lines[] = $this->cell(new StyledText()->append('> ' . $this->rowLabel($row), StyledText::STYLE_SELECTED), $width);
            } else {
                $lines[] = $this->cell(new StyledText()->append('  ')->append($this->rowLabel($row), StyledText::STYLE_KEY), $width);
            }
        }
        return [...$lines, ...array_fill(0, max(0, $count - count($lines)), $this->cell(new StyledText(), $width))];
    }

    /**
     * @param array{label: string|int, index: ?int} $row
     */
    private function rowLabel(array $row): string
    {
        return $row['index'] === null ? ' ' . $this->printable((string)$row['label']) : $this->formatter->quote($row['label']);
    }

    /**
     * Cuts or pads the text to exactly the given width.
     */
    private function cell(StyledText $text, int $width): StyledText
    {
        if ($text->width() > $width) {
            $text = $text->truncate($width);
        }
        $padding = str_repeat(' ', max(0, $width - $text->width()));
        $lastStyle = $text->segments === [] ? null : $text->segments[array_key_last($text->segments)][1];
        if ($lastStyle === StyledText::STYLE_SELECTED) {
            return $text->append($padding, StyledText::STYLE_SELECTED);
        }
        return $text->append($padding);
    }

    /**
     * The selected entry: a tree preview for a branch, the wrapped value for a
     * single value. On the top level below the label of the entry, or why it
     * cannot be shown.
     *
     * @return list<StyledText>
     */
    private function paneLines(BrowserState $state, int $width, int $rows): array
    {
        if ($state->entries() === []) {
            return [];
        }
        $lines = [];
        if ($state->isTopLevel()) {
            $label = $state->selectedEntryLabel();
            if ($label !== '') {
                $lines[] = new StyledText()->append($this->printable($label), StyledText::STYLE_HEADING);
            }
            $error = $state->selectedError();
            if ($error !== null) {
                return array_slice([...$lines, ...$this->wrap($this->printable($error), $width, StyledText::STYLE_MESSAGE)], 0, $rows);
            }
        }
        $value = $state->selectedValue();
        $lines = [
            ...$lines,
            ...($this->formatter->isLeaf($value)
                ? $this->valueLines($value, $width)
                : $this->treeRenderer->renderPreview($value, $width, $rows - count($lines))),
        ];
        return $this->fit($lines, $width, $rows);
    }

    /**
     * Keeps at most $rows lines, the last one saying how many more there are.
     *
     * @param list<StyledText> $lines
     * @return list<StyledText>
     */
    private function fit(array $lines, int $width, int $rows): array
    {
        if (count($lines) > $rows) {
            $more = count($lines) - $rows + 1;
            $lines = [
                ...array_slice($lines, 0, $rows - 1),
                new StyledText()->append(sprintf('… %d more %s, → to open', $more, $more === 1 ? 'line' : 'lines'), StyledText::STYLE_DIM),
            ];
        }
        return array_map(
            static fn(StyledText $line): StyledText => $line->width() > $width ? $line->truncate($width) : $line,
            $lines
        );
    }

    /**
     * A single value wrapped to the width. Strings show their own line breaks,
     * a resolved label ends with its reference.
     *
     * @return list<StyledText>
     */
    private function valueLines(mixed $value, int $width): array
    {
        $string = $value instanceof ResolvedLabel ? $value->text : $value;
        if (!is_string($string) || $string === '') {
            $formatted = $this->formatter->value($value);
            $lines = $this->wrap($formatted->plain(), $width, $formatted->segments[0][1] ?? null);
        } else {
            $lines = [];
            foreach (explode("\n", $string) as $line) {
                $lines = [...$lines, ...$this->wrap($this->printable($line), $width, StyledText::STYLE_STRING)];
            }
        }
        if ($value instanceof ResolvedLabel) {
            $lines = [...$lines, ...$this->wrap('# ' . $value->reference, $width, StyledText::STYLE_DIM)];
        }
        return $lines;
    }

    /**
     * Shows tabs as spaces and other unsafe characters as escapes, as the tree does,
     * so that the data cannot send commands to the terminal or reorder the text.
     */
    private function printable(string $text): string
    {
        return $this->formatter->escapeUnsafeCharacters(str_replace("\t", '    ', $text));
    }

    /**
     * @return list<StyledText>
     */
    private function wrap(string $text, int $width, ?string $style): array
    {
        $lines = [];
        $line = '';
        $lineWidth = 0;
        foreach (mb_str_split($text) as $character) {
            $characterWidth = Helper::width($character);
            if ($lineWidth + $characterWidth > $width && $line !== '') {
                $lines[] = new StyledText()->append($line, $style);
                $line = '';
                $lineWidth = 0;
            }
            $line .= $character;
            $lineWidth += $characterWidth;
        }
        $lines[] = new StyledText()->append($line, $style);
        return $lines;
    }

    /**
     * @return list<StyledText>
     */
    private function valueBody(BrowserState $state, int $width, int $height): array
    {
        $rows = $this->valueRows($height);
        $lines = array_slice($this->valueLines($state->selectedValue(), $width - 1), $state->valueOffset(), $rows);
        $lines = array_map(static fn(StyledText $line): StyledText => new StyledText()->append(' ')->concat($line), $lines);
        return [...$lines, ...array_fill(0, $rows - count($lines), new StyledText())];
    }

    /**
     * @return list<StyledText>
     */
    private function helpBody(BrowserState $state, int $width, int $height): array
    {
        $lines = [];
        foreach (self::HELP as [$keys, $description]) {
            if ($keys === 'L' && !$state->supportsLabels()) {
                continue;
            }
            $lines[] = new StyledText()
                ->append(' ' . $keys . str_repeat(' ', 20 - Helper::width($keys)), StyledText::STYLE_KEY)
                ->append($description);
        }
        $rows = $this->valueRows($height);
        $lines = $this->fit(array_slice($lines, 0, $rows), $width, $rows);
        return [...$lines, ...array_fill(0, $rows - count($lines), new StyledText())];
    }

    private function listFooter(BrowserState $state, int $width): StyledText
    {
        if ($state->mode() === BrowserMode::SearchInput) {
            $line = new StyledText()
                ->append(' /' . $this->printable($state->searchInput()))
                ->append(' ', StyledText::STYLE_SELECTED)
                ->append('  Enter search  Esc cancel', StyledText::STYLE_DIM);
            return $line->width() > $width ? $line->truncate($width) : $line;
        }
        if ($state->message() !== null) {
            $line = new StyledText()->append(' ' . $this->printable($state->message()), StyledText::STYLE_MESSAGE);
            return $line->width() > $width ? $line->truncate($width) : $line;
        }
        $keys = $state->searchTerm() !== ''
            ? 'n next  N previous  Esc end search  ? keys  q quit'
            : '↑↓ move  → in  ← out  / search' . $this->labelsHint($state) . '  ? keys  q quit';
        return $this->footer($keys, $width);
    }

    private function labelsHint(BrowserState $state): string
    {
        return $state->supportsLabels() ? '  L labels' : '';
    }

    private function footer(string $keys, int $width): StyledText
    {
        $line = new StyledText()->append(' ' . $keys, StyledText::STYLE_DIM);
        return $line->width() > $width ? $line->truncate($width) : $line;
    }
}
