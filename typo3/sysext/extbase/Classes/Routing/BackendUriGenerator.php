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

namespace TYPO3\CMS\Extbase\Routing;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
readonly class BackendUriGenerator
{
    public function __construct(
        private DomainObjectArgumentsConverter $domainObjectArgumentsConverter,
        private UriBuilder $backendUriBuilder,
    ) {}

    public function generate(BackendLinkTarget $linkTarget, ServerRequestInterface $request, ?BackendUriGeneratorOptions $uriGeneratorOptions = null): UriInterface
    {
        $uriGeneratorOptions ??= new BackendUriGeneratorOptions();

        $arguments = [];
        if ($uriGeneratorOptions->mustAddGlobalGetParametersToArguments()) {
            $arguments = $request->getQueryParams();
            foreach ($uriGeneratorOptions->getExcludedArgumentsFromServerQueryStringAndGlobalGetParameters() as $argumentToBeExcluded) {
                $argumentArrayToBeExcluded = [];
                parse_str($argumentToBeExcluded, $argumentArrayToBeExcluded);
                $arguments = ArrayUtility::arrayDiffKeyRecursive($arguments, $argumentArrayToBeExcluded);
            }
        } else {
            $id = $request->getParsedBody()['id'] ?? $request->getQueryParams()['id'] ?? null;
            if ($id !== null) {
                $arguments['id'] = $id;
            }
        }
        if ($linkTarget->getPageId() !== null) {
            $arguments['id'] = $linkTarget->getPageId();
        }

        $arguments = array_replace_recursive($arguments, $linkTarget->getArguments());
        $arguments = $this->domainObjectArgumentsConverter->convertDomainObjectsToIdentityArrays($arguments);
        $routeName = $linkTarget->getRoute();
        unset($arguments['route'], $arguments['token']);

        $referenceType = $uriGeneratorOptions->isAbsoluteUriRenderingEnabled()
            ? UriBuilder::ABSOLUTE_URL
            : UriBuilder::ABSOLUTE_PATH;

        try {
            $uriString = (string)$this->backendUriBuilder->buildUriFromRoute($routeName, $arguments, $referenceType);
        } catch (RouteNotFoundException) {
            $uriString = '';
        }

        if ($linkTarget->getFragment() !== null) {
            $uriString .= '#' . $linkTarget->getFragment();
        }
        return new Uri($uriString);
    }
}
