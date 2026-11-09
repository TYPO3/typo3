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

use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Lowlevel\Inspector\Marker;
use TYPO3\CMS\Lowlevel\Inspector\ResolvedLabel;

/**
 * Where the interactive browser is and what it shows, changed by keys only.
 *
 * The top level lists the entries of the tree, every level below is one array of
 * their data. The path holds the keys from the top-level entry down to the current level.
 *
 * @internal
 */
final class BrowserState
{
    /**
     * @var list<string|int>
     */
    private array $path = [];
    private int $selected = 0;
    private int $offset = 0;
    private int $valueOffset = 0;
    private BrowserMode $mode = BrowserMode::List;
    private BrowserMode $modeBeforeHelp = BrowserMode::List;
    private string $searchInput = '';
    private string $searchTerm = '';
    /**
     * @var list<string|int>
     */
    private array $searchRoot = [];
    /**
     * @var list<list<string|int>>
     */
    private array $hits = [];
    private int $hit = 0;
    private ?string $message = null;
    private bool $finished = false;
    private bool $interrupted = false;
    private int $listRows = 1;
    private int $valueRows = 1;
    private int $valueLines = 0;
    /**
     * @var list<BrowsableEntry>
     */
    private readonly array $topLevel;

    public function __construct(
        private readonly NormalizedTree $tree,
        private bool $labels,
    ) {
        $this->topLevel = $tree->getEntries();
        $this->labels = $labels && $tree->supportsLabels();
    }

    /**
     * Opens the level at the given keys, or the level holding them if they point to a single value.
     *
     * @param list<string|int> $path top-level identifier first
     */
    public function open(array $path): void
    {
        if ($path === []) {
            return;
        }
        // Array keys like "0" are integers, as in the data.
        $path = array_map(static fn(string|int $key): string|int => is_string($key) && (string)(int)$key === $key ? (int)$key : $key, $path);
        $value = $this->valueAt($path);
        if (is_array($value) && $value !== []) {
            $this->path = $path;
            $this->selected = 0;
            return;
        }
        $this->select($path);
    }

    /**
     * Sets the visible rows of the list and of the value view, and the number of lines of
     * the selected value, so that paging and scrolling stay within bounds.
     */
    public function setViewport(int $listRows, int $valueRows, int $valueLines): void
    {
        $this->listRows = max(1, $listRows);
        $this->valueRows = max(1, $valueRows);
        $this->valueLines = $valueLines;
        $this->selected = max(0, min($this->selected, count($this->entries()) - 1));
        $row = $this->rowOf($this->selected);
        if ($row < $this->offset) {
            $this->offset = $row;
        } elseif ($row >= $this->offset + $this->listRows) {
            $this->offset = $row - $this->listRows + 1;
        }
        $this->offset = max(0, min($this->offset, count($this->rows()) - $this->listRows));
        $this->valueOffset = max(0, min($this->valueOffset, $this->valueLines - $this->valueRows));
    }

    public function handle(Key|string|null $key): void
    {
        $this->message = null;
        if ($key === Key::Interrupt) {
            $this->interrupted = true;
            $this->finished = true;
            return;
        }
        match ($this->mode) {
            BrowserMode::List => $this->handleList($key),
            BrowserMode::SearchInput => $this->handleSearchInput($key),
            BrowserMode::Value => $this->handleValue($key),
            BrowserMode::Help => $this->handleHelp($key),
        };
    }

    public function title(): string
    {
        return $this->tree->getTitle();
    }

    public function supportsLabels(): bool
    {
        return $this->tree->supportsLabels();
    }

    /**
     * Label of the selected entry on the top level, empty below it or if the entry has none.
     */
    public function selectedEntryLabel(): string
    {
        return $this->path === [] ? ($this->topLevel[$this->selected]->label ?? '') : '';
    }

    /**
     * @return list<string|int>
     */
    public function path(): array
    {
        return $this->path;
    }

    public function isTopLevel(): bool
    {
        return $this->path === [];
    }

    /**
     * Keys of the current level, the identifiers of the entries on the top level.
     *
     * @return list<string|int>
     */
    public function entries(): array
    {
        if ($this->path === []) {
            return array_map(static fn(BrowsableEntry $entry): string => $entry->identifier, $this->topLevel);
        }
        $value = $this->valueAt($this->path);
        return is_array($value) ? array_keys($value) : [];
    }

    /**
     * Lines of the list: group headings on the top level carry no index.
     *
     * @return list<array{label: string|int, index: ?int}>
     */
    public function rows(): array
    {
        if ($this->path !== []) {
            return array_map(
                static fn(string|int $key, int $index): array => ['label' => $key, 'index' => $index],
                $this->entries(),
                array_keys($this->entries())
            );
        }
        $rows = [];
        $group = '';
        foreach ($this->topLevel as $index => $entry) {
            if ($entry->groupLabel !== $group) {
                $group = $entry->groupLabel;
                if ($group !== '') {
                    $rows[] = ['label' => $group, 'index' => null];
                }
            }
            $rows[] = ['label' => $entry->identifier, 'index' => $index];
        }
        return $rows;
    }

    public function selected(): int
    {
        return $this->selected;
    }

    public function selectedKey(): string|int|null
    {
        return $this->entries()[$this->selected] ?? null;
    }

    /**
     * The value of the selected entry. On the top level, the data of the selected
     * entry, or null if it cannot be loaded.
     */
    public function selectedValue(): mixed
    {
        $key = $this->selectedKey();
        if ($key === null) {
            return null;
        }
        if ($this->path === []) {
            return $this->entryError((string)$key) === null ? $this->loadEntry((string)$key) : null;
        }
        return $this->valueAt([...$this->path, $key]);
    }

    /**
     * Why the selected entry cannot be shown, on the top level only.
     */
    public function selectedError(): ?string
    {
        $key = $this->selectedKey();
        return $this->path === [] && $key !== null ? $this->entryError((string)$key) : null;
    }

    public function offset(): int
    {
        return $this->offset;
    }

    public function valueOffset(): int
    {
        return $this->valueOffset;
    }

    public function mode(): BrowserMode
    {
        return $this->mode;
    }

    public function labels(): bool
    {
        return $this->labels;
    }

    public function searchInput(): string
    {
        return $this->searchInput;
    }

    public function searchTerm(): string
    {
        return $this->searchTerm;
    }

    public function hitCount(): int
    {
        return count($this->hits);
    }

    public function hit(): int
    {
        return $this->hit;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }

    public function isInterrupted(): bool
    {
        return $this->interrupted;
    }

    /**
     * Keys from the top-level identifier down to the selected entry.
     *
     * @return list<string|int>
     */
    public function selectedPath(): array
    {
        $key = $this->selectedKey();
        return $key === null ? $this->path : [...$this->path, $key];
    }

    private function handleList(Key|string|null $key): void
    {
        match ($key) {
            Key::Up, 'k' => $this->move(-1),
            Key::Down, 'j' => $this->move(1),
            Key::PageUp, 'b' => $this->move(-$this->listRows),
            Key::PageDown, ' ' => $this->move($this->listRows),
            Key::Home, 'g' => $this->selected = 0,
            Key::End, 'G' => $this->selected = max(0, count($this->entries()) - 1),
            Key::Right, Key::Enter, 'l' => $this->enter(),
            Key::Left, Key::Backspace, 'h' => $this->leave(),
            '/' => $this->startSearchInput(),
            'n' => $this->moveToHit(1),
            'N' => $this->moveToHit(-1),
            Key::Escape => $this->endSearch(),
            'L' => $this->toggleLabels(),
            '?' => $this->showHelp(),
            'q' => $this->finished = true,
            default => null,
        };
    }

    private function handleSearchInput(Key|string|null $key): void
    {
        match (true) {
            $key === Key::Escape => $this->mode = BrowserMode::List,
            $key === Key::Enter => $this->search(),
            $key === Key::Backspace => $this->searchInput = mb_substr($this->searchInput, 0, -1),
            is_string($key) => $this->searchInput .= $key,
            default => null,
        };
    }

    private function handleValue(Key|string|null $key): void
    {
        match ($key) {
            Key::Up, 'k' => $this->scrollValue(-1),
            Key::Down, 'j' => $this->scrollValue(1),
            Key::PageUp, 'b' => $this->scrollValue(-$this->valueRows),
            Key::PageDown, ' ' => $this->scrollValue($this->valueRows),
            Key::Home, 'g' => $this->valueOffset = 0,
            Key::End, 'G' => $this->valueOffset = max(0, $this->valueLines - $this->valueRows),
            Key::Left, Key::Backspace, 'h', Key::Escape => $this->mode = BrowserMode::List,
            'L' => $this->toggleLabels(),
            '?' => $this->showHelp(),
            'q' => $this->finished = true,
            default => null,
        };
    }

    private function handleHelp(Key|string|null $key): void
    {
        if ($key === 'q') {
            $this->finished = true;
            return;
        }
        if ($key !== null) {
            $this->mode = $this->modeBeforeHelp;
        }
    }

    private function move(int $delta): void
    {
        $this->selected = max(0, min($this->selected + $delta, count($this->entries()) - 1));
    }

    private function scrollValue(int $delta): void
    {
        $this->valueOffset = max(0, min($this->valueOffset + $delta, $this->valueLines - $this->valueRows));
    }

    private function enter(): void
    {
        $key = $this->selectedKey();
        if ($key === null) {
            return;
        }
        if ($this->path === []) {
            $this->message = $this->entryError((string)$key);
            if ($this->message !== null) {
                return;
            }
            $this->path = [$key];
            $this->selected = 0;
            return;
        }
        $value = $this->selectedValue();
        if (is_array($value) && $value !== []) {
            $this->path[] = $key;
            $this->selected = 0;
            return;
        }
        $this->valueOffset = 0;
        $this->mode = BrowserMode::Value;
    }

    private function leave(): void
    {
        if ($this->path === []) {
            return;
        }
        $this->select($this->path);
    }

    /**
     * Opens the level holding the last key of the path and selects that key.
     *
     * @param list<string|int> $path
     */
    private function select(array $path): void
    {
        $key = array_pop($path);
        $this->path = $path;
        $index = array_search($key, $this->entries(), true);
        $this->selected = $index === false ? 0 : $index;
        $this->mode = BrowserMode::List;
    }

    private function startSearchInput(): void
    {
        $this->searchInput = '';
        $this->mode = BrowserMode::SearchInput;
    }

    private function search(): void
    {
        $this->mode = BrowserMode::List;
        $this->endSearch();
        if ($this->searchInput === '') {
            return;
        }
        $hits = $this->findHits($this->path, $this->searchInput);
        if ($hits === []) {
            $this->message = sprintf('No match for "%s".', $this->searchInput);
            return;
        }
        $this->searchTerm = $this->searchInput;
        $this->searchRoot = $this->path;
        $this->hits = $hits;
        $this->select($hits[0]);
    }

    private function moveToHit(int $direction): void
    {
        if ($this->hits === []) {
            $this->message = 'No search. Press / to search.';
            return;
        }
        $this->hit = ($this->hit + $direction + count($this->hits)) % count($this->hits);
        $this->select($this->hits[$this->hit]);
    }

    private function endSearch(): void
    {
        $this->searchTerm = '';
        $this->hits = [];
        $this->hit = 0;
    }

    private function toggleLabels(): void
    {
        if (!$this->tree->supportsLabels()) {
            return;
        }
        $this->labels = !$this->labels;
        if ($this->searchTerm === '') {
            return;
        }
        $this->hits = $this->findHits($this->searchRoot, $this->searchTerm);
        if ($this->hits === []) {
            $this->message = sprintf('No match for "%s" any more.', $this->searchTerm);
            $this->endSearch();
            return;
        }
        $this->hit = min($this->hit, count($this->hits) - 1);
    }

    private function showHelp(): void
    {
        $this->modeBeforeHelp = $this->mode;
        $this->mode = BrowserMode::Help;
    }

    /**
     * Paths of all keys and single values below the given level that contain the term,
     * case-insensitive, in tree order. Entries that cannot be loaded are skipped.
     *
     * @param list<string|int> $root
     * @return list<list<string|int>>
     */
    private function findHits(array $root, string $term): array
    {
        $needle = mb_strtolower($term);
        $hits = [];
        if ($root !== []) {
            $this->collectHits($this->valueAt($root), $root, $needle, $hits);
            return $hits;
        }
        foreach ($this->entries() as $identifier) {
            if (str_contains(mb_strtolower((string)$identifier), $needle)) {
                $hits[] = [$identifier];
            }
            try {
                $data = $this->loadEntry((string)$identifier);
            } catch (\Throwable) {
                continue;
            }
            $this->collectHits($data, [$identifier], $needle, $hits);
        }
        return $hits;
    }

    /**
     * @param list<string|int> $prefix
     * @param list<list<string|int>> $hits
     */
    private function collectHits(mixed $data, array $prefix, string $needle, array &$hits): void
    {
        if (!is_array($data)) {
            return;
        }
        foreach ($data as $key => $value) {
            $path = [...$prefix, $key];
            $isBranch = is_array($value) && $value !== [];
            if (str_contains(mb_strtolower((string)$key), $needle)
                || (!$isBranch && str_contains(mb_strtolower($this->searchText($value)), $needle))
            ) {
                $hits[] = $path;
            }
            if ($isBranch) {
                $this->collectHits($value, $path, $needle, $hits);
            }
        }
    }

    private function searchText(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value instanceof ResolvedLabel, $value instanceof Marker => $value->text,
            default => (string)json_encode($value),
        };
    }

    private function entryError(string $identifier): ?string
    {
        try {
            $this->loadEntry($identifier);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * @param list<string|int> $path top-level identifier first
     */
    private function valueAt(array $path): mixed
    {
        $value = $this->loadEntry((string)$path[0]);
        foreach (array_slice($path, 1) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    private function loadEntry(string $identifier): mixed
    {
        return $this->labels ? $this->tree->loadTranslated($identifier) : $this->tree->load($identifier);
    }

    private function rowOf(int $index): int
    {
        foreach ($this->rows() as $row => $entry) {
            if ($entry['index'] === $index) {
                return $row;
            }
        }
        return 0;
    }
}
