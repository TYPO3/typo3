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

namespace TYPO3\CMS\Install\Tests\Unit\Configuration\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ConfigurationManager;
use TYPO3\CMS\Install\Configuration\Image\AbstractImagePreset;
use TYPO3\CMS\Install\Configuration\Image\GraphicsMagickPreset;
use TYPO3\CMS\Install\Configuration\Image\ImageMagick6Preset;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ImagePresetTest extends UnitTestCase
{
    private string $allowedDirectory;

    /**
     * @var list<string>
     */
    private array $warnings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowedDirectory = dirname(__DIR__, 7) . '/typo3temp/var/tests/image-preset-' . bin2hex(random_bytes(8)) . '/';
        mkdir($this->allowedDirectory, 0777, true);
        $this->testFilesToDelete[] = $this->allowedDirectory;
    }

    public static function presetClassDataProvider(): array
    {
        return [
            'GraphicsMagick' => [GraphicsMagickPreset::class],
            'ImageMagick' => [ImageMagick6Preset::class],
        ];
    }

    public static function presetDataProvider(): array
    {
        return [
            'GraphicsMagick' => [
                GraphicsMagickPreset::class,
                'gm',
                'GraphicsMagick 1.3.45 2024-08-27 Q16 http://www.GraphicsMagick.org/',
            ],
            'ImageMagick' => [
                ImageMagick6Preset::class,
                'identify',
                'Version: ImageMagick 6.9.12-98 Q16 x86_64 18038 https://legacy.imagemagick.org',
            ],
        ];
    }

    /**
     * @param class-string<AbstractImagePreset> $presetClass
     */
    #[Test]
    #[DataProvider('presetClassDataProvider')]
    #[RunInSeparateProcess]
    public function isAvailableSkipsSearchPathsOutsideOpenBasedir(string $presetClass): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_path'] = dirname(__DIR__, 7) . '/../';
        $subject = new $presetClass(self::createStub(ConfigurationManager::class));
        $this->restrictOpenBasedir();

        self::assertFalse($this->callAndRecordWarnings(static fn(): bool => $subject->isAvailable()));
        self::assertSame([], $this->warnings);
    }

    /**
     * @param class-string<AbstractImagePreset> $presetClass
     */
    #[Test]
    #[DataProvider('presetDataProvider')]
    #[RunInSeparateProcess]
    public function isAvailableFindsExecutableInsideOpenBasedir(string $presetClass, string $executable, string $versionOutput): void
    {
        $this->createExecutable($executable, $versionOutput);
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_path'] = $this->allowedDirectory;
        $subject = new $presetClass(self::createStub(ConfigurationManager::class));
        $this->restrictOpenBasedir();

        self::assertTrue($this->callAndRecordWarnings(static fn(): bool => $subject->isAvailable()));
        self::assertSame([], $this->warnings);
        self::assertSame($this->allowedDirectory, $subject->getFoundPath());
    }

    /**
     * @param class-string<AbstractImagePreset> $presetClass
     */
    #[Test]
    #[DataProvider('presetDataProvider')]
    #[RunInSeparateProcess]
    public function isAvailableFindsExecutableInRelativePathResolvingIntoOpenBasedir(string $presetClass, string $executable, string $versionOutput): void
    {
        $this->createExecutable($executable, $versionOutput);
        chdir(dirname($this->allowedDirectory));
        $relativePath = basename($this->allowedDirectory) . '/';
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_path'] = $relativePath;
        $subject = new $presetClass(self::createStub(ConfigurationManager::class));
        $this->restrictOpenBasedir();

        self::assertTrue($this->callAndRecordWarnings(static fn(): bool => $subject->isAvailable()));
        self::assertSame([], $this->warnings);
        self::assertSame($relativePath, $subject->getFoundPath());
    }

    /**
     * @param class-string<AbstractImagePreset> $presetClass
     */
    #[Test]
    #[DataProvider('presetClassDataProvider')]
    #[RunInSeparateProcess]
    public function isAvailableSkipsSymlinkedExecutableResolvingOutsideOpenBasedir(string $presetClass): void
    {
        symlink('/bin/sh', $this->allowedDirectory . 'gm');
        symlink('/bin/sh', $this->allowedDirectory . 'identify');
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_path'] = $this->allowedDirectory;
        $subject = new $presetClass(self::createStub(ConfigurationManager::class));
        $this->restrictOpenBasedir();

        try {
            self::assertFalse($this->callAndRecordWarnings(static fn(): bool => $subject->isAvailable()));
            self::assertSame([], $this->warnings);
        } finally {
            // PHP refuses to remove links leaving open_basedir, the shell does not
            exec('rm ' . escapeshellarg($this->allowedDirectory . 'gm') . ' ' . escapeshellarg($this->allowedDirectory . 'identify'));
        }
    }

    private function createExecutable(string $executable, string $versionOutput): void
    {
        file_put_contents($this->allowedDirectory . $executable, "#!/bin/sh\necho '" . $versionOutput . "'\n");
        chmod($this->allowedDirectory . $executable, 0755);
    }

    private function restrictOpenBasedir(): void
    {
        ini_set('open_basedir', implode(PATH_SEPARATOR, [dirname(__DIR__, 7), sys_get_temp_dir()]));
    }

    private function callAndRecordWarnings(\Closure $callable): mixed
    {
        $errorReporting = error_reporting(E_ALL);
        set_error_handler(function (int $severity, string $message): bool {
            if (error_reporting() & $severity) {
                $this->warnings[] = $message;
            }
            return true;
        });
        try {
            return $callable();
        } finally {
            restore_error_handler();
            error_reporting($errorReporting);
        }
    }
}
