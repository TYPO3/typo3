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

namespace TYPO3\CMS\Core\Tests\Functional\Imaging;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Imaging\GraphicalFunctions;
use TYPO3\CMS\Core\Imaging\ImageManipulation\Area;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional tests for GraphicalFunctions::resize(), focusing on crop handling
 * and dimension rounding when crop areas carry fractional pixel values.
 */
final class GraphicalFunctionsResizeTest extends FunctionalTestCase
{
    // Dimensions of the PNG fixture image used by all tests in this class.
    private const int FIXTURE_IMAGE_WIDTH = 640;
    private const int FIXTURE_IMAGE_HEIGHT = 480;

    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/core/Tests/Functional/Imaging/Fixtures/GraphicalFunctionsResize.png' => 'fileadmin/user_upload/GraphicalFunctionsResize.png',
        'typo3/sysext/core/Tests/Functional/Imaging/Fixtures/GraphicalFunctionsResize.heic' => 'fileadmin/user_upload/GraphicalFunctionsResize.heic',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/GraphicalFunctionsResizeTest.csv');
    }

    /**
     * @return array<string, array{fileReferenceUid: int, expectedWidth: int, expectedHeight: int}>
     */
    public static function resizeWithCropFromFileReferenceDataProvider(): array
    {
        return [
            // Relative crop 0.5 × 0.5 on a 640×480 image yields an exact 320×240 crop area,
            // which must be returned as clean integer output dimensions.
            'clean integer crop dimensions produce exact pixel output' => [
                'fileReferenceUid' => 1,
                'expectedWidth' => 320,
                'expectedHeight' => 240,
            ],
            // Relative crop 0.5086612656 × 0.0029166667 on a 640×480 image yields an absolute
            // crop area of approximately 325.54321 × 1.4 pixels — a scenario analogous to the
            // extreme floating-point values (e.g. 325.54321 × 1.14e-13) that can arise when
            // relative crop coordinates are converted to absolute pixel dimensions.
            // The fractional width rounds up to 326 and the sub-pixel height must be rounded
            // to at least 1, yielding a 326×1 output.
            'fractional crop dimensions are rounded to nearest integer with minimum of 1px' => [
                'fileReferenceUid' => 2,
                'expectedWidth' => 326,
                'expectedHeight' => 1,
            ],
            // Relative x-offset 1.78125e-16 on a 640-pixel-wide image yields the absolute offset
            // 640 × 1.78125e-16 = 1.14e-13, which PHP serialises to the string "1.14E-13" (scientific
            // notation) when it is interpolated into the ImageMagick crop geometry string.
            // This exercises the code path where at least one dimension in the -crop argument
            // carries an E-notation exponent, and verifies that the output dimensions are still
            // computed correctly (326×240).
            'sub-pixel x-offset serialised to scientific notation does not corrupt output dimensions' => [
                'fileReferenceUid' => 3,
                'expectedWidth' => 326,
                'expectedHeight' => 240,
            ],
        ];
    }

    #[DataProvider('resizeWithCropFromFileReferenceDataProvider')]
    #[Test]
    public function resizeWithCropFromFileReferenceReturnsExpectedDimensions(
        int $fileReferenceUid,
        int $expectedWidth,
        int $expectedHeight
    ): void {
        $graphicalFunctions = $this->get(GraphicalFunctions::class);
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/GraphicalFunctionsResize.png';

        $row = $this->getConnectionPool()
            ->getConnectionForTable('sys_file_reference')
            ->select(['crop'], 'sys_file_reference', ['uid' => $fileReferenceUid])
            ->fetchAssociative();

        // Parse the sys_file_reference crop string and convert the relative crop area
        // (stored as 0–1 fractions) to absolute pixel coordinates for the fixture image.
        $relativeArea = CropVariantCollection::create((string)($row['crop'] ?? ''))->getCropArea('default');
        $absoluteArea = new Area(
            $relativeArea->getOffsetLeft() * self::FIXTURE_IMAGE_WIDTH,
            $relativeArea->getOffsetTop() * self::FIXTURE_IMAGE_HEIGHT,
            $relativeArea->getWidth() * self::FIXTURE_IMAGE_WIDTH,
            $relativeArea->getHeight() * self::FIXTURE_IMAGE_HEIGHT,
        );

        $result = $graphicalFunctions->resize($sourceFile, 'png', 0, 0, '', ['crop' => $absoluteArea]);

        self::assertNotNull($result);
        self::assertSame($expectedWidth, $result->getWidth());
        self::assertSame($expectedHeight, $result->getHeight());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function resizeReturnsOriginalFileIfNothingChangesDataProvider(): array
    {
        return [
            'lowercase extension' => ['GraphicalFunctionsResize.png'],
            'uppercase extension' => ['GraphicalFunctionsResizeUppercase.PNG'],
        ];
    }

    #[DataProvider('resizeReturnsOriginalFileIfNothingChangesDataProvider')]
    #[Test]
    public function resizeReturnsOriginalFileIfNothingChanges(string $fileName): void
    {
        $graphicalFunctions = $this->get(GraphicalFunctions::class);
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/' . $fileName;
        copy(__DIR__ . '/Fixtures/GraphicalFunctionsResize.png', $sourceFile);

        $result = $graphicalFunctions->resize(
            $sourceFile,
            'png',
            (string)self::FIXTURE_IMAGE_WIDTH,
            (string)self::FIXTURE_IMAGE_HEIGHT
        );

        self::assertNotNull($result);
        self::assertSame(realpath($sourceFile), realpath($result->getRealPath()));
    }

    /**
     * @return array<string, array{sharpen: bool, targetFileExtension: string, width: int, additionalParameters: string, expectSharpening: bool}>
     */
    public static function resizeSharpensOnlyScaledDownLossyImagesDataProvider(): array
    {
        return [
            'scaled down to jpg' => [
                'sharpen' => true,
                'targetFileExtension' => 'jpg',
                'width' => 320,
                'additionalParameters' => '',
                'expectSharpening' => true,
            ],
            'scaled down to webp' => [
                'sharpen' => true,
                'targetFileExtension' => 'webp',
                'width' => 320,
                'additionalParameters' => '',
                'expectSharpening' => true,
            ],
            'scaled up to jpg' => [
                'sharpen' => true,
                'targetFileExtension' => 'jpg',
                'width' => 1280,
                'additionalParameters' => '',
                'expectSharpening' => false,
            ],
            'scaled down to png' => [
                'sharpen' => true,
                'targetFileExtension' => 'png',
                'width' => 320,
                'additionalParameters' => '',
                'expectSharpening' => false,
            ],
            'scaled down to jpg with own parameters' => [
                'sharpen' => true,
                'targetFileExtension' => 'jpg',
                'width' => 320,
                'additionalParameters' => '-quality 70',
                'expectSharpening' => false,
            ],
            'scaled down to jpg with sharpen disabled' => [
                'sharpen' => false,
                'targetFileExtension' => 'jpg',
                'width' => 320,
                'additionalParameters' => '',
                'expectSharpening' => false,
            ],
        ];
    }

    #[DataProvider('resizeSharpensOnlyScaledDownLossyImagesDataProvider')]
    #[Test]
    public function resizeSharpensOnlyScaledDownLossyImages(
        bool $sharpen,
        string $targetFileExtension,
        int $width,
        string $additionalParameters,
        bool $expectSharpening
    ): void {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['sharpen'] = $sharpen;
        $graphicalFunctions = new GraphicalFunctions();
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/GraphicalFunctionsResize.png';
        $result = $graphicalFunctions->resize($sourceFile, $targetFileExtension, (string)$width, '', $additionalParameters, [], true);

        self::assertNotNull($result);
        self::assertSame($width, $result->getWidth());
        $command = end($graphicalFunctions->IM_commands)[1];
        if ($expectSharpening) {
            self::assertStringContainsString(' -unsharp 1x2+0.25+0 ', $command);
        } else {
            self::assertStringNotContainsString(' -unsharp ', $command);
            self::assertStringNotContainsString(' -sharpen ', $command);
        }
    }

    #[Test]
    public function resizeToWebFormatConvertsHeicSourceToDefaultFormat(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'] .= ',heic,heif';
        $graphicalFunctions = new GraphicalFunctions();
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/GraphicalFunctionsResize.heic';
        $result = $graphicalFunctions->resize($sourceFile, 'web', '320', '', '', [], true);

        self::assertNotNull($result);
        self::assertSame('png', $result->getExtension());
        self::assertSame(320, $result->getWidth());
    }

    #[Test]
    public function resizeToHeicFallsBackToDefaultFormatIfHeicCannotBeWritten(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'] .= ',heic,heif';
        $graphicalFunctions = new GraphicalFunctions();
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }
        if ($graphicalFunctions->heicSupportAvailable()) {
            self::markTestSkipped('Image processor can write HEIC files.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/GraphicalFunctionsResize.png';
        $result = $graphicalFunctions->resize($sourceFile, 'heic', '320', '', '', [], true);

        self::assertNotNull($result);
        self::assertSame('png', $result->getExtension());
    }

    #[Test]
    public function resizeToHeicAppliesConfiguredQuality(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'] .= ',heic,heif';
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['heic_quality'] = 42;
        $graphicalFunctions = new GraphicalFunctions();
        if (!$graphicalFunctions->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }
        if (!$graphicalFunctions->heicSupportAvailable()) {
            self::markTestSkipped('Image processor cannot write HEIC files.');
        }

        $sourceFile = Environment::getPublicPath() . '/fileadmin/user_upload/GraphicalFunctionsResize.png';
        $result = $graphicalFunctions->resize($sourceFile, 'heic', '320', '', '', [], true);

        self::assertNotNull($result);
        self::assertSame('heic', $result->getExtension());
        self::assertStringContainsString(' -quality 42 ', end($graphicalFunctions->IM_commands)[1]);
    }

    #[Test]
    public function failedResizeReturnsNoResultAndLeavesNoEmptyFile(): void
    {
        $sourceFile = $this->createImageExceedingWebpSizeLimit();
        $filesBefore = glob(Environment::getPublicPath() . '/typo3temp/assets/images/*') ?: [];

        self::assertNull($this->get(GraphicalFunctions::class)->resize($sourceFile, 'webp'));
        self::assertSame($filesBefore, glob(Environment::getPublicPath() . '/typo3temp/assets/images/*') ?: []);
    }

    #[Test]
    public function failedCombineLeavesNoEmptyFile(): void
    {
        $sourceFile = $this->createImageExceedingWebpSizeLimit();
        $outputFile = Environment::getPublicPath() . '/typo3temp/combined.webp';

        $this->get(GraphicalFunctions::class)->combineExec($sourceFile, $sourceFile, $sourceFile, $outputFile);

        self::assertFileDoesNotExist($outputFile);
    }

    /**
     * libwebp can not write images larger than 16383px, ImageMagick and
     * GraphicsMagick leave an empty target file behind in this case.
     */
    private function createImageExceedingWebpSizeLimit(): string
    {
        $fileName = Environment::getPublicPath() . '/fileadmin/user_upload/wide.png';
        imagepng(imagecreatetruecolor(17000, 2), $fileName);
        return $fileName;
    }
}
