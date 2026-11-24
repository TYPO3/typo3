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

namespace TYPO3\CMS\Install\Configuration\Cache;

use TYPO3\CMS\Core\Cache\Backend\AbstractBackend;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Utility\Exception\MissingArrayPathException;
use TYPO3\CMS\Install\Configuration\AbstractCustomPreset;
use TYPO3\CMS\Install\Configuration\CustomPresetInterface;

/**
 * Custom preset is a fallback if no other preset fits
 * @internal only to be used within EXT:install
 */
class CustomCachePreset extends AbstractCustomPreset implements CustomPresetInterface
{
    /**
     * @var array Configuration values handled by this preset
     */
    protected $configurationValues = [
        'SYS/caching/cacheConfigurations/hash/backend' => Typo3DatabaseBackend::class,
        'SYS/caching/cacheConfigurations/pages/backend' => Typo3DatabaseBackend::class,
        'SYS/caching/cacheConfigurations/rootline/backend' => Typo3DatabaseBackend::class,
    ];

    /**
     * Unset options the selected backend does not accept, so that options
     * of a previously used backend (e.g. "compression" of the database
     * backend) do not make the newly configured backend fail.
     */
    public function getConfigurationValues(): array
    {
        $configurationValues = parent::getConfigurationValues();
        foreach ($configurationValues as $backendPath => $backendClassName) {
            if (!is_string($backendClassName) || !is_subclass_of($backendClassName, AbstractBackend::class)) {
                continue;
            }
            $optionsPath = substr($backendPath, 0, -strlen('backend')) . 'options';
            try {
                $options = $this->configurationManager->getConfigurationValueByPath($optionsPath);
            } catch (MissingArrayPathException) {
                continue;
            }
            if (!is_array($options)) {
                continue;
            }
            foreach (array_keys($options) as $optionName) {
                if (!method_exists($backendClassName, 'set' . ucfirst((string)$optionName))) {
                    $configurationValues[$optionsPath . '/' . $optionName] = '__UNSET';
                }
            }
        }
        return $configurationValues;
    }
}
