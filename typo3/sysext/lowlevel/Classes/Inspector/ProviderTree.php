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

namespace TYPO3\CMS\Lowlevel\Inspector;

use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableEntry;
use TYPO3\CMS\Core\Console\TreeBrowser\BrowsableTree;
use TYPO3\CMS\Lowlevel\ConfigurationModuleProvider\ProviderRegistry;

/**
 * The providers of the Configuration module as a tree for the interactive browser.
 * A provider is read when it is first needed, and its data is kept for the session.
 *
 * @internal
 */
final class ProviderTree implements BrowsableTree
{
    /**
     * @var array<string, mixed>
     */
    private array $configurations;

    /**
     * @param list<array{identifier: string, label: string, group: string, groupLabel: string}> $providers
     * @param array<string, mixed> $configurations data already read, by provider identifier
     */
    public function __construct(
        private readonly ProviderRegistry $providerRegistry,
        private readonly array $providers,
        array $configurations = [],
    ) {
        $this->configurations = $configurations;
    }

    public function getTitle(): string
    {
        return 'Providers';
    }

    public function getEntries(): array
    {
        return array_map(
            static fn(array $provider): BrowsableEntry => new BrowsableEntry($provider['identifier'], $provider['label'], $provider['groupLabel']),
            $this->providers
        );
    }

    public function load(string $identifier): mixed
    {
        if (array_key_exists($identifier, $this->configurations)) {
            return $this->configurations[$identifier];
        }
        try {
            return $this->configurations[$identifier] = $this->providerRegistry->getProvider($identifier)->getConfiguration();
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf('Provider "%s" cannot be shown on the command line: %s', $identifier, $e->getMessage()), 1795264318, $e);
        }
    }

    public function supportsLabels(): bool
    {
        return true;
    }
}
