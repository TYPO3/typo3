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

namespace TYPO3\CMS\Core\Tests\Unit\Preview;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Preview\PreviewBase;
use TYPO3\CMS\Core\Preview\PreviewHosts;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PreviewHostsTest extends UnitTestCase
{
    private function createHosts(): PreviewHosts
    {
        return new PreviewHosts([
            new PreviewBase('main', new Uri('https://example.com/')),
            new PreviewBase('main', new Uri('https://example.de/')),
            new PreviewBase('shop', new Uri('https://example.com/shop/')),
            new PreviewBase('intranet', new Uri('https://intranet.example:8443/')),
        ]);
    }

    #[Test]
    public function sitesAreKnown(): void
    {
        $hosts = $this->createHosts();

        self::assertTrue($hosts->includesSite('shop'));
        self::assertTrue($hosts->includesSite('intranet'));
        self::assertFalse($hosts->includesSite('blog'));
        self::assertFalse($hosts->isEmpty());
        self::assertTrue((new PreviewHosts([]))->isEmpty());
    }

    #[Test]
    public function frameSourcesAreTheOriginsOfTheHosts(): void
    {
        self::assertEquals(
            [new UriValue('https://example.com'), new UriValue('https://example.de'), new UriValue('https://intranet.example:8443')],
            $this->createHosts()->getFrameSources()
        );
    }

    #[Test]
    public function frameSourcesAreTheOriginsWithinTheLimit(): void
    {
        $sources = (new PreviewHosts($this->createBasesWithOriginsOfLength(31, 64)))->getFrameSources();

        self::assertCount(31, $sources);
    }

    #[Test]
    public function frameSourcesAreLeftOutWhenTheOriginsExceedTheLimit(): void
    {
        $sources = (new PreviewHosts($this->createBasesWithOriginsOfLength(32, 64)))->getFrameSources();

        self::assertSame([], $sources);
    }

    #[Test]
    public function frameSourcesCountEachOriginOnce(): void
    {
        $bases = $this->createBasesWithOriginsOfLength(31, 64);
        $bases[] = new PreviewBase('site-de', new Uri((string)$bases[0]->base . 'de/'));

        self::assertCount(31, (new PreviewHosts($bases))->getFrameSources());
    }

    public static function hostsOfAddressesDataProvider(): \Generator
    {
        yield 'host of a site' => ['https://example.de/page', true];
        yield 'host in upper case' => ['https://EXAMPLE.de/page', true];
        yield 'host on plain HTTP' => ['http://example.de/page', true];
        yield 'host with its port' => ['https://intranet.example:8443/', true];
        yield 'host without its port' => ['https://intranet.example/', false];
        yield 'another host' => ['https://example.org/', false];
        yield 'host with the default port of its scheme' => ['https://example.de:443/', true];
        yield 'host with a trailing dot' => ['https://example.de./', false];
        yield 'address without a host' => ['/page', false];
    }

    #[Test]
    #[DataProvider('hostsOfAddressesDataProvider')]
    public function hostsOfAddressesAreIncluded(string $address, bool $included): void
    {
        self::assertSame($included, $this->createHosts()->includesHostOf(new Uri($address)));
    }

    #[Test]
    public function basesWithoutHostOrOnAnotherSchemeAreLeftOut(): void
    {
        $hosts = new PreviewHosts([
            new PreviewBase('relative', new Uri('/relative/')),
            new PreviewBase('scheme-relative', new Uri('//scheme-relative.example/')),
            new PreviewBase('socket', new Uri('wss://socket.example/')),
        ]);

        self::assertTrue($hosts->isEmpty());
        self::assertFalse($hosts->includesSite('scheme-relative'));
        self::assertFalse($hosts->includesHostOf(new Uri('/page')));
        self::assertFalse($hosts->allowsUri(new Uri('http://scheme-relative.example/')));
        self::assertSame([], $hosts->getFrameSources());
    }

    #[Test]
    public function ipv6HostsAreComparedWithTheirPort(): void
    {
        $hosts = new PreviewHosts([new PreviewBase('main', new Uri('https://[2001:db8::1]:8443/'))]);

        self::assertTrue($hosts->includesHostOf(new Uri('https://[2001:DB8::1]:8443/page')));
        self::assertFalse($hosts->includesHostOf(new Uri('https://[2001:db8::1]/page')));
    }

    public static function addressesDataProvider(): \Generator
    {
        yield 'host of a site' => ['https://example.de/page', true];
        yield 'host in upper case' => ['https://EXAMPLE.de/page', true];
        yield 'host with its port' => ['https://intranet.example:8443/', true];
        yield 'host without its port' => ['https://intranet.example/', false];
        yield 'another host' => ['https://example.org/', false];
        yield 'user information' => ['https://editor@example.com/', false];
        yield 'another scheme' => ['wss://example.com/', false];
        yield 'address without a scheme' => ['//example.com/', false];
        yield 'address without a host' => ['/page', false];
    }

    #[Test]
    #[DataProvider('addressesDataProvider')]
    public function addressesOfTheHostsAreAllowed(string $address, bool $allowed): void
    {
        self::assertSame($allowed, $this->createHosts()->allowsUri(new Uri($address)));
    }

    public static function plainHttpDataProvider(): \Generator
    {
        yield 'address on plain HTTP of a host whose site uses HTTPS' => ['http://secure.example/page', false];
        yield 'address on HTTPS of a host whose site uses HTTPS' => ['https://secure.example/page', true];
        yield 'address on plain HTTP of a host whose site uses plain HTTP' => ['http://plain.example/page', true];
        yield 'address on HTTPS of a host whose site uses plain HTTP' => ['https://plain.example/page', true];
        yield 'address on plain HTTP of a host with sites on both' => ['http://mixed.example/page', true];
    }

    /**
     * A host that also has a site on plain HTTP stays allowed on plain HTTP.
     */
    #[Test]
    #[DataProvider('plainHttpDataProvider')]
    public function addressesOnPlainHttpAreNotAllowedOnHostsWhoseSitesUseHttpsOnly(string $address, bool $allowed): void
    {
        $hosts = new PreviewHosts([
            new PreviewBase('secure', new Uri('https://secure.example/')),
            new PreviewBase('plain', new Uri('http://plain.example/')),
            new PreviewBase('mixed', new Uri('https://mixed.example/')),
            new PreviewBase('mixed', new Uri('http://mixed.example/en/')),
        ]);

        self::assertSame($allowed, $hosts->allowsUri(new Uri($address)));
    }

    #[Test]
    public function internationalizedDomainNamesAreComparedInTheirAsciiForm(): void
    {
        $hosts = new PreviewHosts([
            new PreviewBase('books', new Uri('https://Bücher.example:8443/')),
        ]);

        self::assertTrue($hosts->includesHostOf(new Uri('https://xn--bcher-kva.example:8443/')));
        self::assertTrue($hosts->allowsUri(new Uri('https://xn--bcher-kva.example:8443/page')));
        self::assertTrue($hosts->allowsUri(new Uri('https://BÜCHER.example:8443/page')));
        self::assertFalse($hosts->allowsUri(new Uri('https://xn--bcher-kva.example/page')));
        self::assertEquals([new UriValue('https://xn--bcher-kva.example:8443')], $hosts->getFrameSources());
    }

    /**
     * @return list<PreviewBase>
     */
    private function createBasesWithOriginsOfLength(int $count, int $length): array
    {
        $bases = [];
        for ($i = 1; $i <= $count; $i++) {
            $host = str_pad('site' . $i . '-', $length - strlen('https://.example'), 'x') . '.example';
            $bases[] = new PreviewBase('site' . $i, new Uri('https://' . $host . '/'));
        }
        return $bases;
    }
}
