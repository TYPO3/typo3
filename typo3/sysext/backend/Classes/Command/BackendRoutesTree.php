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

namespace TYPO3\CMS\Backend\Command;

use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;

/**
 * The routes of debug:backend:routes as a tree for the interactive browser:
 * one entry per route, grouped by type, with method and path above the preview.
 *
 * @internal
 */
final readonly class BackendRoutesTree
{
    private const array TYPE_ORDER = ['Module', 'Route', 'Ajax'];

    /**
     * @param array<string, array{name: string, method: string, path: string, target: string, type: string, access: string, requestToken: bool, options: array<mixed>}> $routes by name, in display order within a type
     */
    public function create(array $routes): ArrayTree
    {
        $types = array_unique([...self::TYPE_ORDER, ...array_column($routes, 'type')]);
        $data = [];
        $labels = [];
        $groups = [];
        foreach ($types as $type) {
            foreach ($routes as $name => $route) {
                if ($route['type'] !== $type) {
                    continue;
                }
                $data[$name] = $route;
                $labels[$name] = $route['method'] . ' ' . $route['path'];
                $groups[$name] = $type;
            }
        }
        return new ArrayTree('Backend routes', $data, $labels, $groups);
    }
}
