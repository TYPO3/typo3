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
 * Reads keys from a terminal in non-canonical mode.
 *
 * A terminal delivers an escape sequence in one read, so a lone ESC at the end of
 * a read is the escape key and not the start of a sequence.
 *
 * @internal
 */
final class KeyReader
{
    private const SEQUENCES = [
        '[A' => Key::Up, 'OA' => Key::Up,
        '[B' => Key::Down, 'OB' => Key::Down,
        '[C' => Key::Right, 'OC' => Key::Right,
        '[D' => Key::Left, 'OD' => Key::Left,
        '[5~' => Key::PageUp,
        '[6~' => Key::PageDown,
        '[H' => Key::Home, 'OH' => Key::Home, '[1~' => Key::Home, '[7~' => Key::Home,
        '[F' => Key::End, 'OF' => Key::End, '[4~' => Key::End, '[8~' => Key::End,
    ];
    private const CONTROLS = [
        "\r" => Key::Enter,
        "\n" => Key::Enter,
        "\x7f" => Key::Backspace,
        "\x08" => Key::Backspace,
        "\x03" => Key::Interrupt,
        "\x1a" => Key::Suspend,
    ];

    /**
     * @var list<Key|string>
     */
    private array $pending = [];

    /**
     * @param resource $stream
     */
    public function __construct(
        private readonly mixed $stream,
    ) {}

    /**
     * The next key, or null if the read was interrupted, for example by a resize.
     * The end of the input counts as an interrupt.
     */
    public function read(): Key|string|null
    {
        if ($this->pending === []) {
            // A signal such as a resize interrupts the wait on a terminal; reading would resume after it.
            $read = [$this->stream];
            $none = null;
            if (stream_isatty($this->stream) && @stream_select($read, $none, $none, null) === false) {
                return null;
            }
            $bytes = fread($this->stream, 64);
            if ($bytes === false || ($bytes === '' && feof($this->stream))) {
                return Key::Interrupt;
            }
            $this->pending = $this->decode($bytes);
        }
        return array_shift($this->pending);
    }

    /**
     * Whether a key is waiting, so that drawing can be skipped while keys are held or typed ahead.
     */
    public function hasPendingInput(): bool
    {
        if ($this->pending !== []) {
            return true;
        }
        $read = [$this->stream];
        $none = null;
        return stream_isatty($this->stream) && (int)@stream_select($read, $none, $none, 0) > 0;
    }

    /**
     * @return list<Key|string>
     */
    public function decode(string $bytes): array
    {
        $keys = [];
        $offset = 0;
        $length = strlen($bytes);
        while ($offset < $length) {
            $byte = $bytes[$offset];
            if ($byte === "\e") {
                if (preg_match('/\G\e(\[[0-9;]*[~A-Za-z]|O[A-Za-z])/', $bytes, $match, 0, $offset)) {
                    $sequence = self::SEQUENCES[$match[1]] ?? null;
                    if ($sequence !== null) {
                        $keys[] = $sequence;
                    }
                    $offset += strlen($match[0]);
                    continue;
                }
                $keys[] = Key::Escape;
                $offset++;
                continue;
            }
            if (isset(self::CONTROLS[$byte])) {
                $keys[] = self::CONTROLS[$byte];
                $offset++;
                continue;
            }
            $character = substr($bytes, $offset, $this->characterLength($byte));
            if ($this->isPrintable($character)) {
                $keys[] = $character;
                $offset += strlen($character);
                continue;
            }
            $offset++;
        }
        return $keys;
    }

    private function characterLength(string $leadByte): int
    {
        $code = ord($leadByte);
        return match (true) {
            $code >= 0xf0 => 4,
            $code >= 0xe0 => 3,
            $code >= 0xc0 => 2,
            default => 1,
        };
    }

    private function isPrintable(string $character): bool
    {
        return mb_check_encoding($character, 'UTF-8') && !preg_match('/[\x{00}-\x{1f}\x{7f}-\x{9f}]/u', $character);
    }
}
