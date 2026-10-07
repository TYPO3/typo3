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

namespace TYPO3\CMS\Backend\Tests\Functional\Configuration\TCA;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Configuration\TCA\UserFunctions;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UserFunctionsTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    public static function getSiteLanguageTitleDataProvider(): \Generator
    {
        yield 'enabled language' => [
            'row' => ['uid' => 0, 'languageId' => 0, 'enabled' => true, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            'expected' => ' English [0] (en_US.UTF-8) Base: /',
        ];
        yield 'disabled language' => [
            'row' => ['uid' => 1, 'languageId' => 1, 'enabled' => false, 'title' => 'German', 'locale' => 'de_DE.UTF-8', 'base' => '/de/'],
            'expected' => '[Disabled] German [1] (de_DE.UTF-8) Base: /de/',
        ];
        yield 'new language' => [
            'row' => ['uid' => 'NEW123', 'languageId' => PHP_INT_MAX],
            'expected' => '[New language]',
        ];
    }

    #[DataProvider('getSiteLanguageTitleDataProvider')]
    #[Test]
    public function getSiteLanguageTitleUsesRawRow(array $row, string $expected): void
    {
        $parameters = ['row' => $row, 'title' => ''];
        new UserFunctions()->getSiteLanguageTitle($parameters);
        self::assertSame($expected, $parameters['title']);
    }

    public static function getRouteTitleDataProvider(): \Generator
    {
        yield 'uri route' => [
            'row' => ['type' => 'uri', 'route' => 'robots.txt', 'source' => 't3://page?uid=1'],
            'expected' => 'robots.txt redirects to t3://page?uid=1',
        ];
        yield 'uri route without source' => [
            'row' => ['type' => 'uri', 'route' => 'robots.txt', 'source' => ''],
            'expected' => 'robots.txt redirects to [Undefined]',
        ];
        yield 'static text route' => [
            'row' => ['type' => 'staticText', 'route' => 'robots.txt'],
            'expected' => 'robots.txt',
        ];
    }

    #[DataProvider('getRouteTitleDataProvider')]
    #[Test]
    public function getRouteTitleUsesRawRow(array $row, string $expected): void
    {
        $parameters = ['row' => $row, 'title' => ''];
        new UserFunctions()->getRouteTitle($parameters);
        self::assertSame($expected, $parameters['title']);
    }

    public static function getErrorHandlingTitleDataProvider(): \Generator
    {
        yield 'page' => [
            'row' => ['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=2'],
            'expected' => '404: t3://page?uid=2',
        ];
        yield 'fluid' => [
            'row' => ['errorCode' => 500, 'errorHandler' => 'Fluid', 'errorFluidTemplate' => 'EXT:site/Error.html'],
            'expected' => '500: EXT:site/Error.html',
        ];
        yield 'php' => [
            'row' => ['errorCode' => 0, 'errorHandler' => 'PHP', 'errorPhpClassFQCN' => 'Vendor\\Handler'],
            'expected' => '0: Vendor\\Handler',
        ];
    }

    #[DataProvider('getErrorHandlingTitleDataProvider')]
    #[Test]
    public function getErrorHandlingTitleUsesRawRow(array $row, string $expected): void
    {
        $parameters = ['row' => $row, 'title' => ''];
        new UserFunctions()->getErrorHandlingTitle($parameters);
        self::assertSame($expected, $parameters['title']);
    }
}
