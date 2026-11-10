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

namespace TYPO3\CMS\Core\Tests\Functional\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\NullBackend;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\LocalizationFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LanguageServiceTest extends FunctionalTestCase
{
    // Constants to access the various language files
    private const string LANGUAGE_FILE = 'EXT:test_localization/Resources/Private/Language/locallang.xlf';
    private const string LANGUAGE_FILE__DEFAULT_IS_NON_ENGLISH_WITH_TARGETS = 'EXT:test_localization/Resources/Private/Language/default-with-targets/locallang.xlf';
    private const string LANGUAGE_FILE_XLIFF_2 = 'EXT:test_localization/Resources/Private/Language/messages_2.xlf';
    private const string LANGUAGE_FILE_ICU = 'EXT:test_localization/Resources/Private/Language/locallang_icu.xlf';
    private const string LANGUAGE_FILE_OVERRIDE = 'EXT:test_localization/Resources/Private/Language/locallang_override.xlf';
    private const string LANGUAGE_FILE_OVERRIDE__DEFAULT_WITHOUT_TARGETS = 'EXT:test_localization/Resources/Private/Language/override-without-targets/locallang_override.xlf';
    private const string LANGUAGE_FILE_OVERRIDE_DE = 'EXT:test_localization/Resources/Private/Language/de.locallang_override.xlf';
    private const string LANGUAGE_FILE_OVERRIDE_FR = 'EXT:test_localization/Resources/Private/Language/fr.locallang_override.xlf';
    private const string LANGUAGE_FILE_CORE = 'EXT:core/Resources/Private/Language/locallang_common.xlf';
    private const string LANGUAGE_FILE_CORE_OVERRIDE = 'EXT:test_localization/Resources/Private/Language/locallang_common_override.xlf';
    private const string LANGUAGE_FILE_CORE_OVERRIDE__DEFAULT_WITHOUT_TARGETS = 'EXT:test_localization/Resources/Private/Language/override-without-targets/locallang_common_override.xlf';
    private const string LANGUAGE_FILE_CORE_OVERRIDE_FR = 'EXT:test_localization/Resources/Private/Language/fr.locallang_common_override.xlf';
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_localization',
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_translation_domain',
    ];

    protected bool $initializeDatabase = false;

    protected array $configurationToUseInTestInstance = [
        'LANG' => [
            'resourceOverrides' => [],
        ],
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'l10n' => [
                        'backend' => NullBackend::class,
                    ],
                ],
            ],
        ],
    ];

    #[DataProvider('splitLabelTestDataProvider')]
    #[Test]
    public function splitLabelTest(string $input, string $expected): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('en');
        self::assertEquals($expected, $subject->sL($input));
    }

    public static function splitLabelTestDataProvider(): \Generator
    {
        yield 'String without whitespace' => [
            'Edit content',
            'Edit content',
        ];
        yield 'String with leading whitespace' => [
            '  Edit content',
            '  Edit content',
        ];
        yield 'String with trailing whitespace' => [
            'Edit content   ',
            'Edit content   ',
        ];
        yield 'String with outer whitespace' => [
            '    Edit content   ',
            '    Edit content   ',
        ];
        yield 'String with inner whitespace' => [
            'Edit    content',
            'Edit    content',
        ];
        yield 'String with inner and outer whitespace' => [
            '    Edit    content    ',
            '    Edit    content    ',
        ];
        yield 'String containing the LLL: key' => [
            'You can use LLL: to ...',
            'You can use LLL: to ...',
        ];
        yield 'String starting with the LLL: key' => [
            'LLL: can be used to ...',
            '', // @todo Should this special case be handled to return the input string?
        ];
        yield 'Locallang label without whitespace' => [
            'LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:cm.editcontent',
            'Edit content',
        ];
        yield 'Locallang label with leading whitespace' => [
            '    LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:cm.editcontent',
            'Edit content',
        ];
        yield 'Locallang label with trailing whitespace' => [
            'LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:cm.editcontent    ',
            'Edit content',
        ];
        yield 'Locallang label with outer whitespace' => [
            '    LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:cm.editcontent    ',
            'Edit content',
        ];
        yield 'Locallang label with inner whitespace' => [
            'LLL:    EXT:    core/Resources/Private/Language/locallang_core.xlf:cm.editcontent',
            'Edit content',
        ];
        yield 'Locallang label with inner and outer whitespace' => [
            '    LLL:    EXT:    core/Resources/Private/Language/locallang_core.xlf:cm.editcontent    ',
            'Edit content',
        ];
    }

    private function ensureLocalizationScenarioWorks(string $locale, string $languageFile, array $expectedLabels): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);

        foreach ($expectedLabels as $label => $expectedLabel) {
            self::assertEquals($expectedLabel, $subject->sL(sprintf('LLL:%s:%s', $languageFile, $label)));
        }
    }

    #[DataProvider('ensureVariousLocalizationScenariosWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationScenariosWork(string $locale, array $expectedLabels): void
    {
        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE, $expectedLabels);
    }

    #[DataProvider('ensureVariousLocalizationScenariosWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationScenariosWorkWithDefaultLanguageFileBasedOnNonEnglishWithTargets(string $locale, array $expectedLabels): void
    {
        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE__DEFAULT_IS_NON_ENGLISH_WITH_TARGETS, $expectedLabels);
    }

    public static function ensureVariousLocalizationScenariosWorkDataProvider(): \Generator
    {
        yield 'Can handle localization for native language' => [
            'locale' => 'en',
            'expectedLabels' => [
                'label1' => 'This is label #1',
                'label2' => 'This is label #2',
                'label3' => 'This is label #3',
            ],
        ];
        yield 'Can handle localization for available translation' => [
            'locale' => 'fr',
            'expectedLabels' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2',
                'label3' => 'Ceci est le libellé no. 3',
            ],
        ];
        yield 'Can handle localization for missing translation' => [
            'locale' => 'de',
            'expectedLabels' => [
                'label1' => 'This is label #1',
                'label2' => 'This is label #2',
                'label3' => 'This is label #3',
            ],
        ];
        yield 'Can handle localization with intermediate locale fr for missing translation for locale fr-CA' => [
            'locale' => 'fr-CA',
            'expectedLabels' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2',
                'label3' => 'Ceci est le libellé no. 3',
            ],
        ];
        yield 'Can handle localization with intermediate locale fr for undefined locale fr-ZZ' => [
            'locale' => 'fr-ZZ',
            'expectedLabels' => [
                'label1' => 'Ceci est le libellé no. 1',
                'label2' => 'Ceci est le libellé no. 2',
                'label3' => 'Ceci est le libellé no. 3',
            ],
        ];
    }

    #[DataProvider('ensureVariousLocalizationOverrideScenariosWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationOverrideScenariosWork(string $locale, array $expectedLabels): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['de'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE_DE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['fr'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE_FR;

        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE, $expectedLabels);
    }

    #[DataProvider('ensureVariousLocalizationOverrideScenariosWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationOverrideScenariosWorkWithDefaultOverrideFileWithoutTargets(string $locale, array $expectedLabels): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE__DEFAULT_WITHOUT_TARGETS;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['de'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE_DE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['fr'][self::LANGUAGE_FILE][] = self::LANGUAGE_FILE_OVERRIDE_FR;

        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE, $expectedLabels);
    }

    public static function ensureVariousLocalizationOverrideScenariosWorkDataProvider(): \Generator
    {
        yield 'Can override localization for native translation' => [
            'locale' => 'en',
            'expectedLabels' => [
                'label1' => 'This is my 1st label',
                'label2' => 'This is my 2nd label',
                'label3' => 'This is label #3',
            ],
        ];
        yield 'Can override localization for existing translation' => [
            'locale' => 'fr',
            'expectedLabels' => [
                'label1' => 'Ceci est mon 1er libellé',
                'label2' => 'Ceci est le libellé no. 2',
                'label3' => 'Ceci est mon 3e libellé',
            ],
        ];
        yield 'Can override localization for missing translation' => [
            'locale' => 'de',
            'expectedLabels' => [
                'label1' => 'Das ist Beschriftung 1',
                'label2' => 'Das ist Beschriftung 2',
                'label3' => 'Das ist Beschriftung 3',
            ],
        ];
    }

    #[DataProvider('ensureVariousLocalizationOverrideScenariosForCoreExtensionWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationOverrideScenariosForCoreExtensionWork(string $locale, array $expectedLabels): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'][self::LANGUAGE_FILE_CORE][] = self::LANGUAGE_FILE_CORE_OVERRIDE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['fr'][self::LANGUAGE_FILE_CORE][] = self::LANGUAGE_FILE_CORE_OVERRIDE_FR;

        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE_CORE, $expectedLabels);
    }

    #[DataProvider('ensureVariousLocalizationOverrideScenariosForCoreExtensionWorkDataProvider')]
    #[Test]
    public function ensureVariousLocalizationOverrideScenariosForCoreExtensionWorkWithDefaultOverrideFileWithoutTargetsl(string $locale, array $expectedLabels): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides'][self::LANGUAGE_FILE_CORE][] = self::LANGUAGE_FILE_CORE_OVERRIDE__DEFAULT_WITHOUT_TARGETS;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['fr'][self::LANGUAGE_FILE_CORE][] = self::LANGUAGE_FILE_CORE_OVERRIDE_FR;

        $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE_CORE, $expectedLabels);
    }

    public static function ensureVariousLocalizationOverrideScenariosForCoreExtensionWorkDataProvider(): \Generator
    {
        yield 'Can override localization of core for native locale' => [
            'locale' => 'default',
            'expectedLabels' => [
                'about' => 'Overriden About',
                'help' => 'Overriden Help',
                'ok' => 'Overriden OK',
            ],
        ];
        yield 'Can override localization of core for foreign locale' => [
            'locale' => 'fr',
            'expectedLabels' => [
                'about' => 'A propos',
                'help' => 'Aide',
                'ok' => 'OK',
            ],
        ];
    }

    #[DataProvider('ensureMultiLanguageTranslationInSameContextWorkDataProvider')]
    #[Test]
    public function ensureMultiLanguageTranslationInSameContextWork(array $expectedLabelSet): void
    {
        foreach ($expectedLabelSet as $locale => $expectedLabels) {
            $this->ensureLocalizationScenarioWorks($locale, self::LANGUAGE_FILE, $expectedLabels);
        }
    }

    public static function ensureMultiLanguageTranslationInSameContextWorkDataProvider(): \Generator
    {
        yield 'Multi language translation in same context works with default first' => [
            'expectedLabelSet' => [
                'default' => [
                    'label1' => 'This is label #1',
                    'label2' => 'This is label #2',
                    'label3' => 'This is label #3',
                ],
                'fr' => [
                    'label1' => 'Ceci est le libellé no. 1',
                    'label2' => 'Ceci est le libellé no. 2',
                    'label3' => 'Ceci est le libellé no. 3',
                ],
                'de' => [
                    'label1' => 'This is label #1',
                    'label2' => 'This is label #2',
                    'label3' => 'This is label #3',
                ],
            ],
        ];
        yield 'Multi language translation in same context works with default last' => [
            'expectedLabelSet' => [
                'fr' => [
                    'label1' => 'Ceci est le libellé no. 1',
                    'label2' => 'Ceci est le libellé no. 2',
                    'label3' => 'Ceci est le libellé no. 3',
                ],
                'de' => [
                    'label1' => 'This is label #1',
                    'label2' => 'This is label #2',
                    'label3' => 'This is label #3',
                ],
                'default' => [
                    'label1' => 'This is label #1',
                    'label2' => 'This is label #2',
                    'label3' => 'This is label #3',
                ],
            ],
        ];
    }

    public static function deprecatedLabelReferenceProvider(): \Generator
    {
        yield 'DeprecatedLabelXliff1' => [
            'expected' => 'This is label is deprecated',
            'longLabel' => self::LANGUAGE_FILE . ':deprecated_label',
            'label' => 'deprecated_label',
            'domain' => 'test_localization.messages',
            'locale' => 'en',
        ];
        yield 'DeprecatedLabelIsDeprecatedXliff1' => [
            'expected' => 'This is label #4 is deprecated',
            'longLabel' => self::LANGUAGE_FILE . ':label4.x-unused',
            'label' => 'label4.x-unused',
            'domain' => 'test_localization.messages',
            'locale' => 'en',
        ];
        yield 'DeprecatedLabelFrenchFallbackXliff1' => [
            'expected' => 'This is label is deprecated',
            'longLabel' => self::LANGUAGE_FILE . ':deprecated_label',
            'label' => 'deprecated_label',
            'domain' => 'test_localization.messages',
            'locale' => 'fr',
        ];
        yield 'DeprecatedLabelXliff2' => [
            'expected' => 'Expiration Date',
            'longLabel' => self::LANGUAGE_FILE_XLIFF_2 . ':expiration_date',
            'label' => 'expiration_date',
            'domain' => 'test_localization.messages_2',
            'locale' => 'en',
        ];
        yield 'DeprecatedLabelIsDeprecatedXliff2' => [
            'expected' => 'This is label #4 is deprecated',
            'longLabel' => self::LANGUAGE_FILE_XLIFF_2 . ':label4.x-unused',
            'label' => 'label4.x-unused',
            'domain' => 'test_localization.messages_2',
            'locale' => 'en',
        ];
    }

    #[IgnoreDeprecations]
    #[DataProvider('deprecatedLabelReferenceProvider')]
    #[Test]
    public function referencingDeprecatedLabelViaSLIsDeprecatedTest(string $expected, string $longLabel, string $label, string $domain, string $locale): void
    {
        $this->expectUserDeprecationMessageMatches('/.*/');
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        self::assertEquals($expected, $subject->sL($longLabel));
    }

    #[DataProvider('deprecatedLabelReferenceProvider')]
    #[IgnoreDeprecations]
    #[Test]
    public function referencingDeprecatedLabelViaIsDeprecatedTest(string $expected, string $longLabel, string $label, string $domain, string $locale): void
    {
        $this->expectUserDeprecationMessageMatches('/.*/');
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        self::assertEquals($expected, $subject->translate($label, $domain));
    }

    public static function nonDeprecatedLabelReferenceProvider(): \Generator
    {
        yield 'DeprecatedLabelInEnglishIsNotDeprecatedInFrenchXliff1' => [
            'expected' => 'Cette étiquette n° 5 est obsolète en anglais.',
            'longLabel' => self::LANGUAGE_FILE . ':label5',
            'label' => 'label5',
            'domain' => 'test_localization.messages',
            'locale' => 'fr',
        ];
        yield 'DeprecatedLabelInEnglishIsNotDeprecatedInFrenchXliff2' => [
            'expected' => 'Ceci est l’étiquette n°5 (obsolète en anglais)',
            'longLabel' => self::LANGUAGE_FILE_XLIFF_2 . ':label5',
            'label' => 'label5',
            'domain' => 'test_localization.messages_2',
            'locale' => 'fr',
        ];
        yield 'DeprecatedLabelInFrenchFallsBackToEnglishXliff2' => [
            'expected' => 'This is label #1',
            'longLabel' => self::LANGUAGE_FILE_XLIFF_2 . ':label1',
            'label' => 'label1',
            'domain' => 'test_localization.messages_2',
            'locale' => 'en',
        ];
    }

    #[DataProvider('nonDeprecatedLabelReferenceProvider')]
    #[Test]
    public function referencingNonDeprecatedLabelViaSLIsNotDeprecatedTest(string $expected, string $longLabel, string $label, string $domain, string $locale): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        self::assertEquals($expected, $subject->sL($longLabel));
    }

    #[DataProvider('nonDeprecatedLabelReferenceProvider')]
    #[Test]
    public function referencingNonDeprecatedLabelViaIsNotDeprecatedTest(string $expected, string $longLabel, string $label, string $domain, string $locale): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        self::assertEquals($expected, $subject->translate($label, $domain));
    }

    #[Test]
    public function locallangAndMessagesXlfCurrentlyDoNotWorkAlongsideEachOther(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');

        // @todo If this ever gets changed, also adapt `Build/Scripts/checkIntegrityXliff.php`.
        // The expectation could be to have 'test.message' from locallang.xlf be available, even though it is not defined in messages.xlf
        // This would allow to "merge" both files, but that would not fit with the single-file resolution system
        // the TranslationDomainMapper follows at this time.
        // The expectatation would then be "Test Message" (as defined in locallang.xlf)
        self::assertSame('', $subject->sL('test_translation_domain.messages:test.message'));
    }

    // ICU MessageFormat Tests
    public static function icuMessageFormatProvider(): \Generator
    {
        yield 'Simple plural - one file (English)' => [
            'locale' => 'default',
            'label' => 'file_count',
            'arguments' => ['count' => 1],
            'expected' => '1 file',
        ];
        yield 'Simple plural - multiple files (English)' => [
            'locale' => 'default',
            'label' => 'file_count',
            'arguments' => ['count' => 5],
            'expected' => '5 files',
        ];
        yield 'Plural with zero - no items (English)' => [
            'locale' => 'default',
            'label' => 'item_count',
            'arguments' => ['count' => 0],
            'expected' => 'no items',
        ];
        yield 'Plural with zero - one item (English)' => [
            'locale' => 'default',
            'label' => 'item_count',
            'arguments' => ['count' => 1],
            'expected' => '1 item',
        ];
        yield 'Plural with zero - multiple items (English)' => [
            'locale' => 'default',
            'label' => 'item_count',
            'arguments' => ['count' => 42],
            'expected' => '42 items',
        ];
        yield 'Combined placeholder and plural (English)' => [
            'locale' => 'default',
            'label' => 'greeting',
            'arguments' => ['name' => 'John', 'count' => 3],
            'expected' => 'Hello John, you have 3 messages.',
        ];
        yield 'Simple placeholder (English)' => [
            'locale' => 'default',
            'label' => 'simple_placeholder',
            'arguments' => ['name' => 'Alice'],
            'expected' => 'Welcome, Alice!',
        ];
        yield 'Select gender - male (English)' => [
            'locale' => 'default',
            'label' => 'select_gender',
            'arguments' => ['gender' => 'male'],
            'expected' => 'He liked your post.',
        ];
        yield 'Select gender - female (English)' => [
            'locale' => 'default',
            'label' => 'select_gender',
            'arguments' => ['gender' => 'female'],
            'expected' => 'She liked your post.',
        ];
        yield 'Select gender - other (English)' => [
            'locale' => 'default',
            'label' => 'select_gender',
            'arguments' => ['gender' => 'neutral'],
            'expected' => 'They liked your post.',
        ];
        // French translations
        yield 'Simple plural - one file (French)' => [
            'locale' => 'fr',
            'label' => 'file_count',
            'arguments' => ['count' => 1],
            'expected' => '1 fichier',
        ];
        yield 'Simple plural - multiple files (French)' => [
            'locale' => 'fr',
            'label' => 'file_count',
            'arguments' => ['count' => 5],
            'expected' => '5 fichiers',
        ];
        yield 'Combined placeholder and plural (French)' => [
            'locale' => 'fr',
            'label' => 'greeting',
            'arguments' => ['name' => 'Jean', 'count' => 1],
            'expected' => 'Bonjour Jean, vous avez 1 message.',
        ];
    }

    #[DataProvider('icuMessageFormatProvider')]
    #[Test]
    public function icuMessageFormatWorksCorrectly(string $locale, string $label, array $arguments, string $expected): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        $result = $subject->translate($label, self::LANGUAGE_FILE_ICU, $arguments);
        self::assertEquals($expected, $result);
    }

    #[Test]
    public function sprintfStyleArgumentsStillWork(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        // Test with positional arguments (sprintf-style)
        $result = $subject->translate('sprintf_style', self::LANGUAGE_FILE_ICU, [42]);
        self::assertEquals('Downloaded 42 times', $result);
    }

    #[Test]
    public function sprintfStyleArgumentsWorkInFrench(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('fr');
        // Test with positional arguments (sprintf-style)
        $result = $subject->translate('sprintf_style', self::LANGUAGE_FILE_ICU, [42]);
        self::assertEquals('Téléchargé 42 fois', $result);
    }

    #[Test]
    public function translateReturnsNullForMissingLabel(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertNull($subject->translate('nonexistent_label', self::LANGUAGE_FILE));
    }

    #[Test]
    public function translateReturnsDefaultForMissingLabel(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->translate('nonexistent_label', self::LANGUAGE_FILE, [], 'My fallback');
        self::assertSame('My fallback', $result);
    }

    #[Test]
    public function translateReturnsDefaultForEmptyLabel(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->translate('nonexistent_label', self::LANGUAGE_FILE, [], 'Fallback');
        self::assertSame('Fallback', $result);
    }

    #[Test]
    public function translateIgnoresDefaultWhenLabelExists(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->translate('label1', self::LANGUAGE_FILE, [], 'Fallback');
        self::assertSame('This is label #1', $result);
    }

    #[Test]
    public function translateWithDomainSyntax(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->translate('label1', 'test_localization.messages');
        self::assertSame('This is label #1', $result);
    }

    #[Test]
    public function translateWithDomainSyntaxAndArguments(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->translate('sprintf_style', 'test_localization.icu', [42]);
        self::assertSame('Downloaded 42 times', $result);
    }

    #[Test]
    public function translateWithDomainSyntaxInFrench(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('fr');
        $result = $subject->translate('label1', 'test_localization.messages');
        self::assertSame('Ceci est le libellé no. 1', $result);
    }

    #[Test]
    public function createResolvesTheDependenciesOfALocaleWithoutDependencies(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create(new Locale('fr-CA'));
        self::assertSame(['fr'], $subject->getLocale()->getDependencies());
        self::assertSame('Ceci est le libellé no. 1', $subject->translate('label1', 'test_localization.messages'));
    }

    #[Test]
    public function createKeepsTheCustomDependenciesOfALocale(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create(new Locale('de-AT', ['fr']));
        self::assertSame(['fr'], $subject->getLocale()->getDependencies());
        self::assertSame('Ceci est le libellé no. 1', $subject->translate('label1', 'test_localization.messages'));
    }

    #[Test]
    public function createFromSiteLanguageResolvesTheDependenciesOfTheLocale(): void
    {
        $siteLanguage = new SiteLanguage(1, 'fr-CA', new Uri('/fr/'), []);
        $subject = $this->get(LanguageServiceFactory::class)->createFromSiteLanguage($siteLanguage);
        self::assertSame(['fr'], $subject->getLocale()->getDependencies());
    }

    #[Test]
    public function labelResolvesLllExtReference(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('LLL:' . self::LANGUAGE_FILE . ':label1');
        self::assertSame('This is label #1', $result);
    }

    #[Test]
    public function labelResolvesExtReference(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label(self::LANGUAGE_FILE . ':label1');
        self::assertSame('This is label #1', $result);
    }

    #[Test]
    public function labelResolvesDomainReference(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('test_localization.messages:label1');
        self::assertSame('This is label #1', $result);
    }

    #[Test]
    public function labelResolvesReferenceInFrench(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('fr');
        $result = $subject->label('LLL:' . self::LANGUAGE_FILE . ':label1');
        self::assertSame('Ceci est le libellé no. 1', $result);
    }

    #[Test]
    public function labelReturnsNullForMissingLabel(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertNull($subject->label('LLL:' . self::LANGUAGE_FILE . ':nonexistent'));
    }

    #[Test]
    public function labelReturnsDefaultForMissingLabel(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('LLL:' . self::LANGUAGE_FILE . ':nonexistent', default: 'Fallback');
        self::assertSame('Fallback', $result);
    }

    #[Test]
    public function labelReturnsDefaultForEmptyReference(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame('Fallback', $subject->label('', default: 'Fallback'));
    }

    #[Test]
    public function labelReturnsDefaultForWhitespaceOnlyReference(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame('Fallback', $subject->label('   ', default: 'Fallback'));
    }

    #[Test]
    public function labelReturnsDefaultForReferenceWithoutColon(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame('Fallback', $subject->label('no-colon-here', default: 'Fallback'));
    }

    #[Test]
    public function labelReturnsNullForEmptyReferenceWithoutDefault(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertNull($subject->label(''));
    }

    #[Test]
    public function labelWithSprintfArguments(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('LLL:' . self::LANGUAGE_FILE_ICU . ':sprintf_style', [42]);
        self::assertSame('Downloaded 42 times', $result);
    }

    #[Test]
    public function labelWithIcuArguments(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('LLL:' . self::LANGUAGE_FILE_ICU . ':file_count', ['count' => 5]);
        self::assertSame('5 files', $result);
    }

    #[Test]
    public function labelWithDomainSyntaxAndArguments(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        $result = $subject->label('test_localization.icu:sprintf_style', [42]);
        self::assertSame('Downloaded 42 times', $result);
    }

    public static function missingLabelInExistingResourceReturnsEmptyStringDataProvider(): \Generator
    {
        yield 'file reference with LLL: prefix' => ['LLL:' . self::LANGUAGE_FILE . ':missing'];
        yield 'file reference without LLL: prefix' => [self::LANGUAGE_FILE . ':missing'];
        yield 'domain reference with LLL: prefix' => ['LLL:test_localization.messages:missing'];
        yield 'domain reference without LLL: prefix' => ['test_localization.messages:missing'];
    }

    #[DataProvider('missingLabelInExistingResourceReturnsEmptyStringDataProvider')]
    #[Test]
    public function missingLabelInExistingResourceReturnsEmptyString(string $input): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame('', $subject->sL($input));
    }

    public static function stringWithColonNotReferencingAResourceIsReturnedAsIsDataProvider(): \Generator
    {
        yield 'sentence with colon' => ['Note: read this first'];
        yield 'valid domain name of a non-existing resource' => ['test_localization.does_not_exist:label1'];
        yield 'valid domain name of a non-existing extension' => ['no_such_extension.messages:label1'];
    }

    #[DataProvider('stringWithColonNotReferencingAResourceIsReturnedAsIsDataProvider')]
    #[Test]
    public function stringWithColonNotReferencingAResourceIsReturnedAsIs(string $input): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame($input, $subject->sL($input));
    }

    #[Test]
    public function labelWithPointAndColonTest(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('en');
        $input = 'a.b:c';
        self::assertEquals($input, $subject->sL($input));
    }

    #[Test]
    public function ensureLocalizationOverrideWithDomainSyntaxWorks(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['test_localization.messages'][] = self::LANGUAGE_FILE_OVERRIDE;

        $this->ensureLocalizationScenarioWorks('default', self::LANGUAGE_FILE, [
            'label1' => 'This is my 1st label',
            'label2' => 'This is my 2nd label',
            'label3' => 'This is label #3',
        ]);
    }

    #[Test]
    public function ensureLocalizationOverrideWithLanguageSpecificDomainSyntaxWorks(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['test_localization.messages'][] = self::LANGUAGE_FILE_OVERRIDE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['de']['test_localization.messages'][] = self::LANGUAGE_FILE_OVERRIDE_DE;
        $GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['fr']['test_localization.messages'][] = self::LANGUAGE_FILE_OVERRIDE_FR;

        $this->ensureLocalizationScenarioWorks('de', self::LANGUAGE_FILE, [
            'label1' => 'Das ist Beschriftung 1',
            'label2' => 'Das ist Beschriftung 2',
            'label3' => 'Das ist Beschriftung 3',
        ]);

        $this->ensureLocalizationScenarioWorks('fr', self::LANGUAGE_FILE, [
            'label1' => 'Ceci est mon 1er libellé',
            'label2' => 'Ceci est le libellé no. 2',
            'label3' => 'Ceci est mon 3e libellé',
        ]);
    }

    public static function getLabelsFromResourceAppliesFallbackOfLocaleDataProvider(): \Generator
    {
        // The identifiers of the source file define the label set, translations only provide the values
        $englishLabels = [
            'label1' => 'This is label #1',
            'label2' => 'This is label #2',
            'label3' => 'This is label #3',
            'label4.x-unused' => 'This is label #4 is deprecated',
            'label5.x-unused' => 'This is label #5 is deprecated in english.',
            'label6' => 'This is label #6 is deprecated in french.',
            'deprecated_label.x-unused' => 'This is label is deprecated',
        ];
        $frenchLabels = [
            'label1' => 'Ceci est le libellé no. 1',
            'label2' => 'Ceci est le libellé no. 2',
            'label3' => 'Ceci est le libellé no. 3',
        ];
        yield 'english' => ['en', $englishLabels];
        yield 'default' => ['default', $englishLabels];
        yield 'missing translation' => ['de', $englishLabels];
        yield 'available translation' => ['fr', array_replace($englishLabels, $frenchLabels)];
        yield 'translation of dependency' => ['fr-CA', array_replace($englishLabels, $frenchLabels)];
    }

    #[DataProvider('getLabelsFromResourceAppliesFallbackOfLocaleDataProvider')]
    #[Test]
    public function getLabelsFromResourceAppliesFallbackOfLocale(string $locale, array $expectedLabels): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create($locale);
        self::assertEquals($expectedLabels, $subject->getLabelsFromResource(self::LANGUAGE_FILE));
        self::assertEquals($expectedLabels, $subject->getLabelsFromResource('test_localization.messages'));
    }

    #[Test]
    public function localizationFactoryGetLabelsAppliesFallbackChainOfLocale(): void
    {
        $labels = $this->get(LocalizationFactory::class)->getLabels('test_localization.messages', new Locale('fr-CA', ['fr']));
        self::assertEquals([
            'label1' => 'Ceci est le libellé no. 1',
            'label2' => 'Ceci est le libellé no. 2',
            'label3' => 'Ceci est le libellé no. 3',
            'label4.x-unused' => 'This is label #4 is deprecated',
            'label5' => 'Cette étiquette n° 5 est obsolète en anglais.',
            'label5.x-unused' => 'This is label #5 is deprecated in english.',
            'label6' => 'This is label #6 is deprecated in french.',
            'label6.x-unused' => 'Cette étiquette n° 6 est obsolète en français.',
            'deprecated_label.x-unused' => 'This is label is deprecated',
        ], $labels);
    }

    #[Test]
    public function overrideLabelsAppliesTypoScriptLabelsOfLocaleAndItsDependencies(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('fr-CA');
        $subject->overrideLabels(self::LANGUAGE_FILE, [
            'default' => [
                'label3' => 'TypoScript default label 3',
                'label7' => 'TypoScript default label 7',
            ],
            'fr' => [
                'label1' => 'TypoScript fr label 1',
                'label2' => 'TypoScript fr label 2',
            ],
            'fr-CA' => [
                'label2' => 'TypoScript fr-CA label 2',
            ],
        ]);
        self::assertSame('TypoScript fr label 1', $subject->sL('LLL:' . self::LANGUAGE_FILE . ':label1'));
        self::assertSame('TypoScript fr-CA label 2', $subject->sL('LLL:' . self::LANGUAGE_FILE . ':label2'));
        self::assertSame('Ceci est le libellé no. 3', $subject->sL('LLL:' . self::LANGUAGE_FILE . ':label3'));
        self::assertSame('TypoScript default label 7', $subject->sL('LLL:' . self::LANGUAGE_FILE . ':label7'));
        self::assertSame('', $subject->sL('LLL:' . self::LANGUAGE_FILE . ':label8'));
    }

    #[Test]
    public function overrideLabelsKeepsLabelExplicitlyEmptiedViaTypoScript(): void
    {
        $subject = $this->get(LanguageServiceFactory::class)->create('fr');
        $subject->overrideLabels(self::LANGUAGE_FILE, ['fr' => ['label1' => '']]);
        self::assertSame('', $subject->translate('label1', self::LANGUAGE_FILE));
        self::assertSame('Fallback', $subject->translate('label1', self::LANGUAGE_FILE, default: 'Fallback'));
    }
}
