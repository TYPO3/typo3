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

namespace TYPO3\CMS\Core\Tests\Unit\Imaging\ImageManipulation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantsNormalizer;
use TYPO3\CMS\Core\Imaging\ImageManipulation\InvalidConfigurationException;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CropVariantsNormalizerTest extends UnitTestCase
{
    #[Test]
    public function normalizeReturnsDefaultCropVariantIfNoneAreConfigured(): void
    {
        $result = new CropVariantsNormalizer()->normalize(null);

        self::assertSame(['default'], array_keys($result));
        self::assertSame('NaN', $result['default']['selectedRatio']);
        self::assertSame(['16:9', '3:2', '4:3', '1:1', 'NaN'], array_keys($result['default']['allowedAspectRatios']));
    }

    #[Test]
    public function normalizeCompletesPartiallyConfiguredDefaultCropVariant(): void
    {
        $result = new CropVariantsNormalizer()->normalize([
            'default' => [
                'selectedRatio' => '16:9',
            ],
        ]);

        $defaultCropVariant = $result['default'];
        self::assertSame('16:9', $defaultCropVariant['selectedRatio']);
        self::assertSame(['16:9', '3:2', '4:3', '1:1', 'NaN'], array_keys($defaultCropVariant['allowedAspectRatios']));
        self::assertSame('LLL:EXT:core/Resources/Private/Language/locallang_wizards.xlf:imwizard.crop_variant.default', $defaultCropVariant['title']);
        self::assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0], $defaultCropVariant['cropArea']);
    }

    #[Test]
    public function normalizeKeepsCustomAspectRatiosOfDefaultCropVariant(): void
    {
        $result = new CropVariantsNormalizer()->normalize([
            'default' => [
                'allowedAspectRatios' => [
                    '2:1' => [
                        'title' => '2:1',
                        'value' => 2.0,
                    ],
                ],
                'selectedRatio' => '2:1',
            ],
        ]);

        self::assertSame(['2:1'], array_keys($result['default']['allowedAspectRatios']));
    }

    #[Test]
    public function normalizeDoesNotAddDefaultCropVariantToCustomCropVariants(): void
    {
        $result = new CropVariantsNormalizer()->normalize([
            'mobile' => [
                'title' => 'Mobile',
                'allowedAspectRatios' => [
                    '1:1' => [
                        'title' => '1:1',
                        'value' => 1.0,
                    ],
                ],
            ],
        ]);

        self::assertSame(['mobile'], array_keys($result));
        self::assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0], $result['mobile']['cropArea']);
    }

    #[Test]
    public function normalizeRemovesDisabledCropVariantsAndAspectRatiosAndPreparesAspectRatioIds(): void
    {
        $result = new CropVariantsNormalizer()->normalize([
            'desktop' => [
                'allowedAspectRatios' => [
                    '16:9' => [
                        'title' => '16:9',
                        'value' => 16 / 9,
                    ],
                    '1.5' => [
                        'title' => '3:2',
                        'value' => 1.5,
                    ],
                    '4:3' => [
                        'title' => '4:3',
                        'value' => 4 / 3,
                        'disabled' => true,
                    ],
                ],
            ],
            'mobile' => [
                'disabled' => true,
            ],
        ]);

        self::assertSame(['desktop'], array_keys($result));
        self::assertSame(['16:9', '1_5'], array_keys($result['desktop']['allowedAspectRatios']));
    }

    #[Test]
    public function normalizeThrowsExceptionIfCropVariantsAreNoArray(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1485377267);
        new CropVariantsNormalizer()->normalize('default');
    }

    #[Test]
    public function normalizeThrowsExceptionIfCropVariantHasNoAspectRatios(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1620147893);
        new CropVariantsNormalizer()->normalize(['mobile' => ['title' => 'Mobile']]);
    }
}
