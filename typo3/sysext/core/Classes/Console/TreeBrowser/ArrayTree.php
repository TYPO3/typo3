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

namespace TYPO3\CMS\Core\Console\TreeBrowser;

/**
 * A BrowsableTree over data the command already holds, one top-level entry per key.
 *
 * @internal
 */
final readonly class ArrayTree implements BrowsableTree
{
    /**
     * @param array<string|int, mixed> $data the keys are the top level in display order
     * @param array<string|int, string> $labels line above the preview, by top-level key
     * @param array<string|int, string> $groups group heading, by top-level key
     * @param bool $supportsLabels whether the data holds label references
     */
    public function __construct(
        private string $title,
        private array $data,
        private array $labels = [],
        private array $groups = [],
        private bool $supportsLabels = false,
    ) {}

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getEntries(): array
    {
        $entries = [];
        foreach (array_keys($this->data) as $key) {
            $entries[] = new BrowsableEntry((string)$key, $this->labels[$key] ?? '', $this->groups[$key] ?? '');
        }
        return $entries;
    }

    public function load(string $identifier): mixed
    {
        if (!array_key_exists($identifier, $this->data)) {
            throw new \OutOfBoundsException(sprintf('No entry "%s".', $identifier), 1795264317);
        }
        return $this->data[$identifier];
    }

    public function supportsLabels(): bool
    {
        return $this->supportsLabels;
    }
}
