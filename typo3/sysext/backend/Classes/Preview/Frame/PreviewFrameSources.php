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

namespace TYPO3\CMS\Backend\Preview\Frame;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Preview\PreviewHosts;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\PolicyRegistry;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;

/**
 * Allows the sites that a backend view shows in a frame in the `frame-src` directive
 * of the current backend response.
 *
 * @internal
 */
final readonly class PreviewFrameSources
{
    public function __construct(
        private PolicyRegistry $policyRegistry,
    ) {}

    /**
     * Allows the origin and not the address of the page. A CSP source with a path
     * allows only this path, and the browser blocks a link in the frame to another
     * page of the site. The policy of the backend already allows a relative address.
     */
    public function allowOriginOf(UriInterface $uri): void
    {
        if ($uri->getScheme() === '') {
            return;
        }
        if ($uri->getHost() === '') {
            return;
        }
        $origin = $uri->withUserInfo('')->withPath('')->withQuery('')->withFragment('');
        $this->policyRegistry->appendMutationCollection(new MutationCollection(
            new Mutation(MutationMode::Extend, Directive::FrameSrc, UriValue::fromUri($origin))
        ));
    }

    /**
     * Allows all hosts of a preview in `frame-src` of the current response, so that a
     * link in the frame can lead to a page on another host.
     */
    public function allowHosts(PreviewHosts $hosts): void
    {
        $sources = $hosts->getFrameSources();
        if ($sources === []) {
            return;
        }
        $this->policyRegistry->appendMutationCollection(new MutationCollection(
            new Mutation(MutationMode::Extend, Directive::FrameSrc, ...$sources)
        ));
    }
}
