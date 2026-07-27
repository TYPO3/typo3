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

namespace TYPO3\CMS\Extensionmanager\Domain;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Domain\Model\PackageIdentifier;
use TYPO3\CMS\Extensionmanager\Exception\ExtensionNotFoundException;
use TYPO3\CMS\Extensionmanager\Remote\ApiRequestFailedException;
use TYPO3\CMS\Extensionmanager\Remote\UnsupportedVersionConstraintException;

/**
 * Asks one resolver, and falls back to a second one whenever the first cannot
 * answer, does not know the package, or sends a version constraint that
 * cannot be converted.
 *
 * Unlike browsing, resolving falls back on an empty answer as well: a FAIR
 * document lists a limited number of releases, and a version missing there
 * may well be known to the TER REST API. Nothing gets mixed - each question is
 * answered by one source. In offline mode only the fallback is asked, which
 * does not ask a remote either then.
 *
 * @internal This class is a specific ExtensionManager implementation and is not part of the Public TYPO3 API.
 */
readonly class FallbackPackageResolver implements PackageResolverInterface
{
    public function __construct(
        private PackageResolverInterface $resolver,
        private PackageResolverInterface $fallbackResolver,
        private LoggerInterface $logger,
        private ExtensionConfiguration $extensionConfiguration,
    ) {}

    public function getByPackageIdentifier(PackageIdentifier $packageIdentifier): Extension
    {
        if ($this->isOfflineMode()) {
            return $this->fallbackResolver->getByPackageIdentifier($packageIdentifier);
        }
        try {
            return $this->resolver->getByPackageIdentifier($packageIdentifier);
        } catch (ExtensionNotFoundException) {
            // The first resolver does not list it, the fallback may
        } catch (ApiRequestFailedException|UnsupportedVersionConstraintException $e) {
            $this->logFailure('getByPackageIdentifier', $e);
        }
        return $this->fallbackResolver->getByPackageIdentifier($packageIdentifier);
    }

    public function findOneByExtensionKeyAndVersion(string $extensionKey, string $version): ?Extension
    {
        return $this->ask(
            'findOneByExtensionKeyAndVersion',
            fn(): ?Extension => $this->resolver->findOneByExtensionKeyAndVersion($extensionKey, $version),
            fn(): ?Extension => $this->fallbackResolver->findOneByExtensionKeyAndVersion($extensionKey, $version)
        );
    }

    public function findHighestAvailableVersion(string $extensionKey): ?Extension
    {
        return $this->ask(
            'findHighestAvailableVersion',
            fn(): ?Extension => $this->resolver->findHighestAvailableVersion($extensionKey),
            fn(): ?Extension => $this->fallbackResolver->findHighestAvailableVersion($extensionKey)
        );
    }

    public function findByVersionRangeAndExtensionKeyOrderedByVersion(string $extensionKey, int $lowestVersion = 0, int $highestVersion = 0, bool $includeCurrentVersion = true): array
    {
        return $this->ask(
            'findByVersionRangeAndExtensionKeyOrderedByVersion',
            fn(): array => $this->resolver->findByVersionRangeAndExtensionKeyOrderedByVersion($extensionKey, $lowestVersion, $highestVersion, $includeCurrentVersion),
            fn(): array => $this->fallbackResolver->findByVersionRangeAndExtensionKeyOrderedByVersion($extensionKey, $lowestVersion, $highestVersion, $includeCurrentVersion)
        );
    }

    /**
     * @template T of Extension|null|array
     * @param \Closure(): T $primary
     * @param \Closure(): T $fallback
     * @return T
     */
    private function ask(string $question, \Closure $primary, \Closure $fallback): mixed
    {
        if ($this->isOfflineMode()) {
            return $fallback();
        }
        try {
            $answer = $primary();
        } catch (ApiRequestFailedException|UnsupportedVersionConstraintException $e) {
            $this->logFailure($question, $e);
            return $fallback();
        }
        return $answer === null || $answer === [] ? $fallback() : $answer;
    }

    private function isOfflineMode(): bool
    {
        return (bool)$this->extensionConfiguration->get('extensionmanager', 'offlineMode');
    }

    private function logFailure(string $question, ApiRequestFailedException|UnsupportedVersionConstraintException $e): void
    {
        $this->logger->notice(
            'Answering "{question}" by the fallback resolver, the first one could not answer: {reason}',
            ['question' => $question, 'reason' => $e->getMessage(), 'exception' => $e]
        );
    }
}
