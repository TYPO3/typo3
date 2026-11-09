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

use TYPO3\CMS\Lowlevel\Inspector\StyledText;

/**
 * One session of the browser in a terminal: raw keys in, whole frames out.
 * The seam for another terminal library, such as symfony/tui once it is stable.
 *
 * @internal
 */
interface Terminal
{
    /**
     * Takes over the terminal: raw input and a screen of its own.
     */
    public function open(): void;

    /**
     * Gives the terminal back as it was, also after errors.
     */
    public function close(): void;

    /**
     * Gives the terminal back and stops the process like Ctrl-Z, takes it over again when resumed.
     */
    public function suspend(): void;

    /**
     * @return array{int, int} width and height
     */
    public function size(): array;

    /**
     * @param list<StyledText> $lines the whole frame, one line per row from the top
     */
    public function draw(array $lines): void;

    /**
     * Waits for the next key. Null after a resize, so the frame is drawn again.
     */
    public function readKey(): Key|string|null;

    public function hasPendingInput(): bool;
}
