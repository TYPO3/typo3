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

namespace TYPO3\CMS\Extensionmanager\Tests\Unit\Report;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extensionmanager\Domain\Model\Extension;
use TYPO3\CMS\Extensionmanager\Report\ExtensionStatus;
use TYPO3\CMS\Extensionmanager\Service\UnrecognizedExtensionFolderFinder;
use TYPO3\CMS\Extensionmanager\Utility\ListUtility;
use TYPO3\CMS\Reports\Status;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
final class ExtensionStatusTest extends UnitTestCase
{
    #[Test]
    public function getStatusReturnArrayContainsFiveEntries(): void
    {
        $report = $this->getMockBuilder(ExtensionStatus::class)
            ->onlyMethods(['getSecurityStatusOfExtensions', 'getUnrecognizedExtensionFoldersStatus'])
            ->disableOriginalConstructor()
            ->getMock();
        self::assertCount(5, $report->getStatus());
    }

    #[Test]
    public function getStatusReturnsOkForLoadedExtensionIfNoInsecureExtensionIsLoaded(): void
    {
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())
            ->willReturn(self::createStub(LanguageService::class));

        $listUtilityMock = $this->setUpRegistryStatusTests();
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        $statusObject = $status['extensionsSecurityStatusInstalled'];
        self::assertInstanceOf(Status::class, $statusObject);
        self::assertEquals(ContextualFeedbackSeverity::OK, $statusObject->getSeverity());
    }

    #[Test]
    public function getStatusReturnsErrorForLoadedExtensionIfInsecureExtensionIsLoaded(): void
    {
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())->willReturn($languageServiceStub);

        $listUtilityMock = $this->setUpRegistryStatusTests(-1);
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        $statusObject = $status['extensionsSecurityStatusInstalled'];
        self::assertInstanceOf(Status::class, $statusObject);
        self::assertEquals(ContextualFeedbackSeverity::ERROR, $statusObject->getSeverity());
    }

    #[Test]
    public function getStatusReturnsOkForExistingExtensionIfNoInsecureExtensionExists(): void
    {
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())->willReturn($languageServiceStub);

        $listUtilityMock = $this->setUpRegistryStatusTests(0, false);
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        foreach ($status as $statusObject) {
            self::assertInstanceOf(Status::class, $statusObject);
            self::assertEquals(ContextualFeedbackSeverity::OK, $statusObject->getSeverity());
        }
    }

    #[Test]
    public function getStatusReturnsWarningForExistingExtensionIfInsecureExtensionExistsButIsNotLoaded(): void
    {
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())->willReturn($languageServiceStub);

        $listUtilityMock = $this->setUpRegistryStatusTests(-1, false);
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        $statusObject = $status['extensionsSecurityStatusNotInstalled'];
        self::assertInstanceOf(Status::class, $statusObject);
        self::assertEquals(ContextualFeedbackSeverity::WARNING, $statusObject->getSeverity());
    }

    #[Test]
    public function getStatusReturnsWarningForLoadedExtensionIfOutdatedExtensionIsLoaded(): void
    {
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())->willReturn($languageServiceStub);

        $listUtilityMock = $this->setUpRegistryStatusTests(-2, true);
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        $statusObject = $status['extensionsOutdatedStatusInstalled'];
        self::assertInstanceOf(Status::class, $statusObject);
        self::assertEquals(ContextualFeedbackSeverity::WARNING, $statusObject->getSeverity());
    }

    #[Test]
    public function getStatusReturnsErrorForExistingExtensionIfOutdatedExtensionExists(): void
    {
        $languageServiceStub = self::createStub(LanguageService::class);
        $languageServiceFactoryMock = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactoryMock->expects($this->atMost(PHP_INT_MAX))->method('createFromUserPreferences')->with(self::anything())->willReturn($languageServiceStub);

        $listUtilityMock = $this->setUpRegistryStatusTests(-2, false);
        $subject = new ExtensionStatus(
            $listUtilityMock,
            $languageServiceFactoryMock,
            self::createStub(UnrecognizedExtensionFolderFinder::class),
        );
        $status = $subject->getStatus();
        $statusObject = $status['extensionsOutdatedStatusNotInstalled'];
        self::assertInstanceOf(Status::class, $statusObject);
        self::assertEquals(ContextualFeedbackSeverity::WARNING, $statusObject->getSeverity());
    }

    private function setUpRegistryStatusTests(
        int $reviewState = 0,
        bool $installed = true
    ): ListUtility&MockObject {
        $mockTerObject = new Extension();
        $mockTerObject->version = '1.0.6';
        $mockTerObject->reviewState = $reviewState;

        $eventDispatcher = self::createStub(EventDispatcherInterface::class);
        $mockListUtility = $this->getMockBuilder(ListUtility::class)->getMock();
        $mockListUtility->injectEventDispatcher($eventDispatcher);
        $mockListUtility
            ->expects($this->once())
            ->method('getAvailableAndInstalledExtensionsWithAdditionalInformation')
            ->willReturn([
                'enetcache' => [
                    'installed' => $installed,
                    'terObject' => $mockTerObject,
                ],
            ]);
        return $mockListUtility;
    }
}
