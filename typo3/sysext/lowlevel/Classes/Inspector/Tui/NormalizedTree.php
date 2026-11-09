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

use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableTree;
use TYPO3\CMS\Lowlevel\Inspector\DataNormalizer;

/**
 * Wraps the tree of a command for the browser: the data of an entry is normalized
 * once, and its translated variant is kept as well.
 *
 * @internal
 */
final class NormalizedTree implements BrowsableTree
{
    /**
     * @var array<string, mixed>
     */
    private array $normalized = [];

    /**
     * @var array<string, mixed>
     */
    private array $translated = [];

    /**
     * @param \Closure(mixed): mixed $translateLabels translates the label references in normalized data
     */
    public function __construct(
        private readonly BrowsableTree $tree,
        private readonly DataNormalizer $dataNormalizer,
        private readonly \Closure $translateLabels,
    ) {}

    public function getTitle(): string
    {
        return $this->tree->getTitle();
    }

    public function getEntries(): array
    {
        return $this->tree->getEntries();
    }

    public function load(string $identifier): mixed
    {
        if (!array_key_exists($identifier, $this->normalized)) {
            $this->normalized[$identifier] = $this->dataNormalizer->normalize($this->tree->load($identifier));
        }
        return $this->normalized[$identifier];
    }

    /**
     * The normalized data with translated labels.
     */
    public function loadTranslated(string $identifier): mixed
    {
        if (!array_key_exists($identifier, $this->translated)) {
            $this->translated[$identifier] = ($this->translateLabels)($this->load($identifier));
        }
        return $this->translated[$identifier];
    }

    public function supportsLabels(): bool
    {
        return $this->tree->supportsLabels();
    }
}
