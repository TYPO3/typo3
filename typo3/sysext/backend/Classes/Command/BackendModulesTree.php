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

use TYPO3\CMS\Backend\Module\Module;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Core\Console\TreeBrowser\ArrayTree;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * The modules of debug:backend:modules as a tree for the interactive browser:
 * one entry per module in the order of the module tree, grouped under the title
 * of its main module, with label references that the browser can translate.
 *
 * @internal
 */
final readonly class BackendModulesTree
{
    /**
     * @param array<string, ModuleInterface> $modules all modules of the registry
     * @param array<string, array<string, mixed>> $configurations the registration of each module, by identifier
     */
    public function create(string $title, array $modules, array $configurations, LanguageService $languageService): ArrayTree
    {
        $data = [];
        $labels = [];
        $groups = [];
        foreach ($modules as $module) {
            if ($module->getParentIdentifier() !== '') {
                continue;
            }
            $group = $languageService->sL($module->getTitle()) ?: $module->getIdentifier();
            foreach ($this->withSubModules($module) as $member) {
                $identifier = $member->getIdentifier();
                $data[$identifier] = $this->describe($member, $configurations[$identifier] ?? []);
                $labels[$identifier] = $languageService->sL($member->getTitle());
                $groups[$identifier] = $group;
            }
        }
        return new ArrayTree($title, $data, $labels, $groups, supportsLabels: true);
    }

    /**
     * @return list<ModuleInterface> the module, then its second and third level modules, depth first
     */
    private function withSubModules(ModuleInterface $module): array
    {
        $modules = [$module];
        foreach ($module->getSubModules() as $subModule) {
            $modules = [...$modules, ...$this->withSubModules($subModule)];
        }
        return $modules;
    }

    /**
     * @param array<string, mixed> $configuration
     * @return array<string, mixed>
     */
    private function describe(ModuleInterface $module, array $configuration): array
    {
        return [
            'identifier' => $module->getIdentifier(),
            'packageName' => $configuration['packageName'] ?? '',
            'parentIdentifier' => $module->getParentIdentifier(),
            'title' => $module->getTitle(),
            'shortDescription' => $module->getShortDescription(),
            'description' => $module->getDescription(),
            'iconIdentifier' => $module->getIconIdentifier(),
            'path' => $module->getPath(),
            'access' => $module->getAccess(),
            'workspaces' => $module->getWorkspaceAccess(),
            'position' => $module->getPosition(),
            'aliases' => $module->getAliases(),
            'isStandalone' => $module->isStandalone(),
            'submodules' => array_keys($module->getSubModules()),
            'labels' => $configuration['labels'] ?? '',
            'routes' => $module instanceof Module ? $module->getRoutes() : [],
        ];
    }
}
