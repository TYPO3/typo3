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

/**
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
final class FrontendUriGeneratorOptions
{
    private bool $renderAbsoluteUri = false;
    private ?QueryStringMode $addGlobalGetParametersToArguments = null;
    /**
     * @var list<string>
     */
    private array $excludedArgumentsFromGlobalGetParameters = [];
    private bool $linkToAccessRestrictedPages = false;
    private bool $addNoCacheQueryArgument = false;

    #[\NoDiscard]
    public function withAbsoluteUriRenderingEnabled(): self
    {
        return clone($this, ['renderAbsoluteUri' => true]);
    }

    #[\NoDiscard]
    public function withGlobalGetParametersAddedToArguments(): self
    {
        return clone($this, ['addGlobalGetParametersToArguments' => QueryStringMode::Trusted]);
    }

    /**
     * Like withGlobalGetParametersAddedToArguments(), but also includes GET parameters that are not
     * mapped through page routing (i.e. not part of the site's route enhancers).
     */
    #[\NoDiscard]
    public function withUntrustedGlobalGetParametersAddedToArguments(): self
    {
        return clone($this, ['addGlobalGetParametersToArguments' => QueryStringMode::Untrusted]);
    }

    /**
     * @param list<string> $arguments
     */
    #[\NoDiscard]
    public function withExcludedArgumentsFromGlobalGetParameters(array $arguments): self
    {
        return clone($this, ['excludedArgumentsFromGlobalGetParameters' => $arguments]);
    }

    #[\NoDiscard]
    public function withLinksToAccessRestrictedPagesEnabled(): self
    {
        return clone($this, ['linkToAccessRestrictedPages' => true]);
    }

    #[\NoDiscard]
    public function withNoCacheQueryArgumentEnabled(): self
    {
        return clone($this, ['addNoCacheQueryArgument' => true]);
    }

    public function isAbsoluteUriRenderingEnabled(): bool
    {
        return $this->renderAbsoluteUri;
    }

    public function getGlobalGetParametersMode(): ?QueryStringMode
    {
        return $this->addGlobalGetParametersToArguments;
    }

    /**
     * @return list<string>
     */
    public function getExcludedArgumentsFromGlobalGetParameters(): array
    {
        return $this->excludedArgumentsFromGlobalGetParameters;
    }

    public function isLinkingToAccessRestrictedPagesEnabled(): bool
    {
        return $this->linkToAccessRestrictedPages;
    }

    public function mustAddNoCacheQueryArgument(): bool
    {
        return $this->addNoCacheQueryArgument;
    }
}
