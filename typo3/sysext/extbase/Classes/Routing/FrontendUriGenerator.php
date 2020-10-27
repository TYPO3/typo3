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
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
readonly class FrontendUriGenerator
{
    public function __construct(
        private DomainObjectArgumentsConverter $domainObjectArgumentsConverter,
        private ExtensionService $extensionService,
    ) {}

    public function generate(FrontendLinkTarget $linkTarget, ServerRequestInterface $request, ?FrontendUriGeneratorOptions $uriGeneratorOptions = null, ?string $extensionName = null): UriInterface
    {
        // @see https://docs.typo3.org/m/typo3/reference-typoscript/main/en-us/Functions/Typolink.html

        $uriGeneratorOptions ??= new FrontendUriGeneratorOptions();

        $typolinkConfiguration = [];
        $typolinkConfiguration['parameter'] = $linkTarget->getPageId();
        if ($linkTarget->getPageType() !== 0) {
            $typolinkConfiguration['parameter'] .= ',' . $linkTarget->getPageType();
        } elseif ($linkTarget->getFormat() !== '') {
            $targetPageType = $this->extensionService->getTargetPageTypeByFormat(
                $extensionName,
                $linkTarget->getFormat()
            );
            $typolinkConfiguration['parameter'] .= ',' . $targetPageType;
        }
        if ($linkTarget->getArguments() !== []) {
            $arguments = $this->domainObjectArgumentsConverter->convertDomainObjectsToIdentityArrays($linkTarget->getArguments());
            $typolinkConfiguration['queryParameters'] = $arguments;
        }
        $queryStringMode = $uriGeneratorOptions->getGlobalGetParametersMode();
        if ($queryStringMode !== null) {
            $typolinkConfiguration['addQueryString'] = match ($queryStringMode) {
                QueryStringMode::Trusted => true,
                QueryStringMode::Untrusted => 'untrusted',
            };

            $excludedArguments = $uriGeneratorOptions->getExcludedArgumentsFromGlobalGetParameters();
            if ($excludedArguments !== []) {
                $typolinkConfiguration['addQueryString.'] = [
                    'exclude' => implode(',', $excludedArguments),
                ];
            }
        }
        if ($linkTarget->getLanguage() !== null) {
            $typolinkConfiguration['language'] = $linkTarget->getLanguage();
        }

        if ($uriGeneratorOptions->mustAddNoCacheQueryArgument()) {
            $typolinkConfiguration['no_cache'] = 1;
        }
        if ($linkTarget->getFragment() !== null) {
            $typolinkConfiguration['section'] = $linkTarget->getFragment();
        }
        if ($uriGeneratorOptions->isLinkingToAccessRestrictedPagesEnabled() === true) {
            $typolinkConfiguration['linkAccessRestrictedPages'] = 1;
        }
        if ($uriGeneratorOptions->isAbsoluteUriRenderingEnabled()) {
            $typolinkConfiguration['forceAbsoluteUrl'] = true;
            if ($linkTarget->getScheme() !== null) {
                $typolinkConfiguration['forceAbsoluteUrl.']['scheme'] = $linkTarget->getScheme();
            }
        }

        $contentObjectRenderer = $request->getAttribute('currentContentObject');
        if (!$contentObjectRenderer instanceof ContentObjectRenderer) {
            throw new \RuntimeException('Extbase UriBuilder needs a ContentObjectRenderer on its request', 1779442754);
        }

        return new Uri($contentObjectRenderer->createUrl($typolinkConfiguration));
    }
}
