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

namespace TYPO3\CMS\Core\Tests\Functional\Imaging\ImageManipulation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Imaging\ImageManipulation\FileReferenceCropResolver;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileReferenceCropResolverTest extends FunctionalTestCase
{
    private const SIXTEEN_TO_NINE = [
        'default' => [
            'selectedRatio' => '16:9',
        ],
    ];

    private const MOBILE = [
        'mobile' => [
            'title' => 'Mobile',
            'allowedAspectRatios' => [
                '1:1' => [
                    'title' => '1:1',
                    'value' => 1.0,
                ],
            ],
            'selectedRatio' => '1:1',
        ],
    ];

    #[Test]
    public function createInitialCropValueReturnsFullImageForDefaultCropVariant(): void
    {
        $result = $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic');

        self::assertEquals(
            ['default' => ['cropArea' => ['x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0], 'selectedRatio' => 'NaN', 'focusArea' => null, 'excludeFromSync' => false]],
            json_decode($result, true)
        );
    }

    #[Test]
    public function createInitialCropValueAppliesSelectedRatioOfOverrideChildTca(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = self::SIXTEEN_TO_NINE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $result = $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic');

        self::assertEquals(
            ['x' => 0.0, 'y' => 0.125, 'width' => 1.0, 'height' => 0.75],
            json_decode($result, true)['default']['cropArea']
        );
        self::assertSame('16:9', json_decode($result, true)['default']['selectedRatio']);
    }

    #[Test]
    public function createInitialCropValueAppliesOverrideChildTcaOfRecordType(): void
    {
        $GLOBALS['TCA']['tt_content']['types']['textpic']['columnsOverrides']['image']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = self::MOBILE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $subject = $this->get(FileReferenceCropResolver::class);

        self::assertEquals(
            ['x' => 0.125, 'y' => 0.0, 'width' => 0.75, 'height' => 1.0],
            json_decode($subject->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic'), true)['mobile']['cropArea']
        );
        self::assertSame(['default'], array_keys(json_decode($subject->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'image'), true)));
        self::assertSame(['default'], array_keys(json_decode($subject->createInitialCropValue($this->createImage(), 'tt_content', 'image'), true)));
    }

    #[Test]
    public function createInitialCropValueAppliesColumnsOverridesOfFileTypeInOverrideChildTca(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = self::SIXTEEN_TO_NINE;
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['types'][FileType::IMAGE->value]['columnsOverrides']['crop']['config']['cropVariants'] = self::MOBILE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $result = $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic');

        self::assertSame(['default', 'mobile'], array_keys(json_decode($result, true)));
        self::assertSame('16:9', json_decode($result, true)['default']['selectedRatio']);
        self::assertSame('1:1', json_decode($result, true)['mobile']['selectedRatio']);
    }

    #[Test]
    public function createInitialCropValueAppliesColumnsOverridesOfFileReferenceFileType(): void
    {
        $GLOBALS['TCA']['sys_file_reference']['types'][FileType::IMAGE->value]['columnsOverrides']['crop']['config']['cropVariants'] = self::MOBILE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $result = $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic');

        self::assertSame(['mobile'], array_keys(json_decode($result, true)));
        self::assertEquals(
            ['x' => 0.125, 'y' => 0.0, 'width' => 0.75, 'height' => 1.0],
            json_decode($result, true)['mobile']['cropArea']
        );
    }

    #[Test]
    public function resolveCropVariantsReturnsNormalizedCropVariantsOfOverrideChildTca(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = self::MOBILE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $subject = $this->get(FileReferenceCropResolver::class);

        $cropVariants = $subject->resolveCropVariants($this->createImage(), 'tt_content', 'image', 'textpic');

        self::assertSame(['mobile'], array_keys($cropVariants));
        self::assertSame('1:1', $cropVariants['mobile']['selectedRatio']);
        self::assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 1.0, 'height' => 1.0], $cropVariants['mobile']['cropArea']);
    }

    #[Test]
    public function createInitialCropValueReturnsEmptyStringForFileWithoutDimensions(): void
    {
        $file = new File(['uid' => 1, 'name' => 'document.pdf', 'type' => FileType::APPLICATION->value, 'width' => 0, 'height' => 0], self::createStub(ResourceStorage::class));

        self::assertSame('', $this->get(FileReferenceCropResolver::class)->createInitialCropValue($file, 'tt_content', 'image', 'textpic'));
    }

    #[Test]
    public function createInitialCropValueReturnsEmptyStringForFileTypeWithoutCropField(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = self::SIXTEEN_TO_NINE;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        self::assertSame('', $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createPdf(), 'tt_content', 'image', 'textpic'));
    }

    #[Test]
    public function createInitialCropValueRespectsShowitemOfFileTypeInOverrideChildTca(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['types'][FileType::APPLICATION->value]['showitem'] = '--palette--;;imageoverlayPalette';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $result = $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createPdf(), 'tt_content', 'image', 'textpic');

        self::assertSame(['default'], array_keys(json_decode($result, true)));
    }

    #[Test]
    public function createInitialCropValueReturnsEmptyStringForFileExtensionNotAllowedByCropField(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['allowedExtensions'] = 'png';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        self::assertSame('', $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic'));
    }

    #[Test]
    public function createInitialCropValueReturnsEmptyStringForReadOnlyCropField(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['image']['config']['overrideChildTca']['columns']['crop']['config']['readOnly'] = true;
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        self::assertSame('', $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'image', 'textpic'));
    }

    #[Test]
    public function createInitialCropValueThrowsExceptionForFieldThatIsNoFileField(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1796829865);

        $this->get(FileReferenceCropResolver::class)->createInitialCropValue($this->createImage(), 'tt_content', 'header', 'textpic');
    }

    private function createImage(): File
    {
        return new File(
            ['uid' => 1, 'name' => 'photo.jpg', 'type' => FileType::IMAGE->value, 'width' => 1600, 'height' => 1200],
            self::createStub(ResourceStorage::class)
        );
    }

    private function createPdf(): File
    {
        return new File(
            ['uid' => 1, 'name' => 'document.pdf', 'type' => FileType::APPLICATION->value, 'width' => 1600, 'height' => 1200],
            self::createStub(ResourceStorage::class)
        );
    }
}
