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

namespace TYPO3\CMS\Core\Imaging\ImageManipulation;

/**
 * Turns the "cropVariants" option of an "imageManipulation" field into the
 * crop variant configuration the crop tool works with: the built-in default
 * crop variant is added when none are configured, disabled crop variants and
 * aspect ratios are removed, and every crop variant gets a crop area.
 *
 * @internal
 */
final readonly class CropVariantsNormalizer
{
    private const DEFAULT_CROP_VARIANTS = [
        'default' => [
            'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.crop_variant.default',
            'allowedAspectRatios' => [
                '16:9' => [
                    'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.ratio.16_9',
                    'value' => 16 / 9,
                ],
                '3:2' => [
                    'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.ratio.3_2',
                    'value' => 3 / 2,
                ],
                '4:3' => [
                    'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.ratio.4_3',
                    'value' => 4 / 3,
                ],
                '1:1' => [
                    'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.ratio.1_1',
                    'value' => 1.0,
                ],
                'NaN' => [
                    'title' => 'LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.ratio.free',
                    'value' => 0.0,
                ],
            ],
            'excludeFromSync' => false,
            'selectedRatio' => 'NaN',
            'cropArea' => [
                'x' => 0.0,
                'y' => 0.0,
                'width' => 1.0,
                'height' => 1.0,
            ],
        ],
    ];

    /**
     * @param mixed $cropVariants The "cropVariants" option, null if it is not configured
     * @throws InvalidConfigurationException
     */
    public function normalize(mixed $cropVariants): array
    {
        $cropVariants ??= self::DEFAULT_CROP_VARIANTS;
        if (!is_array($cropVariants)) {
            throw new InvalidConfigurationException('Crop variants configuration must be an array', 1485377267);
        }

        $normalizedCropVariants = [];
        foreach ($cropVariants as $id => $cropVariant) {
            // A partially configured built-in crop variant falls back to its default options
            if (is_array($cropVariant) && isset(self::DEFAULT_CROP_VARIANTS[$id])) {
                $cropVariant += self::DEFAULT_CROP_VARIANTS[$id];
            }

            $allowedAspectRatios = array_filter(
                $cropVariant['allowedAspectRatios'] ?? [],
                static fn(array $aspectRatio): bool => !(bool)($aspectRatio['disabled'] ?? false)
            );
            // Aspect ratios may not contain a "." character, see Ratio::__construct()
            // To match them again properly, same replacement is required here.
            $cropVariant['allowedAspectRatios'] = [];
            foreach ($allowedAspectRatios as $aspectRatio => $aspectRatioDefinition) {
                $cropVariant['allowedAspectRatios'][Ratio::prepareAspectRatioId((string)$aspectRatio)] = $aspectRatioDefinition;
            }

            if (!empty($cropVariant['disabled'])) {
                continue;
            }

            if (empty($cropVariant['allowedAspectRatios'])) {
                throw new InvalidConfigurationException('Crop variants configuration ' . $id . ' contains no allowed aspect ratios', 1620147893);
            }

            if (empty($cropVariant['cropArea'])) {
                $cropVariant['cropArea'] = Area::createEmpty()->asArray();
            }

            $normalizedCropVariants[$id] = $cropVariant;
        }
        return $normalizedCropVariants;
    }
}
