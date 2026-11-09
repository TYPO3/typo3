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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the Terminal for the streams of a command.
 *
 * @internal
 */
interface TerminalFactory
{
    /**
     * Why no Terminal can be created for these streams, or null.
     */
    public function problem(InputInterface $input, OutputInterface $output): ?string;

    public function create(InputInterface $input, OutputInterface $output): Terminal;
}
