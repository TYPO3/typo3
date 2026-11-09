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

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\Console\Terminal as SymfonyTerminal;
use TYPO3\CMS\Lowlevel\Inspector\StyledText;

/**
 * Creates an AnsiTerminal that reads keys from stdin and draws on stderr, so stdout
 * stays free for what the command prints for the selection.
 *
 * @internal
 */
final readonly class AnsiTerminalFactory implements TerminalFactory
{
    public function problem(InputInterface $input, OutputInterface $output): ?string
    {
        if ($input->hasParameterOption(['--no-interaction', '-n'], true)) {
            return '--interactive cannot be combined with --no-interaction.';
        }
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : null;
        if (!stream_isatty($this->inputStream($input))
            || !$errorOutput instanceof StreamOutput
            || !stream_isatty($errorOutput->getStream())
            || !SymfonyTerminal::hasSttyAvailable()
        ) {
            return '--interactive needs a terminal on stdin and stderr.';
        }
        return null;
    }

    public function create(InputInterface $input, OutputInterface $output): Terminal
    {
        assert($output instanceof ConsoleOutputInterface);
        $errorOutput = $output->getErrorOutput();
        StyledText::registerStyles($errorOutput->getFormatter());
        return new AnsiTerminal(new Screen($errorOutput), new KeyReader($this->inputStream($input)));
    }

    /**
     * @return resource
     */
    private function inputStream(InputInterface $input): mixed
    {
        return ($input instanceof StreamableInputInterface ? $input->getStream() : null) ?? STDIN;
    }
}
