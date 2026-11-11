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

namespace TYPO3\CMS\Core\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Language 1 is requested with the fallback chain 2 (and 0). A translation that is not visible
 * is skipped like a translation that does not exist. The default language ends the chain at its
 * position.
 */
final class PageRepositoryLanguageFallbackTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslationFallbackChain.csv');
    }

    public static function recordIsOverlaidAlongFallbackChainDataProvider(): array
    {
        $withoutDefaultLanguage = [LanguageAspect::OVERLAYS_ON_WITH_FLOATING, [2, 'pageNotFound']];
        $withDefaultLanguage = [LanguageAspect::OVERLAYS_MIXED, [2, 0, 'pageNotFound']];
        $withDefaultLanguageFirst = [LanguageAspect::OVERLAYS_MIXED, [0, 2, 'pageNotFound']];
        return [
            'hidden translation is skipped, without default language' => [...$withoutDefaultLanguage, 10, 'A: language 2'],
            'hidden translation is skipped, with default language' => [...$withDefaultLanguage, 10, 'A: language 2'],
            'missing translation continues the chain, without default language' => [...$withoutDefaultLanguage, 20, 'B: language 2'],
            'missing translation continues the chain, with default language' => [...$withDefaultLanguage, 20, 'B: language 2'],
            'hidden translation in fallback language is skipped, without default language' => [...$withoutDefaultLanguage, 30, null],
            'hidden translation in fallback language is skipped, with default language' => [...$withDefaultLanguage, 30, 'C: missing in 1, hidden in 2'],
            'deleted translation is missing, without default language' => [...$withoutDefaultLanguage, 40, null],
            'deleted translation is missing, with default language' => [...$withDefaultLanguage, 40, 'D: deleted in 1'],
            'translation that has not started yet is skipped, without default language' => [...$withoutDefaultLanguage, 50, null],
            'translation that has not started yet is skipped, with default language' => [...$withDefaultLanguage, 50, 'E: not yet started in 1'],
            'untranslated record, without default language' => [...$withoutDefaultLanguage, 60, null],
            'untranslated record, with default language' => [...$withDefaultLanguage, 60, 'F: not translated'],
            'visible translation, without default language' => [...$withoutDefaultLanguage, 70, 'G: language 1'],
            'visible translation, with default language' => [...$withDefaultLanguage, 70, 'G: language 1'],
            'hidden translation is skipped, default language first' => [...$withDefaultLanguageFirst, 10, 'A: hidden in 1, visible in 2'],
            'default language ends the chain before a visible translation' => [...$withDefaultLanguageFirst, 20, 'B: missing in 1, visible in 2'],
            'default language ends the chain before a hidden translation' => [...$withDefaultLanguageFirst, 30, 'C: missing in 1, hidden in 2'],
            'visible translation, default language first' => [...$withDefaultLanguageFirst, 70, 'G: language 1'],
        ];
    }

    #[DataProvider('recordIsOverlaidAlongFallbackChainDataProvider')]
    #[Test]
    public function recordIsOverlaidAlongFallbackChain(string $overlayType, array $fallbackChain, int $uid, ?string $expectedHeader): void
    {
        $context = new Context();
        $context->setAspect('language', new LanguageAspect(1, 1, $overlayType, $fallbackChain));
        $subject = new PageRepository($context);

        $overlaidRecord = $subject->getLanguageOverlay('tt_content', $subject->getRawRecord('tt_content', $uid));

        self::assertSame($expectedHeader, $overlaidRecord['header'] ?? null);
    }

    public static function pageOverlayFollowsOrderOfFallbackChainDataProvider(): array
    {
        return [
            'translation before default language is used' => [[2, 0, 'pageNotFound'], 'Q: language 2', true],
            'default language ends the chain before a translation' => [[0, 2, 'pageNotFound'], 'Q: missing in 1, visible in 2', true],
            'translation without default language is used' => [[2, 'pageNotFound'], 'Q: language 2', true],
            'page without translation into a language of the chain' => [[3, 'pageNotFound'], 'Q: missing in 1, visible in 2', false],
        ];
    }

    #[DataProvider('pageOverlayFollowsOrderOfFallbackChainDataProvider')]
    #[Test]
    public function pageOverlayFollowsOrderOfFallbackChain(array $fallbackChain, string $expectedTitle, bool $expectedSuitable): void
    {
        $overlayType = in_array(0, $fallbackChain, true) ? LanguageAspect::OVERLAYS_MIXED : LanguageAspect::OVERLAYS_ON_WITH_FLOATING;
        $languageAspect = new LanguageAspect(1, 1, $overlayType, $fallbackChain);
        $context = new Context();
        $context->setAspect('language', $languageAspect);
        $subject = new PageRepository($context);

        $overlaidPage = $subject->getPageOverlay($subject->getRawRecord('pages', 20), $languageAspect);

        self::assertSame($expectedTitle, $overlaidPage['title']);
        self::assertSame($expectedSuitable, $subject->isPageSuitableForLanguage($overlaidPage, $languageAspect));
    }
}
