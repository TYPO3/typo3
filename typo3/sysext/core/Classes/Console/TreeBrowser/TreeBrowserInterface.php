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

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lets a person browse a tree in the terminal and returns the selection.
 * EXT:core only ships a stub that cannot browse, the browser itself comes
 * with EXT:lowlevel, so commands can offer an interactive mode without
 * depending on it.
 *
 * @internal
 */
interface TreeBrowserInterface
{
    /**
     * Exit code of a command whose browser was left with Ctrl-C, as for interrupted programs.
     */
    public const int EXIT_INTERRUPTED = 130;

    /**
     * Why the browser cannot run here, or null. Commands exit with code 2 if there is a reason.
     *
     * @param string $alternative appended to the reason, e.g. the options to use instead
     */
    public function problem(InputInterface $input, OutputInterface $output, string $alternative = ''): ?string;

    /**
     * Runs until the browser is left with "q", or returns null after Ctrl-C.
     * Call it only if problem() returned null.
     *
     * @param list<string|int> $start keys of the level to start on, top-level identifier first
     * @param bool $labels whether label references start translated, if the tree supports labels
     * @param string $language the language labels are translated to
     */
    public function run(BrowsableTree $tree, InputInterface $input, OutputInterface $output, array $start = [], bool $labels = false, string $language = 'en'): ?BrowserResult;
}
