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
 * The tree browser without EXT:lowlevel: it explains that the package is needed.
 *
 * @internal
 */
final readonly class UnavailableTreeBrowser implements TreeBrowserInterface
{
    public function problem(InputInterface $input, OutputInterface $output, string $alternative = ''): string
    {
        return trim('Interactive mode needs the package typo3/cms-lowlevel. ' . $alternative);
    }

    public function run(BrowsableTree $tree, InputInterface $input, OutputInterface $output, array $start = [], bool $labels = false, string $language = 'en'): ?BrowserResult
    {
        throw new \LogicException('Interactive mode needs the package typo3/cms-lowlevel. Check problem() first.', 1795497901);
    }
}
