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

namespace TYPO3\CMS\Core\Tests\Functional\Resource;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Imaging\GraphicalFunctions;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ProcessedFileTest extends FunctionalTestCase
{
    private const string TEST_IMAGE = 'fileadmin/ProcessedFileTest.jpg';

    /**
     * @var array<string, non-empty-string>
     */
    protected array $pathsToProvideInTestInstance = [
        'typo3/sysext/core/Tests/Functional/Resource/Fixtures/ProcessedFileTest.jpg' => 'fileadmin/ProcessedFileTest.jpg',
        'typo3/sysext/core/Tests/Functional/Resource/Fixtures/ProcessedFileTest.txt' => 'fileadmin/ProcessedFileTest.txt',
        'typo3/sysext/core/Tests/Functional/Imaging/Fixtures/file.jpg' => 'fileadmin/preview.jpg',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function processedFileArrayCanBeSerialized(): void
    {
        $resourceFactory = $this->get(ResourceFactory::class);
        $originalFile = $resourceFactory->retrieveFileOrFolderObject(self::TEST_IMAGE);
        $someProcessedFile = new ProcessedFile(
            $originalFile,
            ProcessedFile::CONTEXT_IMAGECROPSCALEMASK,
            []
        );
        $processedFile = new ProcessedFile(
            $originalFile,
            ProcessedFile::CONTEXT_IMAGECROPSCALEMASK,
            [
                'width' => '2000c',
                'height' => '300c-60',
                'm' => [
                    'bgImg' => $someProcessedFile,
                    'mask' => $someProcessedFile,
                ],
            ],
        );
        $array = $processedFile->toArray();
        self::assertSame($array, unserialize(serialize($array), ['allowed_classes' => false]));
    }

    #[Test]
    public function previewOfNonImageFileUsesStaticSvgPlaceholder(): void
    {
        $resourceFactory = $this->get(ResourceFactory::class);
        $originalFile = $resourceFactory->retrieveFileOrFolderObject('fileadmin/ProcessedFileTest.txt');
        self::assertInstanceOf(File::class, $originalFile);
        $processedFile = $originalFile->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, ['width' => 64, 'height' => 64]);
        self::assertTrue($processedFile->isProcessed());
        self::assertSame('svg', $processedFile->getExtension());
        self::assertFileEquals(
            GeneralUtility::getFileAbsFileName('EXT:core/Resources/Public/Images/PreviewNotAvailable.svg'),
            $processedFile->getForLocalProcessing(false)
        );
        self::assertSame(64, (int)$processedFile->getProperty('width'));
        self::assertSame(64, (int)$processedFile->getProperty('height'));
    }

    #[Test]
    public function reprocessedFileInBackendContextIsNotMarkedAsDeleted(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $configuration = ['width' => 100, 'height' => 60];
        $originalFile = $this->retrieveTestImage();
        $processedFile = $originalFile->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, $configuration);
        self::assertFalse($processedFile->usesOriginalFile());
        self::assertTrue($processedFile->exists());

        // Original file is changed outside the current request, invalidating the processed file
        $originalFile->setContents((string)file_get_contents(__DIR__ . '/../Utility/File/Fixtures/temp.jpg'));

        // Reprocessing in backend context defers the image processing to a separate HTTP endpoint
        $GLOBALS['TYPO3_REQUEST'] = $this->createBackendRequest();
        $reprocessedFile = $originalFile->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, $configuration);
        self::assertFalse($reprocessedFile->isDeleted());
        self::assertNotEmpty($reprocessedFile->getForLocalProcessing(false));
    }

    #[Test]
    public function reprocessedFileFallingBackToOriginalFileIsNotMarkedAsDeleted(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $configuration = ['width' => 100, 'height' => 60];
        $originalFile = $this->retrieveTestImage();
        $processedFile = $originalFile->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, $configuration);
        self::assertFalse($processedFile->usesOriginalFile());
        self::assertTrue($processedFile->exists());

        // Original file is replaced with an image smaller than the requested preview size,
        // so reprocessing decides to use the original file as-is
        $originalFile->setContents((string)file_get_contents(__DIR__ . '/../Utility/File/Fixtures/temp.jpg'));

        $reprocessedFile = $originalFile->process(ProcessedFile::CONTEXT_IMAGEPREVIEW, $configuration);
        self::assertTrue($reprocessedFile->usesOriginalFile());
        self::assertFalse($reprocessedFile->isDeleted());
        self::assertNotEmpty($reprocessedFile->getForLocalProcessing(false));
    }

    #[Test]
    public function maskingAnImageLeavesNoTemporaryCopiesOfTheMaskImages(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        if (!$this->get(GraphicalFunctions::class)->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }
        $originalFile = $this->retrieveTestImage();
        $maskImage = $this->get(ResourceFactory::class)->retrieveFileOrFolderObject(self::TEST_IMAGE);
        self::assertInstanceOf(File::class, $maskImage);
        $temporaryFilePattern = Environment::getVarPath() . '/transient/fal-tempfile-*';
        $temporaryFilesBefore = glob($temporaryFilePattern) ?: [];

        $originalFile->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, [
            'width' => '50c',
            'height' => '50c',
            'maskImages' => [
                'maskImage' => $maskImage,
                'backgroundImage' => $maskImage,
            ],
        ]);

        self::assertSame([], array_values(array_diff(glob($temporaryFilePattern) ?: [], $temporaryFilesBefore)));
    }

    #[Test]
    public function maskingAnImageReturnsTheMaskedImage(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        if (!$this->get(GraphicalFunctions::class)->isProcessingEnabled()) {
            self::markTestSkipped('Image processor (ImageMagick/GraphicsMagick) is not enabled.');
        }
        // A black mask hides the whole image, only the background remains
        $processedFile = $this->retrieveTestImage()->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, [
            'width' => '50c',
            'height' => '50c',
            'maskImages' => [
                'maskImage' => $this->createSingleColorImage('mask.png', 0, 0, 0),
                'backgroundImage' => $this->createSingleColorImage('background.png', 255, 0, 0),
            ],
        ]);

        $image = imagecreatefromstring($processedFile->getContents());
        self::assertInstanceOf(\GdImage::class, $image);
        $color = imagecolorsforindex($image, imagecolorat($image, 25, 25));
        self::assertGreaterThan(240, $color['red']);
        self::assertLessThan(15, $color['green']);
        self::assertLessThan(15, $color['blue']);
    }

    private function createSingleColorImage(string $name, int $red, int $green, int $blue): File
    {
        $image = imagecreatetruecolor(50, 50);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
        imagepng($image, Environment::getPublicPath() . '/fileadmin/' . $name);
        $file = $this->get(ResourceFactory::class)->retrieveFileOrFolderObject('fileadmin/' . $name);
        self::assertInstanceOf(File::class, $file);
        return $file;
    }

    /**
     * The file system of the test instance is shared between the tests of this class,
     * so the image content is restored explicitly to make each test self-contained.
     */
    private function retrieveTestImage(): File
    {
        $file = $this->get(ResourceFactory::class)->retrieveFileOrFolderObject('fileadmin/preview.jpg');
        self::assertInstanceOf(File::class, $file);
        $file->setContents((string)file_get_contents(__DIR__ . '/../Imaging/Fixtures/file.jpg'));
        return $file;
    }

    private function createBackendRequest(): ServerRequest
    {
        $request = new ServerRequest('https://example.com/typo3/index.php')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
