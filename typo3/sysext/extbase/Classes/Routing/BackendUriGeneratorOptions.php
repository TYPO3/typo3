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
final class BackendUriGeneratorOptions
{
    private bool $renderAbsoluteUri = false;
    private bool $addGlobalGetParametersToArguments = false;
    /**
     * @var list<string>
     */
    private array $excludedArgumentsFromServerQueryStringAndGlobalGetParameters = [];

    #[\NoDiscard]
    public function withAbsoluteUriRenderingEnabled(): self
    {
        return clone($this, ['renderAbsoluteUri' => true]);
    }

    #[\NoDiscard]
    public function withGlobalGetParametersAddedToArguments(): self
    {
        return clone($this, ['addGlobalGetParametersToArguments' => true]);
    }

    /**
     * @param list<string> $arguments
     */
    #[\NoDiscard]
    public function withExcludedArgumentsFromServerQueryStringAndGlobalGetParameters(array $arguments): self
    {
        return clone($this, ['excludedArgumentsFromServerQueryStringAndGlobalGetParameters' => $arguments]);
    }

    public function isAbsoluteUriRenderingEnabled(): bool
    {
        return $this->renderAbsoluteUri;
    }

    public function mustAddGlobalGetParametersToArguments(): bool
    {
        return $this->addGlobalGetParametersToArguments;
    }

    /**
     * @return list<string>
     */
    public function getExcludedArgumentsFromServerQueryStringAndGlobalGetParameters(): array
    {
        return $this->excludedArgumentsFromServerQueryStringAndGlobalGetParameters;
    }
}
