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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Lowlevel\Inspector\Tui\Key;
use TYPO3\CMS\Lowlevel\Inspector\Tui\KeyReader;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class KeyReaderTest extends UnitTestCase
{
    public static function decodeDataProvider(): array
    {
        return [
            'arrows' => ["\e[A\e[B\e[C\e[D", [Key::Up, Key::Down, Key::Right, Key::Left]],
            'arrows in application mode' => ["\eOA\eOD", [Key::Up, Key::Left]],
            'paging' => ["\e[5~\e[6~", [Key::PageUp, Key::PageDown]],
            'home and end variants' => ["\e[H\e[1~\eOF\e[4~", [Key::Home, Key::Home, Key::End, Key::End]],
            'enter, backspace, interrupt' => ["\r\n\x7f\x08\x03", [Key::Enter, Key::Enter, Key::Backspace, Key::Backspace, Key::Interrupt]],
            'ctrl-z' => ["\x1a", [Key::Suspend]],
            'lone escape' => ["\e", [Key::Escape]],
            'escape before a character' => ["\eq", [Key::Escape, 'q']],
            'characters' => ['jL/ ü€', ['j', 'L', '/', ' ', 'ü', '€']],
            'unknown sequence is dropped' => ["\e[15~x", ['x']],
            'invalid UTF-8 and other controls are dropped' => ["a\xffb\tc\x00", ['a', 'b', 'c']],
        ];
    }

    #[DataProvider('decodeDataProvider')]
    #[Test]
    public function decodeTurnsBytesIntoKeys(string $bytes, array $expected): void
    {
        self::assertSame($expected, new KeyReader(fopen('php://memory', 'r'))->decode($bytes));
    }

    #[Test]
    public function readReturnsKeysOneByOneAndInterruptAtTheEnd(): void
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, "j\e[B");
        rewind($stream);
        $reader = new KeyReader($stream);
        self::assertSame('j', $reader->read());
        self::assertSame(Key::Down, $reader->read());
        self::assertSame(Key::Interrupt, $reader->read());
    }

    #[Test]
    public function hasPendingInputWhileKeysOfAReadAreLeft(): void
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'jk');
        rewind($stream);
        $reader = new KeyReader($stream);
        self::assertSame('j', $reader->read());
        self::assertTrue($reader->hasPendingInput());
        self::assertSame('k', $reader->read());
        self::assertFalse($reader->hasPendingInput());
    }
}
