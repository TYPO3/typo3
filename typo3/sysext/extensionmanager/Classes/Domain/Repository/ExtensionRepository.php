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

namespace TYPO3\CMS\Extensionmanager\Domain\Repository;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Domain\Model\PackageIdentifier;
use TYPO3\CMS\Extensionmanager\Domain\PackageResolverInterface;
use TYPO3\CMS\Extensionmanager\Exception\ExtensionNotFoundException;
use TYPO3\CMS\Extensionmanager\Remote\ApiRequestFailedException;
use TYPO3\CMS\Extensionmanager\Remote\TerApiClient;
use TYPO3\CMS\Extensionmanager\Remote\TerExtensionMapper;
use TYPO3\CMS\Extensionmanager\Remote\UnsupportedVersionConstraintException;

/**
 * Resolves the packages TER offers for download, by key, by version or by
 * version range, through the TER REST API.
 *
 * Versions TER flags as insecure are left out of every lookup that picks a
 * version to install. The lookups addressing one specific version return it
 * regardless, so the security state of an installed version can be told.
 *
 * With "offlineMode" enabled, TER is not asked and nothing is found.
 *
 * @internal This class is a specific domain repository implementation and is not part of the Public TYPO3 API.
 */
readonly class ExtensionRepository implements PackageResolverInterface
{
    private const string REMOTE_IDENTIFIER = 'ter';

    public function __construct(
        private TerApiClient $client,
        private TerExtensionMapper $mapper,
        private ExtensionConfiguration $extensionConfiguration,
    ) {}

    /**
     * All installable versions of an extension, highest version first.
     *
     * @param string $extensionKey the extension key or the composer name
     * @return Extension[]
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function findByExtensionKeyOrderedByVersion(string $extensionKey): array
    {
        return array_values(array_filter(
            $this->findAllVersions($extensionKey),
            // "Outdated" (-2) is a recommendation, not a block - TER still
            // serves its download - so only "insecure" (-1) is left out here.
            static fn(Extension $extension): bool => $extension->reviewState !== -1
        ));
    }

    /**
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function findOneByPackageIdentifier(PackageIdentifier $packageIdentifier): ?Extension
    {
        if ($packageIdentifier->remote !== self::REMOTE_IDENTIFIER) {
            return null;
        }
        return $this->findOneByExtensionKeyAndVersion($packageIdentifier->packageKey, $packageIdentifier->version);
    }

    /**
     * Same as findOneByPackageIdentifier(), but for callers which can not deal
     * with an unknown package.
     *
     * @throws ExtensionNotFoundException
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function getByPackageIdentifier(PackageIdentifier $packageIdentifier): Extension
    {
        $extension = $this->findOneByPackageIdentifier($packageIdentifier);
        if ($extension === null) {
            throw new ExtensionNotFoundException(
                'No extension found for package key "' . $packageIdentifier->packageKey . '" in version "'
                    . $packageIdentifier->version . '" of remote "' . $packageIdentifier->remote . '".',
                1784926081
            );
        }
        return $extension;
    }

    /**
     * @param string $version (example: 4.3.10)
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function findOneByExtensionKeyAndVersion(string $extensionKey, string $version): ?Extension
    {
        foreach ($this->findAllVersions($extensionKey) as $extension) {
            if ($extension->version === $version) {
                return $extension;
            }
        }
        return null;
    }

    /**
     * Installable versions of an extension within a range of integer versions,
     * highest version first. A bound of 0 leaves that side of the range open.
     *
     * @param string $extensionKey the extension key or the composer name
     * @return Extension[]
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function findByVersionRangeAndExtensionKeyOrderedByVersion(string $extensionKey, int $lowestVersion = 0, int $highestVersion = 0, bool $includeCurrentVersion = true): array
    {
        return array_values(array_filter(
            $this->findByExtensionKeyOrderedByVersion($extensionKey),
            static function (Extension $extension) use ($lowestVersion, $highestVersion, $includeCurrentVersion): bool {
                $version = $extension->integerVersion;
                if ($lowestVersion !== 0 && ($includeCurrentVersion ? $version < $lowestVersion : $version <= $lowestVersion)) {
                    return false;
                }
                if ($highestVersion !== 0) {
                    // Without a lower bound, $includeCurrentVersion applies to the upper one
                    $excludeHighest = $lowestVersion === 0 && !$includeCurrentVersion;
                    if ($excludeHighest ? $version >= $highestVersion : $version > $highestVersion) {
                        return false;
                    }
                }
                return true;
            }
        ));
    }

    /**
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    public function findHighestAvailableVersion(string $extensionKey): ?Extension
    {
        return $this->findByExtensionKeyOrderedByVersion($extensionKey)[0] ?? null;
    }

    /**
     * Every version TER has of an extension, highest version first.
     *
     * @return Extension[]
     * @throws ApiRequestFailedException
     * @throws UnsupportedVersionConstraintException
     */
    private function findAllVersions(string $identifier): array
    {
        if ((bool)$this->extensionConfiguration->get('extensionmanager', 'offlineMode')) {
            return [];
        }
        $extensionKey = $this->resolveExtensionKey($identifier);
        if ($extensionKey === null) {
            return [];
        }
        $remoteExtension = $this->client->getExtension($extensionKey);
        if ($remoteExtension === null) {
            return [];
        }
        $extensions = [];
        foreach ($this->client->getVersions($extensionKey) as $version) {
            $extensions[] = $this->mapper->map($remoteExtension, $version, self::REMOTE_IDENTIFIER);
        }
        return $extensions;
    }

    /**
     * A dependency may name the composer package instead of the extension key.
     * TER is asked for it by search, which matches composer names, and only an
     * exact match counts.
     */
    private function resolveExtensionKey(string $identifier): ?string
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }
        if (!str_contains($identifier, '/')) {
            return $identifier;
        }
        foreach ($this->client->query($identifier, 0, 1, 50)->extensions as $remoteExtension) {
            if (strcasecmp($remoteExtension->composerName, $identifier) === 0) {
                return $remoteExtension->key;
            }
        }
        return null;
    }
}
