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

namespace TYPO3\CMS\Core\Tests\Functional\Error\PageErrorHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Error\PageErrorHandler\RedirectLoginErrorHandler;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RedirectLoginErrorHandlerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RedirectLoginErrorHandler/pages.csv');
        $this->writeSiteConfiguration(
            'login-local',
            $this->buildSiteConfiguration(2, 'https://login.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ]
        );
    }

    public static function loginRedirectTargetsPageOfItsOwnSiteDataProvider(): \Generator
    {
        yield 'login page in the requested site' => [
            'loginPageId' => 12,
            'requestUrl' => 'https://website.local/restricted',
            'expectedLoginUrl' => '/login',
        ];
        yield 'request in default language' => [
            'loginPageId' => 20,
            'requestUrl' => 'https://website.local/restricted',
            'expectedLoginUrl' => 'https://login.local/login',
        ];
        yield 'request in translation' => [
            'loginPageId' => 20,
            'requestUrl' => 'https://website.local/de/geschuetzt',
            'expectedLoginUrl' => 'https://login.local/de/anmelden',
        ];
        yield 'request in translation, login page without translation' => [
            'loginPageId' => 30,
            'requestUrl' => 'https://website.local/de/geschuetzt',
            'expectedLoginUrl' => 'https://login.local/login-without-translation',
        ];
    }

    #[Test]
    #[DataProvider('loginRedirectTargetsPageOfItsOwnSiteDataProvider')]
    public function loginRedirectTargetsPageOfItsOwnSite(int $loginPageId, string $requestUrl, string $expectedLoginUrl): void
    {
        $this->writeWebsiteConfiguration($loginPageId);

        $response = $this->executeFrontendSubRequest(new InternalRequest($requestUrl));
        $location = $response->getHeaderLine('Location');

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith($expectedLoginUrl . '?', $location);
    }

    #[Test]
    public function loginRedirectKeepsQueryStringOfRequestedUrlInReturnUrl(): void
    {
        $this->writeWebsiteConfiguration(20);
        $arguments = [
            'tx_news[id]' => '5',
            'redirect_url' => 'https://example.com/',
            'q' => 'a+b&c',
        ];
        $arguments['cHash'] = $this->get(CacheHashCalculator::class)
            ->generateForParameters(HttpUtility::buildQueryString(['id' => 10] + $arguments));
        $requestQuery = HttpUtility::buildQueryString($arguments);
        parse_str($requestQuery, $expectedReturnUrlArguments);

        $response = $this->executeFrontendSubRequest(new InternalRequest('https://website.local/restricted?' . $requestQuery));
        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $loginQueryParameters);
        $returnUrl = (string)($loginQueryParameters['redirect_url'] ?? '');
        parse_str((string)parse_url($returnUrl, PHP_URL_QUERY), $returnUrlArguments);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith('https://website.local/restricted?', $returnUrl);
        self::assertSame($expectedReturnUrlArguments, $returnUrlArguments);
        self::assertArrayNotHasKey('tx_news', $loginQueryParameters);
        self::assertArrayNotHasKey('q', $loginQueryParameters);
    }

    private function writeWebsiteConfiguration(int $loginPageId): void
    {
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'https://website.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ],
            [
                [
                    'errorCode' => 403,
                    'errorHandler' => 'PHP',
                    'errorPhpClassFQCN' => RedirectLoginErrorHandler::class,
                    'loginRedirectTarget' => 't3://page?uid=' . $loginPageId,
                    'loginRedirectParameter' => 'redirect_url',
                ],
            ]
        );
    }
}
