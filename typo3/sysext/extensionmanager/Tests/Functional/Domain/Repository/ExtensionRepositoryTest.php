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

namespace TYPO3\CMS\Extensionmanager\Tests\Functional\Domain\Repository;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extensionmanager\Domain\ExtensionCatalogueInterface;
use TYPO3\CMS\Extensionmanager\Domain\FallbackPackageResolver;
use TYPO3\CMS\Extensionmanager\Domain\Model\PackageIdentifier;
use TYPO3\CMS\Extensionmanager\Domain\PackageResolverInterface;
use TYPO3\CMS\Extensionmanager\Domain\Repository\ExtensionRepository;
use TYPO3\CMS\Extensionmanager\Domain\TerExtensionCatalogue;
use TYPO3\CMS\Extensionmanager\Tests\Functional\Fixtures\TerApiFake;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ExtensionRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'extensionmanager',
    ];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = TerApiFake::cacheConfiguration();
        parent::setUp();
    }

    /**
     * The list views depend on the contract, not on an implementation, so the
     * container has to hand one out. Without the alias in Services.yaml the
     * "Get Extensions" module cannot be instantiated at all.
     */
    #[Test]
    public function theExtensionCatalogueContractIsServedByTheTerCatalogue(): void
    {
        self::assertInstanceOf(TerExtensionCatalogue::class, $this->get(ExtensionCatalogueInterface::class));
    }

    /**
     * Resolving a package is a different question from browsing the catalogue:
     * the FAIR document of the extension answers it, the TER REST API when
     * that cannot.
     */
    #[Test]
    public function thePackageResolverContractIsServedByTheFairResolverWithTheRestApiAsFallback(): void
    {
        self::assertInstanceOf(FallbackPackageResolver::class, $this->get(PackageResolverInterface::class));
    }

    #[Test]
    public function getByPackageIdentifierResolvesThePackageThroughTheTerApi(): void
    {
        TerApiFake::register([
            'ext_dependency' => [
                ['number' => '1.0.0', 'artifact_sha256' => str_repeat('a', 64)],
                ['number' => '1.1.0'],
            ],
        ]);

        $extension = $this->get(ExtensionRepository::class)
            ->getByPackageIdentifier(new PackageIdentifier('ext_dependency', '1.0.0', 'ter'));

        self::assertSame('ext_dependency', $extension->extensionKey);
        self::assertSame('1.0.0', $extension->version);
        self::assertSame('ter', $extension->remote);
        self::assertSame(str_repeat('a', 64), $extension->artifactSha256);
        self::assertTrue($extension->resolvedFromRemote);
    }
}
