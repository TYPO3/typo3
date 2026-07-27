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

namespace TYPO3\CMS\Extensionmanager\Tests\Unit\Domain\Repository;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Domain\Model\PackageIdentifier;
use TYPO3\CMS\Extensionmanager\Domain\Repository\ExtensionRepository;
use TYPO3\CMS\Extensionmanager\Exception\ExtensionNotFoundException;
use TYPO3\CMS\Extensionmanager\Remote\Dto\TerExtension;
use TYPO3\CMS\Extensionmanager\Remote\Dto\TerExtensionListResult;
use TYPO3\CMS\Extensionmanager\Remote\Dto\TerExtensionVersion;
use TYPO3\CMS\Extensionmanager\Remote\TerApiClient;
use TYPO3\CMS\Extensionmanager\Remote\TerExtensionMapper;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ExtensionRepositoryTest extends UnitTestCase
{
    #[Test]
    public function findByExtensionKeyOrderedByVersionLeavesOutInsecureVersions(): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => -1, '1.1.0' => 0, '2.0.0' => 0]]));

        self::assertSame(['2.0.0', '1.1.0'], $this->versionsOf($subject->findByExtensionKeyOrderedByVersion('news')));
    }

    /**
     * "Outdated" is a recommendation, not a block: TER still serves its download.
     * See #92217.
     */
    #[Test]
    public function findByExtensionKeyOrderedByVersionKeepsOutdatedVersions(): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => -1, '2.0.0' => -2, '3.0.0' => 0]]));

        self::assertSame(['3.0.0', '2.0.0'], $this->versionsOf($subject->findByExtensionKeyOrderedByVersion('news')));
    }

    #[Test]
    public function findByExtensionKeyOrderedByVersionReturnsNothingForAnExtensionUnknownToTer(): void
    {
        $subject = $this->createSubject($this->createClient([]));

        self::assertSame([], $subject->findByExtensionKeyOrderedByVersion('unknown'));
    }

    #[Test]
    public function findOneByExtensionKeyAndVersionAlsoFindsAnInsecureVersion(): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => -1, '1.1.0' => 0]]));

        $extension = $subject->findOneByExtensionKeyAndVersion('news', '1.0.0');

        self::assertSame('1.0.0', $extension?->version);
        self::assertSame(-1, $extension->reviewState);
        self::assertNull($subject->findOneByExtensionKeyAndVersion('news', '3.0.0'));
    }

    #[Test]
    public function findOneByPackageIdentifierResolvesARemotePackage(): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => 0]]));

        $extension = $subject->findOneByPackageIdentifier(new PackageIdentifier('news', '1.0.0', 'ter'));

        self::assertSame('news', $extension?->extensionKey);
        self::assertSame('ter', $extension->remote);
        self::assertTrue($extension->resolvedFromRemote);
    }

    #[Test]
    public function findOneByPackageIdentifierDoesNotAskTerForAnotherRemote(): void
    {
        $client = $this->createMock(TerApiClient::class);
        $client->expects($this->never())->method('getExtension');

        self::assertNull($this->createSubject($client)->findOneByPackageIdentifier(new PackageIdentifier('news', '1.0.0', 'other')));
    }

    #[Test]
    public function getByPackageIdentifierThrowsForAnUnknownPackage(): void
    {
        $this->expectException(ExtensionNotFoundException::class);
        $this->expectExceptionCode(1784926081);

        $this->createSubject($this->createClient(['news' => ['1.0.0' => 0]]))
            ->getByPackageIdentifier(new PackageIdentifier('news', '2.0.0', 'ter'));
    }

    #[Test]
    public function findHighestAvailableVersionLeavesOutInsecureVersions(): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => 0, '2.0.0' => -1]]));

        self::assertSame('1.0.0', $subject->findHighestAvailableVersion('news')?->version);
    }

    public static function versionRangeDataProvider(): \Generator
    {
        yield 'no bounds' => [0, 0, true, ['3.0.0', '2.0.0', '1.0.0']];
        yield 'both bounds, including' => [1000000, 2000000, true, ['2.0.0', '1.0.0']];
        yield 'both bounds, excluding the lower one' => [1000000, 2000000, false, ['2.0.0']];
        yield 'lower bound, including' => [2000000, 0, true, ['3.0.0', '2.0.0']];
        yield 'lower bound, excluding' => [2000000, 0, false, ['3.0.0']];
        yield 'upper bound, including' => [0, 2000000, true, ['2.0.0', '1.0.0']];
        yield 'upper bound, excluding' => [0, 2000000, false, ['1.0.0']];
    }

    #[Test]
    #[DataProvider('versionRangeDataProvider')]
    public function findByVersionRangeAndExtensionKeyOrderedByVersionAppliesTheBounds(int $lowest, int $highest, bool $includeCurrentVersion, array $expected): void
    {
        $subject = $this->createSubject($this->createClient(['news' => ['1.0.0' => 0, '2.0.0' => 0, '3.0.0' => 0]]));

        self::assertSame(
            $expected,
            $this->versionsOf($subject->findByVersionRangeAndExtensionKeyOrderedByVersion('news', $lowest, $highest, $includeCurrentVersion))
        );
    }

    #[Test]
    public function aComposerNameIsResolvedToTheExtensionKeyBySearch(): void
    {
        $client = $this->createClient(['content_blocks' => ['5.0.0' => 0]]);
        $client->method('query')->willReturnCallback(static fn(string $search): TerExtensionListResult => new TerExtensionListResult(2, [
            new TerExtension('content_blocks_extra', composerName: $search . '-extra'),
            new TerExtension('content_blocks', composerName: $search),
        ]));

        $extensions = $this->createSubject($client)->findByExtensionKeyOrderedByVersion('friendsoftypo3/content-blocks');

        self::assertCount(1, $extensions);
        self::assertSame('content_blocks', $extensions[0]->extensionKey);
    }

    #[Test]
    public function terIsNotAskedInOfflineMode(): void
    {
        $client = $this->createMock(TerApiClient::class);
        $client->expects($this->never())->method('getExtension');
        $client->expects($this->never())->method('getVersions');

        $subject = $this->createSubject($client, true);

        self::assertSame([], $subject->findByExtensionKeyOrderedByVersion('news'));
        self::assertNull($subject->findOneByExtensionKeyAndVersion('news', '1.0.0'));
    }

    /**
     * @param array<string, array<string, int>> $extensions extension key => version => review state
     */
    private function createClient(array $extensions): TerApiClient&Stub
    {
        $client = self::createStub(TerApiClient::class);
        $client->method('getExtension')->willReturnCallback(
            static fn(string $key): ?TerExtension => isset($extensions[$key]) ? new TerExtension($key, composerName: 'vendor/' . $key) : null
        );
        $client->method('getVersions')->willReturnCallback(static function (string $key) use ($extensions): array {
            $versions = [];
            foreach ($extensions[$key] ?? [] as $number => $reviewState) {
                $versions[] = new TerExtensionVersion((string)$number, reviewState: $reviewState);
            }
            usort($versions, static fn(TerExtensionVersion $a, TerExtensionVersion $b): int => version_compare($b->number, $a->number));
            return $versions;
        });
        return $client;
    }

    private function createSubject(TerApiClient $client, bool $offlineMode = false): ExtensionRepository
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($offlineMode);
        return new ExtensionRepository($client, new TerExtensionMapper(), $extensionConfiguration);
    }

    /**
     * @param Extension[] $extensions
     * @return string[]
     */
    private function versionsOf(array $extensions): array
    {
        return array_map(static fn(Extension $extension): string => $extension->version, $extensions);
    }
}
