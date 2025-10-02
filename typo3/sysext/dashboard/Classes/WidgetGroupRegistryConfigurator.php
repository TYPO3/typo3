<?php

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

namespace TYPO3\CMS\Dashboard;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Event\CacheWarmupEvent;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;

final readonly class WidgetGroupRegistryConfigurator
{
    public function __construct(
        private PackageManager $packageManager,
        #[Autowire(service: 'cache.core')]
        private PhpFrontend $coreCache,
        #[Autowire(expression: 'service("package-dependent-cache-identifier").withPrefix("DashboardWidgetGroups").toString()')]
        private string $cacheIdentifier,
    ) {}

    public function __invoke(WidgetGroupRegistry $widgetGroupRegistry): void
    {
        $widgetGroups = $this->coreCache->require($this->cacheIdentifier);
        if ($widgetGroups === false) {
            $widgetGroups = $this->buildWidgetGroups();
        }

        $widgetGroupRegistry->registerWidgetGroup(...$widgetGroups);
    }

    public function buildWidgetGroups(): array
    {
        $paths = $this->getPathsOfInstalledPackages();

        $groupsConfiguration = [];
        foreach ($paths as $pathOfPackage) {
            $fileNameForPackage = $pathOfPackage . 'Configuration/Backend/DashboardWidgetGroups.php';
            if (file_exists($fileNameForPackage)) {
                $definedgroupsInPackage = self::requireFile($fileNameForPackage);
                if (is_array($definedgroupsInPackage)) {
                    $groupsConfiguration = array_merge($groupsConfiguration, $definedgroupsInPackage);
                }
            }
        }

        $groups = [];
        foreach ($groupsConfiguration as $identifier => $options) {
            $groups[] = new WidgetGroup(
                $identifier,
                $options['title']
            );
        }

        $this->coreCache->set($this->cacheIdentifier, 'return ' . var_export($groups, true) . ';');

        return $groups;
    }

    private function getPathsOfInstalledPackages(): array
    {
        return array_map(
            static fn(PackageInterface $package): string => $package->getPackagePath(),
            $this->packageManager->getActivePackages(),
        );
    }

    /**
     * Require a file in a safe scoped environment avoiding local variable clashes.
     */
    private static function requireFile(string $filename): mixed
    {
        return require $filename;
    }

    #[AsEventListener('typo3-dashboard/widget-groups')]
    public function warmupCaches(CacheWarmupEvent $event): void
    {
        if ($event->hasGroup('system')) {
            $this->buildWidgetGroups();
        }
    }
}
