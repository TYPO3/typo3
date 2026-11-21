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

namespace TYPO3\CMS\Core\Command;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The configuration of the sites as a tree for the interactive browser of site:show,
 * and the selected part as YAML, as site:show prints it.
 *
 * @internal
 */
final readonly class SiteConfigurationTree
{
    /**
     * @param array<string, Site> $sites by identifier
     */
    public function create(array $sites): ArrayTree
    {
        $configurations = [];
        $bases = [];
        foreach ($sites as $identifier => $site) {
            $configurations[$identifier] = $site->getConfiguration();
            $bases[$identifier] = (string)$site->getBase();
        }
        return new ArrayTree('Sites', $configurations, $bases);
    }

    /**
     * @param list<string|int> $path site identifier first, then the keys down to the selection
     */
    public function dump(ArrayTree $tree, array $path): string
    {
        $value = $tree->load((string)array_shift($path));
        foreach ($path as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }
        return rtrim(Yaml::dump($value, 4), "\n");
    }
}
