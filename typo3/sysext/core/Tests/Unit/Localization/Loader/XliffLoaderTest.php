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

namespace TYPO3\CMS\Core\Tests\Unit\Localization\Loader;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\Loader\XliffLoader;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class XliffLoaderTest extends UnitTestCase
{
    public static function canLoadXliffDataProvider(): \Generator
    {
        yield 'Can load default language (XLIFF 1.2)' => [
            'languageKey' => 'en',
            'fixture' => 'locallang.xlf',
            'expectedMessages' => [
                'label1' => 'This is label #1',
                'label2' => 'This is label #2',
                'label3' => 'This is label #3',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load French translation with approved only (XLIFF 1.2)' => [
            'languageKey' => 'fr',
            'fixture' => 'fr.locallang.xlf',
            'expectedMessages' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2 [approved]',
            ],
            'requireApprovedLocalizations' => true,
        ];
        yield 'Can load French translation with non-approved (XLIFF 1.2)' => [
            'languageKey' => 'fr',
            'fixture' => 'fr.locallang.xlf',
            'expectedMessages' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2 [approved]',
                'label3' => 'Voici la libellule n° 3 [not approved]',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load default language (XLIFF 2.0)' => [
            'languageKey' => 'en',
            'fixture' => 'locallang-v2.xlf',
            'expectedMessages' => [
                'label1' => 'This is label #1',
                'label2' => 'This is label #2',
                'label3' => 'This is label #3',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load French translation with approved only (XLIFF 2.0)' => [
            'languageKey' => 'fr',
            'fixture' => 'fr.locallang-v2.xlf',
            'expectedMessages' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2 [approved]',
            ],
            'requireApprovedLocalizations' => true,
        ];
        yield 'Can load French translation with non-approved (XLIFF 2.0)' => [
            'languageKey' => 'fr',
            'fixture' => 'fr.locallang-v2.xlf',
            'expectedMessages' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2 [approved]',
                'label3' => 'Voici la libellule n° 3 [not approved]',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load German translation with approved only (XLIFF 2.0)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
            ],
            'requireApprovedLocalizations' => true,
        ];
        yield 'Can load German translation with non-approved (XLIFF 2.0)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
                'label3' => 'Das ist Kennung Nummer 3 [not approved]',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load German translation without trgLang attribute having source tags only and approved only (XLIFF 2.0)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2--original_without_targets.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
                /*
                 * @todo: For "original XLIFF" files without "trgLang" attribute and with "source" tags only:
                 *        There is no concept of "translation approval" by unit in place. Remove following line, when implemented.
                 */
                'label3' => 'Das ist Kennung Nummer 3 [not approved]',
            ],
            'requireApprovedLocalizations' => true,
        ];
        yield 'Can load German translation without trgLang attribute having source tags only and non-approved (XLIFF 2.0)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2--original_without_targets.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
                'label3' => 'Das ist Kennung Nummer 3 [not approved]',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load German translation with trgLang attribute having target tags only and approved only (XLIFF 2.0 - invalid)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2--invalid_without_sources.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
            ],
            'requireApprovedLocalizations' => true,
        ];
        yield 'Can load German translation with trgLang attribute having target tags only and non-approved (XLIFF 2.0 - invalid)' => [
            'languageKey' => 'de',
            'fixture' => 'de.locallang-v2--invalid_without_sources.xlf',
            'expectedMessages' => [
                'label1' => 'Das ist Kennung Nummer 1',
                'label2' => 'Das ist Kennung Nummer 2 [approved]',
                'label3' => 'Das ist Kennung Nummer 3 [not approved]',
            ],
            'requireApprovedLocalizations' => false,
        ];
        yield 'Can load default language (XLIFF 2.1)' => [
            'languageKey' => 'en',
            'fixture' => 'locallang-v21.xlf',
            'expectedMessages' => [
                'label1' => 'This is label #1',
                'label2' => 'This is label #2',
            ],
            'requireApprovedLocalizations' => false,
        ];
    }

    #[DataProvider('canLoadXliffDataProvider')]
    #[Test]
    public function canLoadXliff(string $languageKey, string $fixture, array $expectedMessages, bool $requireApprovedLocalizations): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['requireApprovedLocalizations'] = $requireApprovedLocalizations;

        $fixturePath = __DIR__ . '/Fixtures/' . $fixture;
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, $languageKey);

        self::assertEquals($languageKey, $catalogue->getLocale());

        $messages = $catalogue->all('messages');

        foreach ($expectedMessages as $key => $expectedValue) {
            self::assertArrayHasKey($key, $messages, sprintf('Message key "%s" not found', $key));
            self::assertEquals($expectedValue, $messages[$key], sprintf('Message value for "%s" does not match', $key));
        }

        // Ensure no unexpected messages are present
        foreach ($messages as $key => $value) {
            self::assertArrayHasKey($key, $expectedMessages, sprintf('Unexpected message key "%s" found', $key));
        }
    }

    #[Test]
    public function throwsExceptionForNonExistentFile(): void
    {
        $this->expectException(\TYPO3\CMS\Core\Localization\Exception\InvalidXmlFileException::class);

        $subject = new XliffLoader();
        $subject->load('/non/existent/file.xlf', 'en');
    }

    #[Test]
    public function returnsEmptyCatalogueForInvalidXml(): void
    {
        $this->expectException(\TYPO3\CMS\Core\Localization\Exception\InvalidXmlFileException::class);

        $tempFile = GeneralUtility::tempnam('invalid_xlf_');
        $this->testFilesToDelete[] = $tempFile;
        file_put_contents($tempFile, '<?xml version="1.0"?><invalid><unclosed>');

        $subject = new XliffLoader();
        $subject->load($tempFile, 'en');
    }

    #[Test]
    public function canHandleDefaultLanguageWithoutTargets(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // For default language file without target-language attribute having source tags only, source should be used as "target".
        self::assertEquals('This is label #1', $messages['label1']);
        self::assertEquals('This is label #2', $messages['label2']);
        self::assertEquals('This is label #3', $messages['label3']);
    }

    #[Test]
    public function canHandleDefaultLanguageWithDefaultLanguageFileBasedOnNonEnglishWithTargets(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang--based_on_non_english_with_targets.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // For default language file with target-language attribute having source and target tags, target should be used as "target".
        self::assertEquals('This is label #1', $messages['label1']);
        self::assertEquals('This is label #2', $messages['label2']);
        self::assertEquals('This is label #3', $messages['label3']);
    }

    #[Test]
    public function respectsApprovalSettings(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['requireApprovedLocalizations'] = true;

        $fixturePath = __DIR__ . '/Fixtures/fr.locallang.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'fr');

        $messages = $catalogue->all('messages');

        // Only approved translation should be present or not explicitly approved
        self::assertArrayHasKey('label1', $messages);
        self::assertArrayHasKey('label2', $messages);
        self::assertArrayNotHasKey('label3', $messages); // explicitly not approved
    }

    /**
     * @see https://forge.typo3.org/issues/70867
     */
    #[Test]
    public function normalizesWhitespaceWithoutXmlSpacePreserve(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang-whitespace.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // Without xml:space="preserve", whitespace should be normalized
        self::assertEquals('This is a multi-line string.', $messages['multiline.default']);
        self::assertEquals('Multiple spaces here', $messages['spaces.default']);
        self::assertEquals('Indented text with multiple lines and extra spaces', $messages['mixed.default']);
    }

    /**
     * @see https://forge.typo3.org/issues/70867
     */
    #[Test]
    public function preservesWhitespaceWithXmlSpacePreserve(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang-whitespace.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // With xml:space="preserve", whitespace should be kept as-is
        self::assertEquals("This is a\n        multi-line\n        string.", $messages['multiline.preserve']);
        self::assertEquals('Multiple   spaces   here', $messages['spaces.preserve']);
        self::assertEquals("\n          Indented text\n          with multiple lines\n          and   extra   spaces\n        ", $messages['mixed.preserve']);
    }

    /**
     * @see https://forge.typo3.org/issues/70867
     */
    #[Test]
    public function normalizesWhitespaceWithoutXmlSpacePreserveXliff2(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang-whitespace-v2.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // Without xml:space="preserve", whitespace should be normalized
        self::assertEquals('This is a multi-line string.', $messages['multiline.default']);
        self::assertEquals('Multiple spaces here', $messages['spaces.default']);
        self::assertEquals('Indented text with multiple lines and extra spaces', $messages['mixed.default']);
    }

    /**
     * @see https://forge.typo3.org/issues/70867
     */
    #[Test]
    public function preservesWhitespaceWithXmlSpacePreserveXliff2(): void
    {
        $fixturePath = __DIR__ . '/Fixtures/locallang-whitespace-v2.xlf';
        $subject = new XliffLoader();
        $catalogue = $subject->load($fixturePath, 'en');

        $messages = $catalogue->all('messages');

        // With xml:space="preserve", whitespace should be kept as-is
        self::assertEquals("This is a\n        multi-line\n        string.", $messages['multiline.preserve']);
        self::assertEquals('Multiple   spaces   here', $messages['spaces.preserve']);
        self::assertEquals("\n          Indented text\n          with multiple lines\n          and   extra   spaces\n        ", $messages['mixed.preserve']);
    }

    public static function normalizingWhitespaceKeepsMultibyteCharactersIntactDataProvider(): \Generator
    {
        yield 'C' => [['C']];
        yield 'fr_FR.UTF-8' => [['fr_FR.UTF-8', 'fr_FR.utf8', 'fr_FR']];
        yield 'de_DE.UTF-8' => [['de_DE.UTF-8', 'de_DE.utf8', 'de_DE']];
        yield 'en_US.ISO8859-1' => [['en_US.ISO8859-1', 'en_US.ISO-8859-1', 'en_US']];
    }

    /**
     * Bytes 0xA0 and 0x85 are continuation bytes of many UTF-8 characters, which
     * some C libraries (e.g. on macOS) classify as whitespace in non-C locales.
     */
    #[DataProvider('normalizingWhitespaceKeepsMultibyteCharactersIntactDataProvider')]
    #[Test]
    public function normalizingWhitespaceKeepsMultibyteCharactersIntact(array $locales): void
    {
        $subject = new XliffLoader();
        $previousLocale = setlocale(LC_CTYPE, '0');
        setlocale(LC_CTYPE, $locales);
        try {
            $messages = $subject->load(__DIR__ . '/Fixtures/fr.locallang-whitespace-multibyte.xlf', 'fr')->all('messages');
        } finally {
            setlocale(LC_CTYPE, $previousLocale);
        }

        // 0xC3 0xA0 = U+00E0 = "à" (NFC)
        self::assertSame("\xC3\xA0" . ' partir de', $messages['agrave']);
        // 0xC2 0xA0 = U+00A0 = NBSP
        self::assertSame("Bonjour\xC2\xA0!", $messages['nbsp']);
        // 0xC5 0xA0 = U+0160 = "Š"
        self::assertSame("\xC5\xA0" . 'ťastný Привет Ångström', $messages['multiline']);
    }
}
