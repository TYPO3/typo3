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

namespace TYPO3\CMS\Core\Tests\Unit\Site\Entity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\LanguageMode;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteLanguageTest extends UnitTestCase
{
    public static function languageFallbackIdConversionDataProvider(): array
    {
        return [
            'no fallback set' => [
                null,
                [],
            ],
            'fallback given as empty string returns no fallback' => [
                '',
                [],
            ],
            'fallback to default language as string returns proper fallback' => [
                '0',
                [0],
            ],
            'fallback to multiple languages as string returns proper fallback' => [
                '3,0',
                [3, 0],
            ],
            'fallback to default language as array returns proper fallback' => [
                ['0'],
                [0],
            ],
            'fallback to multiple languages as array returns proper fallback' => [
                ['3', '0'],
                [3, 0],
            ],
            'fallback to multiple languages as array with integers returns proper fallback' => [
                [3, 0],
                [3, 0],
            ],

        ];
    }

    /**
     * @param string|array|null $input
     */
    #[DataProvider('languageFallbackIdConversionDataProvider')]
    #[Test]
    public function languageFallbackIdConversion($input, array $expected): void
    {
        $configuration = [
            'fallbacks' => $input,
            'locale' => 'fr',
        ];
        $site = $this->createSiteWithLanguage($configuration);
        $subject = $site->getLanguageById(1);
        self::assertSame($expected, $subject->getFallbackLanguageIds());
    }

    public static function languageModeIsResolvedDataProvider(): array
    {
        return [
            'overlays keeps fallback chain' => ['overlays', '', [1, 0], LanguageMode::Overlays, [1, 0]],
            'overlays ignores fallback type' => ['overlays', 'fallback', [1], LanguageMode::Overlays, [1]],
            'free ignores fallback chain' => ['free', '', [1, 0], LanguageMode::Free, []],
            'unknown language mode is overlays' => ['unknown', '', [1], LanguageMode::Overlays, [1]],
            'missing language mode and fallback type keeps fallback chain' => ['', '', [1, 0], LanguageMode::Overlays, [1, 0]],
            'strict without default language in fallback chain is unchanged' => ['', 'strict', [1], LanguageMode::Overlays, [1]],
            'strict without fallback chain is unchanged' => ['', 'strict', [], LanguageMode::Overlays, []],
            'strict removes default language from fallback chain' => ['', 'strict', [1, 0], LanguageMode::Overlays, [1]],
            'fallback with default language in fallback chain is unchanged' => ['', 'fallback', [1, 0], LanguageMode::Overlays, [1, 0]],
            'fallback appends default language to fallback chain' => ['', 'fallback', [1], LanguageMode::Overlays, [1, 0]],
            'fallback without fallback chain gets default language' => ['', 'fallback', [], LanguageMode::Overlays, [0]],
            'free fallback type ignores fallback chain' => ['', 'free', [1, 0], LanguageMode::Free, []],
        ];
    }

    #[DataProvider('languageModeIsResolvedDataProvider')]
    #[Test]
    public function languageModeIsResolved(string $languageMode, string $fallbackType, array $fallbackLanguageIds, LanguageMode $expectedLanguageMode, array $expectedFallbackLanguageIds): void
    {
        self::assertSame(
            [$expectedLanguageMode, $expectedFallbackLanguageIds],
            SiteLanguage::resolveLanguageMode($languageMode, $fallbackType, $fallbackLanguageIds)
        );
    }

    #[Test]
    public function languageModeIsTakenFromConfiguration(): void
    {
        $subject = $this->createSiteWithLanguage(['locale' => 'fr', 'languageMode' => 'free', 'fallbacks' => '0'])->getLanguageById(1);
        self::assertSame(LanguageMode::Free, $subject->getLanguageMode());
        self::assertSame([], $subject->getFallbackLanguageIds());
    }

    #[Test]
    #[IgnoreDeprecations]
    public function fallbackTypeIsConvertedAndTriggersDeprecation(): void
    {
        $this->expectUserDeprecationMessage('The site language option "fallbackType" of language 1 is deprecated since TYPO3 v15 and will be removed in TYPO3 v16. Use "languageMode" instead.');
        $subject = $this->createSiteWithLanguage(['locale' => 'fr', 'fallbackType' => 'fallback', 'fallbacks' => '2'])->getLanguageById(1);
        self::assertSame(LanguageMode::Overlays, $subject->getLanguageMode());
        self::assertSame([2, 0], $subject->getFallbackLanguageIds());
    }

    public static function getFallbackTypeReturnsFormerFallbackTypeDataProvider(): array
    {
        return [
            'overlays with default language' => ['overlays', '2,0', 'fallback'],
            'overlays without default language' => ['overlays', '2', 'strict'],
            'free' => ['free', '2,0', 'free'],
        ];
    }

    #[DataProvider('getFallbackTypeReturnsFormerFallbackTypeDataProvider')]
    #[Test]
    #[IgnoreDeprecations]
    public function getFallbackTypeReturnsFormerFallbackType(string $languageMode, string $fallbacks, string $expected): void
    {
        $subject = $this->createSiteWithLanguage(['locale' => 'fr', 'languageMode' => $languageMode, 'fallbacks' => $fallbacks])->getLanguageById(1);
        self::assertSame($expected, $subject->getFallbackType());
    }

    #[Test]
    public function toArrayReturnsProperOverlaidData(): void
    {
        $configuration = [
            'navigationTitle' => 'NavTitle',
            'customValue' => 'a custom value',
            'fallbacks' => '1,2',
            'locale' => 'de',
        ];
        $site = $this->createSiteWithLanguage($configuration);
        $subject = $site->getLanguageById(1);
        $expected = [
            'navigationTitle' => 'NavTitle',
            'customValue' => 'a custom value',
            'fallbacks' => '1,2',
            'locale' => 'de',
            'languageId' => 1,
            'base' => '/',
            'title' => 'Default',
            'websiteTitle' => '',
            'hreflang' => 'de',
            'typo3Language' => 'de',
            'flagIdentifier' => '',
            'languageMode' => 'overlays',
            'fallbackType' => 'strict',
            'enabled' => true,
            'fallbackLanguageIds' => [
                1,
                2,
            ],
        ];
        self::assertSame($expected, $subject->toArray());
    }

    public static function typo3LanguageAndLocaleDataProvider(): \Generator
    {
        yield 'Defined "default" configuration' => [
            'en-US',
            [
                'typo3Language' => 'default',
            ],
            'default',
        ];
        yield 'Undefined "default" configuration' => [
            'en-US',
            [],
            'en_US',
        ];
        yield 'Undefined "default" configuration with POSIX' => [
            'C',
            [],
            'en',
        ];
        yield 'Defined language + country combination' => [
            'de-AT',
            [
                'typo3Language' => 'de_AT',
            ],
            'de_AT',
        ];
        yield 'Undefined language + country combination' => [
            'de-AT',
            [],
            'de_AT',
        ];
        yield 'Different language + country combination' => [
            'de-AT',
            [
                'typo3Language' => 'de',
            ],
            'de',
        ];
    }

    #[DataProvider('typo3LanguageAndLocaleDataProvider')]
    #[Test]
    public function typo3LanguageIsEitherSetOrProperlyDerivedFromLocale(string $locale, array $configuration, $expected): void
    {
        $language = new SiteLanguage(0, $locale, new Uri('/'), $configuration);
        self::assertSame($expected, $language->getTypo3Language());
    }

    private function createSiteWithLanguage(array $languageConfiguration): Site
    {
        return new Site('test', 1, [
            'identifier' => 'test',
            'rootPageId' => 1,
            'base' => '/',
            'languages' => [
                array_merge(
                    $languageConfiguration,
                    [
                        'languageId' => 1,
                        'base' => '/',
                    ]
                ),
            ],
        ]);
    }
}
