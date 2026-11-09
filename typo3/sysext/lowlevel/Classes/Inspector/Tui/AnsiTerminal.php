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

/**
 * The Terminal on stty and ANSI escape sequences: keys from stdin, frames on stderr.
 *
 * @internal
 */
final readonly class AnsiTerminal implements Terminal
{
    public function __construct(
        private Screen $screen,
        private KeyReader $keyReader,
    ) {}

    public function open(): void
    {
        $this->screen->open();
    }

    public function close(): void
    {
        $this->screen->close();
    }

    public function suspend(): void
    {
        $this->screen->suspend();
    }

    public function size(): array
    {
        return $this->screen->size();
    }

    public function draw(array $lines): void
    {
        $this->screen->draw($lines);
    }

    public function readKey(): Key|string|null
    {
        return $this->keyReader->read();
    }

    public function hasPendingInput(): bool
    {
        return $this->keyReader->hasPendingInput();
    }
}
