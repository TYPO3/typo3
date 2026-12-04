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

namespace TYPO3\CMS\Install\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Localization\Parser\XliffParser;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Install\Service\Xliff2Converter;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class Xliff2ConverterTest extends UnitTestCase
{
    #[Test]
    public function convertedFileIsReadByXliffParser(): void
    {
        $file = $this->instancePath() . '/de.locallang.xlf';
        copy(__DIR__ . '/Fixtures/xliff2.locallang.xlf', $file);
        $this->testFilesToDelete[] = $file;
        $original = dirname($file) . '/original.de.locallang.xlf';
        $this->testFilesToDelete[] = $original;

        (new Xliff2Converter())->convertFile($file);

        self::assertFileEquals(__DIR__ . '/Fixtures/xliff2.locallang.xlf', $original);
        self::assertStringContainsString('<!-- Automatically migrated, original file: original.de.locallang.xlf -->', (string)file_get_contents($file));
        // A file name prefixed with the language key is parsed as is
        $labels = (new XliffParser())->getParsedData($file, 'de')['de'];
        self::assertSame(['simple', 'markup', 'plural', 'untranslated'], array_keys($labels));
        self::assertSame('Load previous items', $labels['untranslated'][0]['target']);
        self::assertSame('Mehr Einträge laden', $labels['simple'][0]['target']);
        self::assertSame('<b>Fett</b> & mehr', $labels['markup'][0]['target']);
        self::assertCount(1, $labels['plural']);
        self::assertSame('%d Eintrag', $labels['plural'][0]['target']);
    }

    #[Test]
    public function targetLanguageOfFileElementIsKept(): void
    {
        $file = $this->instancePath() . '/it.locallang.xlf';
        file_put_contents($file, '<?xml version="1.0"?><xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en">'
            . '<file id="f1" target-language="it"><unit id="a"><segment><source>A</source></segment></unit></file></xliff>');
        $this->testFilesToDelete[] = $file;
        $this->testFilesToDelete[] = dirname($file) . '/original.it.locallang.xlf';

        (new Xliff2Converter())->convertFile($file);

        self::assertStringContainsString('target-language="it"', (string)file_get_contents($file));
    }

    #[Test]
    public function xliff12FileIsNotModified(): void
    {
        $file = $this->instancePath() . '/fr.locallang.xlf';
        $content = '<?xml version="1.0"?><xliff version="1.2"><file><body/></file></xliff>';
        file_put_contents($file, $content);
        $this->testFilesToDelete[] = $file;

        (new Xliff2Converter())->convertFile($file);

        self::assertStringEqualsFile($file, $content);
        self::assertFileDoesNotExist(dirname($file) . '/original.fr.locallang.xlf');
    }

    private function instancePath(): string
    {
        $path = Environment::getVarPath() . '/tests';
        GeneralUtility::mkdir_deep($path);
        return $path;
    }
}
