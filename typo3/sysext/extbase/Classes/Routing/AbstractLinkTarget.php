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
abstract class AbstractLinkTarget
{
    /**
     * @var array<string, mixed>
     */
    private array $arguments = [];
    private ?string $fragment = null;

    /**
     * @return list<string>
     */
    abstract protected function getForbiddenArguments(): array;

    private function checkIfArgumentCanBeSet(string $argumentName): void
    {
        if (in_array($argumentName, $this->getForbiddenArguments(), true)) {
            throw new \InvalidArgumentException(
                sprintf('Argument %s must not be set', $argumentName),
                1604143231
            );
        }
    }

    #[\NoDiscard]
    public function withArgument(string $argumentName, mixed $argumentValue): static
    {
        $this->checkIfArgumentCanBeSet($argumentName);

        $arguments = $this->arguments;
        $arguments[$argumentName] = $argumentValue;

        return clone($this, ['arguments' => $arguments]);
    }

    #[\NoDiscard]
    public function withAddedArgument(string $argumentName, mixed $argumentValue): static
    {
        $this->checkIfArgumentCanBeSet($argumentName);

        if (isset($this->arguments[$argumentName])) {
            throw new \InvalidArgumentException(
                sprintf('Argument %s is already set and cannot be overridden. Use withArgument() instead', $argumentName),
                1604143203
            );
        }

        $arguments = $this->arguments;
        $arguments[$argumentName] = $argumentValue;

        return clone($this, ['arguments' => $arguments]);
    }

    #[\NoDiscard]
    public function withoutArguments(): static
    {
        return clone($this, ['arguments' => []]);
    }

    #[\NoDiscard]
    public function withFragment(string $fragment): static
    {
        if ($fragment === '') {
            throw new \InvalidArgumentException(
                sprintf(
                    'Argument $fragment of method %s must not be an empty string. To unset the fragment, use withoutFragment() instead',
                    __METHOD__
                ),
                1603811949
            );
        }

        return clone($this, ['fragment' => $fragment]);
    }

    #[\NoDiscard]
    public function withoutFragment(): static
    {
        return clone($this, ['fragment' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function getFragment(): ?string
    {
        return $this->fragment;
    }
}
