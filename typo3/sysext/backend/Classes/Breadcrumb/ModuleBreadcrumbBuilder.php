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

namespace TYPO3\CMS\Backend\Breadcrumb;

use TYPO3\CMS\Backend\Dto\Breadcrumb\BreadcrumbNode;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Builds the module part of a breadcrumb trail, shared by the breadcrumb providers.
 *
 * @internal This class is not part of TYPO3's public API.
 */
final readonly class ModuleBreadcrumbBuilder
{
    public function __construct(
        private UriBuilder $uriBuilder,
    ) {}

    /**
     * Builds the module hierarchy including parent modules.
     *
     * For third-level modules, this returns [parent, current].
     * For second-level modules, this returns [current].
     * For standalone modules, this returns [current].
     *
     * All nodes link to the entry point of their module. Modules navigated via the page tree
     * are entered at the root of the tree.
     *
     * @param string|null $currentRouteIdentifier Route the node of the current module links to instead
     *                                            of the module entry point, to preserve a sub-route
     * @return BreadcrumbNode[]
     */
    public function build(ModuleInterface $currentModule, ?string $currentRouteIdentifier = null): array
    {
        $moduleChain = [];
        $module = $currentModule;
        while ($module !== null) {
            array_unshift($moduleChain, $module);
            $module = $module->getParentModule();
        }

        // Skip the main menu container like "content" or "site"
        if (count($moduleChain) > 1) {
            array_shift($moduleChain);
        }

        $nodes = [];
        foreach ($moduleChain as $module) {
            $routeIdentifier = $module === $currentModule && $currentRouteIdentifier !== null
                ? $currentRouteIdentifier
                : $module->getIdentifier();
            $parameters = $module->getNavigationComponent() === '@typo3/backend/tree/page-tree-element' ? ['id' => '0'] : [];
            $nodes[] = new BreadcrumbNode(
                identifier: $module->getIdentifier(),
                label: $this->getLanguageService()->sL($module->getTitle()),
                icon: $module->getIconIdentifier(),
                url: (string)$this->uriBuilder->buildUriFromRoute($routeIdentifier, $parameters),
                forceShowIcon: true,
            );
        }

        return $nodes;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
