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

namespace TYPO3\CMS\Dashboard;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Event\CacheWarmupEvent;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;

/**
 * @internal
 */
final readonly class DashboardPresetRegistryConfigurator
{
    public function __construct(
        private PackageManager $packageManager,
        #[Autowire(service: 'cache.core')]
        private PhpFrontend $coreCache,
        #[Autowire(expression: 'service("package-dependent-cache-identifier").withPrefix("DashboardPresets").toString()')]
        private string $cacheIdentifier,
    ) {}

    public function __invoke(DashboardPresetRegistry $dashboardPresetRegistry): void
    {
        $dashboardPresets = $this->coreCache->require($this->cacheIdentifier);
        if ($dashboardPresets === false) {
            $dashboardPresets = $this->buildDashboardPresets();
        }

        $dashboardPresetRegistry->registerDashboardPreset(...$dashboardPresets);
    }

    public function buildDashboardPresets(): array
    {
        $paths = $this->getPathsOfInstalledPackages();

        $presetsConfiguration = [];
        foreach ($paths as $pathOfPackage) {
            $fileNameForPackage = $pathOfPackage . 'Configuration/Backend/DashboardPresets.php';
            if (file_exists($fileNameForPackage)) {
                $definedPresetsInPackage = self::requireFile($fileNameForPackage);
                if (is_array($definedPresetsInPackage)) {
                    $presetsConfiguration = array_merge($presetsConfiguration, $definedPresetsInPackage);
                }
            }
        }

        $presets = [];
        foreach ($presetsConfiguration as $identifier => $options) {
            // Compatibility layer for presets using the widget identifier only
            $defaultWidgets = array_map(
                static fn(string|array $defaultWidget): array => is_string($defaultWidget) ? ['identifier' => $defaultWidget] : $defaultWidget,
                $options['defaultWidgets'] ?? []
            );
            $presets[] = new DashboardPreset(
                $identifier,
                $options['title'],
                $options['description'],
                $options['iconIdentifier'],
                $defaultWidgets,
                $options['showInWizard']
            );
        }

        $this->coreCache->set($this->cacheIdentifier, 'return ' . var_export($presets, true) . ';');

        return $presets;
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

    #[AsEventListener('typo3-dashboard/presets')]
    public function warmupCaches(CacheWarmupEvent $event): void
    {
        if ($event->hasGroup('system')) {
            $this->buildDashboardPresets();
        }
    }
}
