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

namespace TYPO3\CMS\Backend\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Command\BackendRoutesTree;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BackendRoutesTreeTest extends UnitTestCase
{
    /**
     * @return array<string, array<string, mixed>>
     */
    private static function routes(): array
    {
        $module = new \stdClass();
        $module->identifier = 'web_layout';
        return [
            'about' => ['name' => 'about', 'method' => 'ANY', 'path' => '/about', 'target' => 'AboutController::indexAction', 'type' => 'Route', 'access' => 'authenticated', 'requestToken' => false, 'options' => []],
            'ajax_alive' => ['name' => 'ajax_alive', 'method' => 'GET', 'path' => '/ajax/alive', 'target' => 'AliveController::aliveAction', 'type' => 'Ajax', 'access' => 'authenticated', 'requestToken' => false, 'options' => []],
            'login' => ['name' => 'login', 'method' => 'GET|POST', 'path' => '/login', 'target' => 'LoginController::formAction', 'type' => 'Route', 'access' => 'anonymous', 'requestToken' => false, 'options' => []],
            'web_layout' => ['name' => 'web_layout', 'method' => 'ANY', 'path' => '/module/web/layout', 'target' => 'PageLayoutController::mainAction', 'type' => 'Module', 'access' => 'authenticated', 'requestToken' => true, 'options' => ['module' => $module]],
        ];
    }

    #[Test]
    public function routesAreGroupedByTypeWithMethodAndPathAsLabel(): void
    {
        $tree = new BackendRoutesTree()->create(self::routes());
        self::assertSame('Backend routes', $tree->getTitle());
        self::assertEquals(
            [
                new BrowsableEntry('web_layout', 'ANY /module/web/layout', 'Module'),
                new BrowsableEntry('about', 'ANY /about', 'Route'),
                new BrowsableEntry('login', 'GET|POST /login', 'Route'),
                new BrowsableEntry('ajax_alive', 'GET /ajax/alive', 'Ajax'),
            ],
            $tree->getEntries()
        );
        self::assertFalse($tree->supportsLabels());
    }

    #[Test]
    public function routeKeepsAllFieldsForTheBrowser(): void
    {
        $routes = self::routes();
        $route = new BackendRoutesTree()->create($routes)->load('web_layout');
        self::assertSame($routes['web_layout'], $route);
    }
}
