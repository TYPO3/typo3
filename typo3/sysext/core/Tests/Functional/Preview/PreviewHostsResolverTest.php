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

namespace TYPO3\CMS\Core\Tests\Functional\Preview;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Preview\PreviewHosts;
use TYPO3\CMS\Core\Preview\PreviewHostsResolver;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestSecurityVoter\Voter\RestrictedSiteLanguageVoter;

final class PreviewHostsResolverTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
        'FR' => ['id' => RestrictedSiteLanguageVoter::LANGUAGE, 'title' => 'French', 'locale' => 'fr_FR.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_security_voter',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PreviewHostsResolverTestImport.csv');
        $this->writeSiteConfiguration('first', $this->buildSiteConfiguration(1, 'https://first.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
            $this->buildLanguageConfiguration('DE', '/de/'),
        ]);
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, 'https://second.example:8443/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);
    }

    #[Test]
    public function adminMayPreviewAllSites(): void
    {
        $hosts = $this->resolve(1);

        self::assertTrue($hosts->includesHostOf(new Uri('https://first.example/')));
        self::assertTrue($hosts->includesHostOf(new Uri('https://second.example:8443/')));
        self::assertFalse($hosts->includesHostOf(new Uri('https://second.example/')));
        self::assertTrue($hosts->includesSite('first'));
        self::assertTrue($hosts->includesSite('second'));
    }

    #[Test]
    public function backendUserMayPreviewTheSitesOfTheWebMountsOnly(): void
    {
        $hosts = $this->resolve(9);

        self::assertTrue($hosts->includesHostOf(new Uri('https://first.example/')));
        self::assertFalse($hosts->includesHostOf(new Uri('https://second.example:8443/')));
        self::assertTrue($hosts->includesSite('first'));
        self::assertFalse($hosts->includesSite('second'));
    }

    #[Test]
    public function backendUserWithoutWebMountsMayPreviewNoSite(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update('be_groups', ['db_mountpoints' => ''], ['uid' => 9]);

        self::assertTrue($this->resolve(9)->isEmpty());
    }

    #[Test]
    public function webMountsOfTheWorkspaceNarrowTheSites(): void
    {
        $hosts = $this->resolve(10);

        self::assertFalse($hosts->includesSite('first'));
        self::assertTrue($hosts->includesSite('second'));

        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update('be_users', ['workspace_id' => 0], ['uid' => 10]);
        $hosts = $this->resolve(10);

        self::assertTrue($hosts->includesSite('first'));
        self::assertTrue($hosts->includesSite('second'));
    }

    #[Test]
    public function hostsOfLanguagesWithoutAccessAreLeftOut(): void
    {
        $this->writeSiteConfiguration('first', $this->buildSiteConfiguration(1, 'https://first.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
            $this->buildLanguageConfiguration('DE', 'https://first.de/'),
        ]);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')->update('be_groups', ['allowed_languages' => '0'], ['uid' => 9]);

        self::assertTrue($this->resolve(9)->includesHostOf(new Uri('https://first.example/')));
        self::assertFalse($this->resolve(9)->includesHostOf(new Uri('https://first.de/')));
        self::assertTrue($this->resolve(1)->includesHostOf(new Uri('https://first.de/')));
    }

    #[Test]
    public function securityVotersDecideOnTheLanguagesOfAdmins(): void
    {
        $this->writeSiteConfiguration('first', $this->buildSiteConfiguration(1, 'https://first.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
            $this->buildLanguageConfiguration('FR', 'https://first.fr/'),
        ]);

        self::assertTrue($this->resolve(1)->includesHostOf(new Uri('https://first.example/')));
        self::assertFalse($this->resolve(1)->includesHostOf(new Uri('https://first.fr/')));
    }

    #[Test]
    public function siteWithoutHostIsPreviewedOnTheBackendHost(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, '/second/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1);

        self::assertTrue($hosts->includesHostOf(new Uri('https://backend.example/')));
        self::assertTrue($hosts->allowsUri(new Uri('https://backend.example/second/')));
    }

    /**
     * A base like "second.example/" takes the scheme of the backend. Behind a backend on
     * HTTPS, allowsUri() refuses plain HTTP to second.example.
     */
    #[Test]
    public function siteWithoutSchemeIsPreviewedOnTheSchemeOfTheBackend(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, 'second.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1);

        self::assertTrue($hosts->allowsUri(new Uri('https://second.example/')));
        self::assertFalse($hosts->allowsUri(new Uri('http://second.example/')));
    }

    #[Test]
    public function basesOnOtherSchemesThanHttpAndHttpsAreLeftOut(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, 'wss://second.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1);

        self::assertTrue($hosts->includesSite('first'));
        self::assertFalse($hosts->includesSite('second'));
        self::assertFalse($hosts->includesHostOf(new Uri('https://second.example/')));
    }

    #[Test]
    public function hostsWithInternationalizedDomainNamesAreListedInTheirAsciiForm(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, 'https://Bücher.example:8443/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1);

        self::assertTrue($hosts->includesHostOf(new Uri('https://xn--bcher-kva.example:8443/')));
        self::assertTrue($hosts->allowsUri(new Uri('https://bücher.example:8443/')));
    }

    #[Test]
    public function plainHttpIsAllowedOnlyOnHostsWithASiteOnPlainHttp(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, 'http://second.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1);

        self::assertFalse($hosts->allowsUri(new Uri('http://first.example/')));
        self::assertTrue($hosts->allowsUri(new Uri('http://second.example/')));
    }

    /**
     * A disabled language is not shown to visitors, but backend users may preview it.
     */
    #[Test]
    public function hostsOfDisabledLanguagesAreIncluded(): void
    {
        $this->writeSiteConfiguration('first', $this->buildSiteConfiguration(1, 'https://first.example/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
            array_replace($this->buildLanguageConfiguration('DE', 'https://first.de/'), ['enabled' => false]),
        ]);

        self::assertTrue($this->resolve(1)->includesHostOf(new Uri('https://first.de/')));
    }

    #[Test]
    public function baseVariantOfTheApplicationContextIsTheBase(): void
    {
        $this->writeSiteConfiguration(
            'second',
            array_replace($this->buildSiteConfiguration(7, 'https://second.example/'), [
                'baseVariants' => [['base' => 'https://second.testing.example/', 'condition' => 'applicationContext == "Testing"']],
            ]),
            [$this->buildDefaultLanguageConfiguration('EN', '/')],
        );

        $hosts = $this->resolve(1);

        self::assertTrue($hosts->includesHostOf(new Uri('https://second.testing.example/')));
        self::assertFalse($hosts->includesHostOf(new Uri('https://second.example/')));
    }

    #[Test]
    public function siteWithoutHostIsPreviewedOnTheHostAndPortOfTheBackend(): void
    {
        $this->writeSiteConfiguration('second', $this->buildSiteConfiguration(7, '/second/'), [
            $this->buildDefaultLanguageConfiguration('EN', '/'),
        ]);

        $hosts = $this->resolve(1, new Uri('https://backend.example:8443/typo3/preview'));

        self::assertTrue($hosts->includesHostOf(new Uri('https://backend.example:8443/second/')));
        self::assertFalse($hosts->includesHostOf(new Uri('https://backend.example/second/')));
    }

    private function resolve(int $backendUserId, ?Uri $backendUri = null): PreviewHosts
    {
        return $this->get(PreviewHostsResolver::class)->resolve(
            $this->setUpBackendUser($backendUserId),
            $backendUri ?? new Uri('https://backend.example/typo3/preview'),
        );
    }
}
