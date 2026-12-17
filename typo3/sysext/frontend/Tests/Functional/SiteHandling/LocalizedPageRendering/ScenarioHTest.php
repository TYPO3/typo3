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

namespace TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\LocalizedPageRendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Scenario prerequisites:
 *   Site configuration has localizations
 *     default language: EN
 *     first language: DE
 *       no fallbacks configured
 *
 *   "About us" is a shortcut to "Study program" in EN and a shortcut to "Mission" in DE
 *     "Study program" is localized into DE, but the translation is hidden
 *   "Contact" is a shortcut to "Office" in EN and a shortcut to "Form" in DE
 *   "Team" is a shortcut to "Staff" in EN and DE
 *   "Jobs" is a shortcut to "Staff" in EN and a standard page "Karriere" in DE
 *
 * Scenario expectations:
 *   Calling "about us" in DE redirects to "Mission" in DE
 *   Calling "contact" in DE redirects to "Form" in DE
 *   Calling "Karriere" in DE renders the page itself
 *   Links to "about us", "contact" and "team" point to the same target the request redirects to
 *   Links to "Jobs" in DE point to "Karriere"
 *   Menus link to the same targets as typolink
 */
final class ScenarioHTest extends AbstractLocalizedPagesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1000, 'https://acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://acme.com/en'),
                $this->buildLanguageConfiguration('DE', 'https://acme.com/de'),
            ]
        );

        $this->setUpDatabaseWithYamlPayload(__DIR__ . '/Fixtures/ScenarioH.yaml');
        $this->setUpFrontendRootPage(
            1000,
            ['EXT:frontend/Tests/Functional/SiteHandling/Fixtures/LinkGenerator.typoscript'],
            ['title' => 'ACME Root']
        );
    }

    public static function shortcutIsRedirectedDataProvider(): array
    {
        return [
            'about us in EN' => ['https://acme.com/en/about-us', 'https://acme.com/en/about-us/study-program'],
            'about us in DE' => ['https://acme.com/de/ueber-uns', 'https://acme.com/de/ueber-uns/mission'],
            'contact in EN' => ['https://acme.com/en/contact', 'https://acme.com/en/contact/office'],
            'contact in DE' => ['https://acme.com/de/kontakt', 'https://acme.com/de/kontakt/formular'],
            'team in DE' => ['https://acme.com/de/team', 'https://acme.com/de/team/mitarbeitende'],
        ];
    }

    #[DataProvider('shortcutIsRedirectedDataProvider')]
    #[Test]
    public function shortcutIsRedirected(string $url, string $expectedLocation): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        self::assertSame(307, $response->getStatusCode());
        self::assertSame($expectedLocation, $response->getHeaderLine('Location'));
    }

    public static function linkToShortcutIsGeneratedDataProvider(): array
    {
        return [
            'about us in EN' => ['https://acme.com/en', 1100, '/en/about-us/study-program'],
            'about us in DE, target of default language is hidden in DE' => ['https://acme.com/de', 1100, '/de/ueber-uns/mission'],
            'contact in EN' => ['https://acme.com/en', 1200, '/en/contact/office'],
            'contact in DE, translation has a different target' => ['https://acme.com/de', 1200, '/de/kontakt/formular'],
            'team in DE, translation has the same target' => ['https://acme.com/de', 1300, '/de/team/mitarbeitende'],
            'jobs in EN' => ['https://acme.com/en', 1400, '/en/team/staff'],
            'jobs in DE, translation is a standard page' => ['https://acme.com/de', 1400, '/de/karriere'],
        ];
    }

    #[Test]
    public function translationOfShortcutIsRenderedIfItIsAStandardPage(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://acme.com/de/karriere'));
        self::assertSame(200, $response->getStatusCode());
    }

    public static function menuDataProvider(): array
    {
        return [
            'EN' => [
                'https://acme.com/en/team/staff',
                [
                    ['title' => 'EN: About us', 'link' => '/en/about-us/study-program'],
                    ['title' => 'EN: Contact', 'link' => '/en/contact/office'],
                    ['title' => 'EN: Team', 'link' => '/en/team/staff'],
                    ['title' => 'EN: Jobs', 'link' => '/en/team/staff'],
                ],
            ],
            'DE' => [
                'https://acme.com/de/team/mitarbeitende',
                [
                    ['title' => 'DE: Über uns', 'link' => '/de/ueber-uns/mission'],
                    ['title' => 'DE: Kontakt', 'link' => '/de/kontakt/formular'],
                    ['title' => 'DE: Team', 'link' => '/de/team/mitarbeitende'],
                    ['title' => 'DE: Karriere', 'link' => '/de/karriere'],
                ],
            ],
        ];
    }

    #[DataProvider('menuDataProvider')]
    #[Test]
    public function menuLinksToTargetOfTranslatedShortcut(string $url, array $expectedMenu): void
    {
        $this->assertMenu($url, $expectedMenu);
    }

    #[DataProvider('linkToShortcutIsGeneratedDataProvider')]
    #[Test]
    public function linkToShortcutIsGenerated(string $sourceUrl, int $targetPageId, string $expectation): void
    {
        $response = $this->executeFrontendSubRequest(
            new InternalRequest($sourceUrl)
                ->withInstructions([
                    $this->createTypoLinkUrlInstruction([
                        'parameter' => $targetPageId,
                    ]),
                ])
        );

        self::assertSame($expectation, (string)$response->getBody());
    }
}
