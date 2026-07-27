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

namespace TYPO3\CMS\Extensionmanager\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Extensionmanager\Domain\Model\DownloadQueue;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Remote\ExtensionDownloaderRemoteInterface;
use TYPO3\CMS\Extensionmanager\Remote\RemoteRegistry;
use TYPO3\CMS\Extensionmanager\Service\ExtensionManagementService;
use TYPO3\CMS\Extensionmanager\Utility\DependencyUtility;
use TYPO3\CMS\Extensionmanager\Utility\FileHandlingUtility;
use TYPO3\CMS\Extensionmanager\Utility\InstallUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
#[BackupGlobals(true)]
final class ExtensionManagementServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private ExtensionManagementService $managementService;
    private DependencyUtility&MockObject $dependencyUtilityMock;
    private InstallUtility&MockObject $installUtilityMock;
    private DownloadQueue $downloadQueue;
    private ExtensionDownloaderRemoteInterface&MockObject $remoteMock;
    private FileHandlingUtility&Stub $fileHandlingUtilityStub;

    public function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['extensionmanager']['offlineMode'] = false;
        $this->remoteMock = $this->createMock(ExtensionDownloaderRemoteInterface::class);
        $remoteRegistryMock = $this->createMock(RemoteRegistry::class);
        $remoteRegistryMock->expects($this->atMost(PHP_INT_MAX))->method('hasRemote')->with(self::anything())->willReturn(true);
        $remoteRegistryMock->expects($this->atMost(PHP_INT_MAX))->method('getRemote')->with(self::anything())->willReturn($this->remoteMock);
        $this->fileHandlingUtilityStub = self::createStub(FileHandlingUtility::class);

        $this->downloadQueue = new DownloadQueue();
        $this->managementService = new ExtensionManagementService(
            $remoteRegistryMock,
            $this->fileHandlingUtilityStub,
            $this->downloadQueue,
            new NoopEventDispatcher()
        );

        $this->dependencyUtilityMock = $this->createMock(DependencyUtility::class);
        $this->installUtilityMock = $this->createMock(InstallUtility::class);

        $this->managementService->injectDependencyUtility($this->dependencyUtilityMock);
        $this->managementService->injectInstallUtility($this->installUtilityMock);
    }

    #[Test]
    public function installDownloadsExtensionIfNecessary(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foobar';
        $extension->version = '1.0.0';
        // a package resolved from a remote needs to be downloaded
        $extension->resolvedFromRemote = true;
        $extension->remote = 'ter';

        $this->remoteMock->expects($this->once())->method('downloadExtension')->with(
            $extension->extensionKey,
            $extension->version,
            $this->fileHandlingUtilityStub,
            $extension->md5hash,
            'Local'
        );
        $this->managementService->installExtension($extension);
    }

    #[Test]
    public function installExtensionReturnsFalseIfDependenciesCannotBeResolved(): void
    {
        $extension = new Extension();
        $this->dependencyUtilityMock->expects($this->atLeastOnce())->method('setSkipDependencyCheck')->with(false);
        $this->dependencyUtilityMock->expects($this->atLeastOnce())->method('checkDependencies')->with($extension);
        $this->dependencyUtilityMock->method('hasDependencyErrors')->willReturn(true);

        $result = $this->managementService->installExtension($extension);
        self::assertFalse($result);
    }

    #[Test]
    public function installExtensionWillReturnInstalledExtensions(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foo';

        $result = $this->managementService->installExtension($extension);
        self::assertSame(['installed' => ['foo' => 'foo']], $result);
    }

    #[Test]
    public function installExtensionWillReturnDownloadedExtensions(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foo';
        $extension->remote = 'ter';
        $this->downloadQueue->addExtensionToQueue($extension);
        $this->installUtilityMock->expects($this->atMost(PHP_INT_MAX))->method('enrichExtensionWithDetails')->with('foo')->willReturn([
            'key' => 'foo',
            'remote' => 'ter',
        ]);
        $this->installUtilityMock->expects($this->atLeastOnce())->method('reloadAvailableExtensions');
        $this->installUtilityMock->expects($this->atLeastOnce())->method('install')->with('foo');

        $result = $this->managementService->installExtension($extension);
        self::assertSame(['downloaded' => ['foo' => $extension], 'installed' => ['foo' => 'foo']], $result);
    }

    #[Test]
    public function installExtensionWillReturnUpdatedExtensions(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foo';
        $extension->remote = 'ter';
        $this->downloadQueue->addExtensionToQueue($extension, 'update');
        $this->installUtilityMock->expects($this->atMost(PHP_INT_MAX))->method('enrichExtensionWithDetails')->with('foo')->willReturn([
            'key' => 'foo',
            'remote' => 'ter',
        ]);
        $this->installUtilityMock->expects($this->atLeastOnce())->method('reloadAvailableExtensions');

        // an extension update will uninstall the extension and install it again
        $this->installUtilityMock->expects($this->atLeastOnce())->method('uninstall')->with('foo');
        $this->installUtilityMock->expects($this->atLeastOnce())->method('install')->with('foo');

        $result = $this->managementService->installExtension($extension);

        self::assertSame(['updated' => ['foo' => $extension], 'installed' => ['foo' => 'foo']], $result);
    }

    #[Test]
    public function markExtensionForDownloadAddsExtensionToDownloadQueueAndChecksDependencies(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foo';
        $this->dependencyUtilityMock->method('hasDependencyErrors')->willReturn(false);
        $this->dependencyUtilityMock->expects($this->once())->method('checkDependencies')->with($extension);

        $this->managementService->markExtensionForDownload($extension);

        self::assertSame(['download' => ['foo' => $extension]], $this->downloadQueue->getExtensionQueue());
    }

    #[Test]
    public function markExtensionForUpdateAddsExtensionToUpdateQueueAndChecksDependencies(): void
    {
        $extension = new Extension();
        $extension->extensionKey = 'foo';
        $this->dependencyUtilityMock->method('hasDependencyErrors')->willReturn(false);
        $this->dependencyUtilityMock->expects($this->once())->method('checkDependencies')->with($extension);

        $this->managementService->markExtensionForUpdate($extension);

        self::assertSame(['update' => ['foo' => $extension]], $this->downloadQueue->getExtensionQueue());
    }
}
