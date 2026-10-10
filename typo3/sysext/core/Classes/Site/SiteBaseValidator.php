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

namespace TYPO3\CMS\Core\Site;

use TYPO3\CMS\Core\Exception\InvalidSiteConfigurationException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * Validates the entry points of a site configuration, including the base of every base variant.
 *
 * A Site object only validates the base of the base variant matching the current context,
 * which differs between deployment, CLI and web requests. Therefore, the base and the base of
 * every base variant are validated on their own, for the site as well as for its languages.
 *
 * The configuration is expected with all placeholders resolved.
 *
 * @internal
 */
final readonly class SiteBaseValidator
{
    /**
     * @return list<array{type: class-string<\Throwable>, code: int, message: string, field: string}>
     */
    public function validate(string $identifier, int $rootPageId, array $configuration, ?SiteSettings $settings = null): array
    {
        $configurationWithoutVariants = $configuration;
        unset($configurationWithoutVariants['baseVariants']);
        foreach (array_keys($configurationWithoutVariants['languages'] ?? []) as $languageIndex) {
            unset($configurationWithoutVariants['languages'][$languageIndex]['baseVariants']);
        }
        // Each candidate replaces one base, an error of another option is reported by the candidate without variants
        $candidates = [[$configurationWithoutVariants, null, null]];
        foreach ($configuration['baseVariants'] ?? [] as $variantIndex => $baseVariant) {
            $candidate = $configurationWithoutVariants;
            $candidate['base'] = (string)($baseVariant['base'] ?? '');
            $candidates[] = [$candidate, 'base', 'baseVariants.' . $variantIndex . '.base'];
        }
        foreach ($configuration['languages'] ?? [] as $languageIndex => $languageConfiguration) {
            foreach ($languageConfiguration['baseVariants'] ?? [] as $variantIndex => $baseVariant) {
                $candidate = $configurationWithoutVariants;
                $candidate['languages'][$languageIndex]['base'] = (string)($baseVariant['base'] ?? '');
                $candidates[] = [
                    $candidate,
                    'languages.' . $languageIndex . '.base',
                    'languages.' . $languageIndex . '.baseVariants.' . $variantIndex . '.base',
                ];
            }
        }
        $errors = [];
        foreach ($candidates as [$candidate, $replacedPath, $variantPath]) {
            try {
                new Site($identifier, $rootPageId, $candidate, $settings);
            } catch (InvalidSiteConfigurationException $e) {
                if ($replacedPath !== null && $e->configurationPath !== $replacedPath) {
                    continue;
                }
                $cause = $e->getPrevious() ?? $e;
                $errors[] = [
                    'type' => $cause::class,
                    'code' => (int)$cause->getCode(),
                    'message' => $cause->getMessage(),
                    'field' => $variantPath ?? $e->configurationPath,
                ];
            }
        }
        return $errors;
    }
}
