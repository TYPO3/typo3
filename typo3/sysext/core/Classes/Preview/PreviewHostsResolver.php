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

use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\WebMountSiteFinder;

/**
 * This class resolves the sites and hosts that a backend user may preview. These are the
 * sites of the web mounts, in the languages that the backend user has access to. It
 * resolves a base without a host against the address of the backend, because the site
 * then runs on the backend host.
 *
 * @internal
 */
final readonly class PreviewHostsResolver
{
    public function __construct(private WebMountSiteFinder $webMountSiteFinder) {}

    public function resolve(BackendUserAuthentication $backendUser, UriInterface $backendUri): PreviewHosts
    {
        $bases = [];
        foreach ($this->webMountSiteFinder->getSitesForBackendUser($backendUser) as $site) {
            foreach ($site->getAvailableLanguages($backendUser) as $language) {
                $bases[] = new PreviewBase($site->getIdentifier(), UriResolver::resolve($backendUri, $language->getBase()));
            }
        }
        return new PreviewHosts($bases);
    }
}
