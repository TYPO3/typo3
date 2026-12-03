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

namespace TYPO3\CMS\Core\Preview;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;

/**
 * This class holds the sites and hosts of a preview. For each base of a site language
 * on HTTP or HTTPS with a host, it keeps the site identifier, the host and the scheme.
 * A host is in lower case and in its ASCII form, with its port unless that is the
 * default port of the scheme. PreviewHostsResolver creates it for a backend user.
 *
 * includesSite() and includesHostOf() check the site and the host each on its own.
 *
 * @internal
 */
final readonly class PreviewHosts
{
    /**
     * The most bytes that the origins may take in frame-src, so that the response still
     * fits into the header buffer of a web server.
     */
    public const MAX_FRAME_SOURCES_LENGTH = 2048;

    /**
     * @var list<array{siteIdentifier: string, host: string, scheme: string}>
     */
    private array $bases;

    /**
     * @param list<PreviewBase> $bases
     */
    public function __construct(array $bases)
    {
        $normalizedBases = [];
        foreach ($bases as $base) {
            if (!in_array(strtolower($base->base->getScheme()), ['http', 'https'], true) || $base->base->getHost() === '') {
                continue;
            }
            $normalizedBases[] = [
                'siteIdentifier' => $base->siteIdentifier,
                'host' => $this->hostOf($base->base),
                'scheme' => strtolower($base->base->getScheme()),
            ];
        }
        $this->bases = $normalizedBases;
    }

    public function isEmpty(): bool
    {
        return $this->bases === [];
    }

    /**
     * The origins of the hosts for frame-src, or none if they take more than
     * MAX_FRAME_SOURCES_LENGTH bytes.
     *
     * @return list<UriValue>
     */
    public function getFrameSources(): array
    {
        $origins = [];
        foreach ($this->bases as $base) {
            $origins[] = $base['scheme'] . '://' . $base['host'];
        }
        $origins = array_values(array_unique($origins));
        if (strlen(implode(' ', $origins)) > self::MAX_FRAME_SOURCES_LENGTH) {
            return [];
        }
        return array_map(static fn(string $origin): UriValue => new UriValue($origin), $origins);
    }

    public function includesSite(string $identifier): bool
    {
        return in_array($identifier, array_column($this->bases, 'siteIdentifier'), true);
    }

    /**
     * Whether the host of the address, with its port, is one of the hosts. It ignores the
     * scheme of the address.
     */
    public function includesHostOf(UriInterface $uri): bool
    {
        return in_array($this->hostOf($uri), array_column($this->bases, 'host'), true);
    }

    /**
     * Whether an absolute address on HTTP or HTTPS without user information leads to one
     * of the hosts. It refuses plain HTTP to a host whose sites use HTTPS only.
     *
     * This method judges the address as parsed. A browser reads some addresses differently
     * from a URI parser. A caller with an address from a link must first refuse a tab or a
     * line break, a leading or trailing control character, and a backslash before the query.
     */
    public function allowsUri(UriInterface $uri): bool
    {
        if (!in_array($uri->getScheme(), ['http', 'https'], true)) {
            return false;
        }
        if ($uri->getUserInfo() !== '') {
            return false;
        }
        if ($uri->getScheme() === 'http' && in_array($this->hostOf($uri), $this->getHttpsOnlyHosts(), true)) {
            return false;
        }
        return $this->includesHostOf($uri);
    }

    /**
     * The hosts whose sites have a base on HTTPS and none on plain HTTP. The browser sends
     * an address on plain HTTP to such a host in the clear, before the site redirects to
     * HTTPS.
     *
     * @return list<string>
     */
    private function getHttpsOnlyHosts(): array
    {
        $plainHosts = [];
        $secureHosts = [];
        foreach ($this->bases as $base) {
            if ($base['scheme'] === 'https') {
                $secureHosts[] = $base['host'];
                continue;
            }
            $plainHosts[] = $base['host'];
        }
        return array_values(array_unique(array_diff($secureHosts, $plainHosts)));
    }

    private function hostOf(UriInterface $uri): string
    {
        $host = $this->normalizeHost($uri->getHost());
        if ($uri->getPort() === null) {
            return $host;
        }
        return $host . ':' . $uri->getPort();
    }

    /**
     * Browsers send an internationalized domain name in its ASCII form. SiteMatcher
     * compares this form.
     */
    private function normalizeHost(string $host): string
    {
        if ($host === '') {
            return '';
        }
        $asciiHost = idn_to_ascii($host);
        if ($asciiHost === false) {
            return strtolower($host);
        }
        return strtolower($asciiHost);
    }
}
