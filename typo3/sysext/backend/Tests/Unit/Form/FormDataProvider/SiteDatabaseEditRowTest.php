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

namespace TYPO3\CMS\Backend\Tests\Unit\Form\FormDataProvider;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Configuration\SiteTcaConfiguration;
use TYPO3\CMS\Backend\Form\FormDataProvider\SiteDatabaseEditRow;
use TYPO3\CMS\Core\Configuration\Processor\Placeholder\EnvPlaceholderProcessor;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SiteDatabaseEditRowTest extends UnitTestCase
{
    public function setUp(): void
    {
        $this->backupEnvironment = true;
        parent::setUp();
        Environment::initialize(
            self::createStub(ApplicationContext::class),
            true,
            false,
            '',
            '',
            '',
            '',
            '',
            ''
        );
    }

    #[Test]
    public function addDataDoesNotChangeResultIfCommandIsNotEdit(): void
    {
        $input = [
            'command' => 'new',
            'foo' => 'bar',
        ];
        self::assertSame($input, new SiteDatabaseEditRow(self::createStub(SiteFinder::class), self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input));
    }

    #[Test]
    public function addDataDoesNotChangeResultIfDatabaseRowIsNotEmpty(): void
    {
        $input = [
            'command' => 'edit',
            'databaseRow' => [
                'foo' => 'bar',
            ],
        ];
        self::assertSame($input, new SiteDatabaseEditRow(self::createStub(SiteFinder::class), self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input));
    }

    #[Test]
    public function addDataThrowsExceptionIfTableNameIsNotExpected(): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'foo',
        ];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1520886234);
        new SiteDatabaseEditRow(self::createStub(SiteFinder::class), self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input);
    }

    #[Test]
    public function addDataSetsDataForSysSite(): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'site',
            'vanillaUid' => 23,
            'customData' => [
                'siteIdentifier' => 'main',
            ],
        ];
        $rowData = [
            'foo' => 'bar',
            'rootPageId' => 42,
            'someArray' => [
                'foo' => 'bar',
            ],
            'selectMultipleSideBySide' => [
                'foo/bar',
                'baz',
            ],
        ];
        $siteFinderMock = $this->createMock(SiteFinder::class);
        $siteStub = self::createStub(Site::class);
        $siteFinderMock->expects($this->atMost(PHP_INT_MAX))->method('getSiteByRootPageId')->with(23)->willReturn($siteStub);
        $siteStub->method('getIdentifier')->willReturn('testident');
        $siteConfiguration = $this->createMock(SiteConfiguration::class);
        $siteConfiguration->expects($this->atMost(PHP_INT_MAX))->method('load')->with('testident')->willReturn($rowData);
        GeneralUtility::addInstance(SiteConfiguration::class, $siteConfiguration);

        $siteTca = [
            'site' => [
                'columns' => [
                    'selectMultipleSideBySide' => [
                        'config' => [
                            'type' => 'select',
                            'renderType' => 'selectMultipleSideBySide',
                        ],
                    ],
                ],
            ],
        ];
        $siteTcaConfigurationStub = self::createStub(SiteTcaConfiguration::class);
        $siteTcaConfigurationStub->method('getTca')->willReturn($siteTca);

        $expected = $input;
        $expected['databaseRow'] = [
            'uid' => 42,
            'identifier' => 'main',
            'rootPageId' => 42,
            'pid' => 0,
            'foo' => 'bar',
            'selectMultipleSideBySide' => 'foo/bar,baz',
        ];

        self::assertEquals($expected, new SiteDatabaseEditRow($siteFinderMock, $siteTcaConfigurationStub, self::createStub(EnvPlaceholderProcessor::class))->addData($input));
    }

    #[Test]
    public function addDataThrowsExceptionWithInvalidErrorHandling(): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'site_errorhandling',
            'vanillaUid' => 23,
            'inlineTopMostParentUid' => 5,
            'inlineParentFieldName' => 'invalid',
        ];
        $rowData = [
            'foo' => 'bar',
        ];
        $siteFinderMock = $this->createMock(SiteFinder::class);
        $siteStub = self::createStub(Site::class);
        $siteFinderMock->expects($this->atMost(PHP_INT_MAX))->method('getSiteByRootPageId')->with(5)->willReturn($siteStub);
        $siteStub->method('getIdentifier')->willReturn('testident');
        $siteConfiguration = $this->createMock(SiteConfiguration::class);
        $siteConfiguration->expects($this->atMost(PHP_INT_MAX))->method('load')->with('testident')->willReturn($rowData);
        GeneralUtility::addInstance(SiteConfiguration::class, $siteConfiguration);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1520886092);
        new SiteDatabaseEditRow($siteFinderMock, self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input);
    }

    #[Test]
    public function addDataThrowsExceptionWithInvalidLanguage(): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'site_language',
            'vanillaUid' => 23,
            'inlineTopMostParentUid' => 5,
            'inlineParentFieldName' => 'invalid',
        ];
        $rowData = [
            'foo' => 'bar',
        ];
        $siteFinderMock = $this->createMock(SiteFinder::class);
        $siteStub = self::createStub(Site::class);
        $siteFinderMock->expects($this->atMost(PHP_INT_MAX))->method('getSiteByRootPageId')->with(5)->willReturn($siteStub);
        $siteStub->method('getIdentifier')->willReturn('testident');
        $siteConfiguration = $this->createMock(SiteConfiguration::class);
        $siteConfiguration->expects($this->atMost(PHP_INT_MAX))->method('load')->with('testident')->willReturn($rowData);
        GeneralUtility::addInstance(SiteConfiguration::class, $siteConfiguration);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1520886092);
        new SiteDatabaseEditRow($siteFinderMock, self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input);
    }

    #[Test]
    public function addDataAddLanguageRow(): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'site_language',
            'vanillaUid' => 23,
            'inlineTopMostParentUid' => 5,
            'inlineParentFieldName' => 'languages',
        ];
        $rowData = [
            'languages' => [
                23 => [
                    'foo' => 'bar',
                ],
            ],
        ];
        $siteFinderMock = $this->createMock(SiteFinder::class);
        $siteStub = self::createStub(Site::class);
        $siteFinderMock->expects($this->atMost(PHP_INT_MAX))->method('getSiteByRootPageId')->with(5)->willReturn($siteStub);
        $siteStub->method('getIdentifier')->willReturn('testident');
        $siteConfiguration = $this->createMock(SiteConfiguration::class);
        $siteConfiguration->expects($this->atMost(PHP_INT_MAX))->method('load')->with('testident')->willReturn($rowData);
        GeneralUtility::addInstance(SiteConfiguration::class, $siteConfiguration);

        $expected = $input;
        $expected['databaseRow'] = [
            'foo' => 'bar',
            'uid' => 23,
            'pid' => 0,
        ];

        self::assertEquals($expected, new SiteDatabaseEditRow($siteFinderMock, self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input));
    }

    public static function addDataConvertsFallbackTypeOfLanguageRowDataProvider(): array
    {
        return [
            'strict removes default language from fallback chain' => [
                ['languageId' => 1, 'fallbackType' => 'strict', 'fallbacks' => '2,0'],
                'overlays',
                '2',
            ],
            'fallback appends default language to fallback chain' => [
                ['languageId' => 1, 'fallbackType' => 'fallback', 'fallbacks' => '2'],
                'overlays',
                '2,0',
            ],
            'missing fallback type keeps fallback chain' => [
                ['languageId' => 1, 'fallbacks' => '2,0'],
                'overlays',
                '2,0',
            ],
            'free fallback type drops fallback chain' => [
                ['languageId' => 1, 'fallbackType' => 'free', 'fallbacks' => '2,0'],
                'free',
                '',
            ],
            'language mode is kept, fallback type is ignored' => [
                ['languageId' => 1, 'languageMode' => 'free', 'fallbackType' => 'fallback', 'fallbacks' => '2,0'],
                'free',
                '2,0',
            ],
        ];
    }

    #[DataProvider('addDataConvertsFallbackTypeOfLanguageRowDataProvider')]
    #[Test]
    public function addDataConvertsFallbackTypeOfLanguageRow(array $languageConfiguration, string $expectedLanguageMode, string $expectedFallbacks): void
    {
        $input = [
            'command' => 'edit',
            'tableName' => 'site_language',
            'vanillaUid' => 1,
            'inlineTopMostParentUid' => 5,
            'inlineParentFieldName' => 'languages',
        ];
        $siteFinderStub = self::createStub(SiteFinder::class);
        $siteStub = self::createStub(Site::class);
        $siteFinderStub->method('getSiteByRootPageId')->willReturn($siteStub);
        $siteStub->method('getIdentifier')->willReturn('testident');
        $siteConfigurationStub = self::createStub(SiteConfiguration::class);
        $siteConfigurationStub->method('load')->willReturn(['languages' => [1 => $languageConfiguration]]);
        GeneralUtility::addInstance(SiteConfiguration::class, $siteConfigurationStub);

        $result = new SiteDatabaseEditRow($siteFinderStub, self::createStub(SiteTcaConfiguration::class), self::createStub(EnvPlaceholderProcessor::class))->addData($input);

        self::assertSame($expectedLanguageMode, $result['databaseRow']['languageMode']);
        self::assertSame($expectedFallbacks, $result['databaseRow']['fallbacks']);
        self::assertArrayNotHasKey('fallbackType', $result['databaseRow']);
    }
}
