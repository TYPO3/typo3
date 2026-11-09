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

use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;
use TYPO3\CMS\Lowlevel\Inspector\StyledText;

/**
 * The terminal while the browser runs: raw input, the alternate screen, the size.
 *
 * Ctrl-C and Ctrl-Z arrive as keys instead of signals, so the terminal is always restored before the process ends or stops.
 *
 * @internal
 */
final class Screen
{
    private string $savedState = '';
    private bool $resized = true;
    private int $width = 80;
    private int $height = 24;
    private mixed $previousResizeHandler = null;

    public function __construct(
        private readonly OutputInterface $output,
    ) {}

    public function open(): void
    {
        $this->resized = true;
        $this->savedState = trim((string)shell_exec('stty -g'));
        shell_exec('stty -icanon -echo -isig');
        if ($this->canWatchResize()) {
            $this->previousResizeHandler = pcntl_signal_get_handler(\SIGWINCH);
            pcntl_async_signals(true);
            // Without restarting the read, a resize ends the wait for a key and the screen is drawn again.
            pcntl_signal(\SIGWINCH, function (): void {
                $this->resized = true;
            }, false);
        }
        $this->output->write("\e[?1049h\e[?25l", false, OutputInterface::OUTPUT_RAW);
    }

    public function close(): void
    {
        $this->output->write("\e[?25h\e[?1049l", false, OutputInterface::OUTPUT_RAW);
        if ($this->canWatchResize()) {
            pcntl_signal(\SIGWINCH, $this->previousResizeHandler ?? \SIG_DFL);
        }
        shell_exec('stty ' . $this->savedState . ' 2>/dev/null || stty sane');
    }

    /**
     * Gives the terminal back and stops the process like Ctrl-Z in any other program;
     * continues on the alternate screen once the shell resumes it.
     */
    public function suspend(): void
    {
        if (!function_exists('posix_kill') || !defined('SIGTSTP')) {
            return;
        }
        $this->close();
        // The whole process group, so that a wrapper script stops as well and the shell regains the terminal.
        posix_kill(0, \SIGTSTP);
        $this->open();
    }

    /**
     * @return array{int, int} width and height
     */
    public function size(): array
    {
        if ($this->resized) {
            $this->resized = false;
            if (preg_match('/^(\d+) (\d+)$/', trim((string)shell_exec('stty size 2>/dev/null')), $match)) {
                [$this->height, $this->width] = [(int)$match[1], (int)$match[2]];
            } else {
                $terminal = new Terminal();
                [$this->height, $this->width] = [$terminal->getHeight(), $terminal->getWidth()];
            }
        }
        return [$this->width, $this->height];
    }

    /**
     * @param list<StyledText> $lines
     */
    public function draw(array $lines): void
    {
        $formatted = array_map(static fn(StyledText $line): string => $line->format(), $lines);
        $this->output->write("\e[H" . implode("\e[K\r\n", $formatted) . "\e[K\e[J");
    }

    private function canWatchResize(): bool
    {
        return function_exists('pcntl_signal') && defined('SIGWINCH');
    }
}
