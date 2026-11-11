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

namespace TYPO3\CMS\Core\Tests\Unit\Context;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class LanguageAspectFactoryTest extends UnitTestCase
{
    public static function languageAspectIsCreatedFromSiteLanguageDataProvider(): array
    {
        return [
            'overlays with default language in fallback chain' => [
                ['languageMode' => 'overlays', 'fallbacks' => '2,0'],
                LanguageAspect::OVERLAYS_MIXED,
                [2, 0, 'pageNotFound'],
            ],
            'overlays without default language in fallback chain' => [
                ['languageMode' => 'overlays', 'fallbacks' => '2'],
                LanguageAspect::OVERLAYS_ON_WITH_FLOATING,
                [2, 'pageNotFound'],
            ],
            'overlays without fallback chain' => [
                ['languageMode' => 'overlays'],
                LanguageAspect::OVERLAYS_ON_WITH_FLOATING,
                ['pageNotFound'],
            ],
            'no language mode means overlays' => [
                ['fallbacks' => '2,0'],
                LanguageAspect::OVERLAYS_MIXED,
                [2, 0, 'pageNotFound'],
            ],
            'free ignores the fallback chain' => [
                ['languageMode' => 'free', 'fallbacks' => '2,0'],
                LanguageAspect::OVERLAYS_OFF,
                ['pageNotFound'],
            ],
        ];
    }

    #[DataProvider('languageAspectIsCreatedFromSiteLanguageDataProvider')]
    #[Test]
    public function languageAspectIsCreatedFromSiteLanguage(array $configuration, string $expectedOverlayType, array $expectedFallbackChain): void
    {
        $siteLanguage = new SiteLanguage(1, 'de_DE', new Uri('/de/'), $configuration);

        $subject = LanguageAspectFactory::createFromSiteLanguage($siteLanguage);

        self::assertSame(1, $subject->getId());
        self::assertSame(1, $subject->getContentId());
        self::assertSame($expectedOverlayType, $subject->getOverlayType());
        self::assertSame($expectedFallbackChain, $subject->getFallbackChain());
    }
}
