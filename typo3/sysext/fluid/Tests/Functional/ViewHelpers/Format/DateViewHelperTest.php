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

namespace TYPO3\CMS\Fluid\Tests\Functional\ViewHelpers\Format;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\Core\ViewHelper\Exception;
use TYPO3Fluid\Fluid\View\TemplateView;

final class DateViewHelperTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    /**
     * Backup of current timezone, it is manipulated in tests
     */
    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = @date_default_timezone_get();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'Y-m-d';
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    #[Test]
    public function viewHelperFormatsDateCorrectly(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="1980-12-13"></f:format.date>');
        self::assertSame('1980-12-13', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperRespectsCustomFormat(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date format="d.m.Y">1980-02-01</f:format.date>');
        self::assertSame('01.02.1980', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperAcceptsStrftimeFormat(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date format="%Y-%m-%d">1980-02-01</f:format.date>');
        self::assertSame('1980-02-01', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperUsesLocaleOfSiteLanguageForStrftimeFormatInFrontend(): void
    {
        $request = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(0, 'de-DE', new Uri('/'), []));
        $context = $this->get(RenderingContextFactory::class)->create([], $request);
        $context->getTemplatePaths()->setTemplateSource('<f:format.date format="%A">2012-09-01</f:format.date>');
        self::assertSame('Samstag', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperReturnsEmptyStringIfChildrenIsEmpty(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date></f:format.date>');
        self::assertSame('', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperReturnsCurrentDateIfEmptyStringIsGiven(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date=""></f:format.date>');
        self::assertSame(date('Y-m-d', $GLOBALS['EXEC_TIME']), new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperUsesDefaultIfNoSystemFormatIsAvailable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = '';
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date>@1391876733</f:format.date>');
        self::assertSame('2014-02-08', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperUsesSystemFormat(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'l, j. M y';
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date>@1391876733</f:format.date>');
        self::assertSame('Saturday, 8. Feb 14', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperCanUseIntegersAsTagContent(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:for each="{1391876733:\'1391876734\'}" as="i" iteration="iterator" key="k"><f:format.date>{k}</f:format.date></f:for>');
        self::assertSame('2014-02-08', new TemplateView($context)->render());
    }

    /**
     * No deprecation notice using PHP 8.1+ should be thrown when format is null
     */
    #[Test]
    public function viewHelperUsesSystemFormatWhenFormatWithNullValueIsGiven(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'l, j. M y';
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('{f:format.date(date: "@1645115363", format:"{undefinedVariable}")}');
        self::assertSame('Thursday, 17. Feb 22', new TemplateView($context)->render());
    }

    #[Test]
    public function viewHelperThrowsExceptionWithOriginalMessageIfDateStringCantBeParsed(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionCode(1241722579);
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date>foo</f:format.date>');
        new TemplateView($context)->render();
    }

    #[Test]
    public function viewHelperUsesChildNodesWithTimestamp(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date>1359891658</f:format.date>');
        self::assertEquals('2013-02-03', new TemplateView($context)->render());
    }

    #[Test]
    public function dateArgumentHasPriorityOverChildNodes(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="1980-12-12">1359891658</f:format.date>');
        self::assertEquals('1980-12-12', new TemplateView($context)->render());
    }

    #[Test]
    public function relativeDateCalculationWorksWithoutBase(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="now" format="Y"/>');
        self::assertEquals(date('Y'), new TemplateView($context)->render());
    }

    #[Test]
    public function baseArgumentIsConsideredForRelativeDate(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="-1 year" base="2017-01-01" format="Y"/>');
        self::assertEquals('2016', new TemplateView($context)->render());
    }

    #[Test]
    public function baseArgumentDoesNotAffectAbsoluteTime(): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="@1435784732" base="1485907200" format="Y"/>');
        self::assertEquals('2015', new TemplateView($context)->render());
    }

    public static function viewHelperRespectsTimezoneDataProvider(): array
    {
        return [
            'integer, Europe/Berlin' => [
                'Europe/Berlin',
                1359891658, // 2013-02-03 11:40 UTC
                '2013-02-03 12:40',
            ],
            'integer, Asia/Riyadh' => [
                'Asia/Riyadh',
                1359891658, // 2013-02-03 11:40 UTC
                '2013-02-03 14:40',
            ],
            'string, Europe/Berlin UTC' => [
                'Europe/Berlin',
                '@1359891658',
                '2013-02-03 12:40',
            ],
            'string, Europe/Berlin Moscow' => [
                'Europe/Berlin',
                '03/Oct/2000:14:55:36 +0400',
                '2000-10-03 12:55',
            ],
            'string, Asia/Riyadh UTC' => [
                'Asia/Riyadh',
                '@1359891658',
                '2013-02-03 14:40',
            ],
            'string, Asia/Riyadh Moscow' => [
                'Asia/Riyadh',
                '03/Oct/2000:14:55:36 +0400',
                '2000-10-03 13:55',
            ],

        ];
    }

    public static function viewHelperRespectsTimezoneForObjectsDataProvider(): array
    {
        return [
            'mutable object' => [
                'Asia/Riyadh',
                new \DateTime('@1359891658'), // 2013-02-03 11:40 UTC
                '2013-02-03 14:40',
            ],
            'immutable object' => [
                'Asia/Riyadh',
                new \DateTimeImmutable('@1359891658'), // 2013-02-03 11:40 UTC
                '2013-02-03 14:40',
            ],
        ];
    }

    #[Test]
    #[DataProvider('viewHelperRespectsTimezoneDataProvider')]
    public function viewHelperRespectsDefaultTimezone(string $timezone, mixed $date, string $expected): void
    {
        date_default_timezone_set($timezone);
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getVariableProvider()->add('date', $date);
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="{date}" format="Y-m-d H:i"/>');
        self::assertEquals($expected, new TemplateView($context)->render());
    }

    #[Test]
    #[DataProvider('viewHelperRespectsTimezoneDataProvider')]
    #[DataProvider('viewHelperRespectsTimezoneForObjectsDataProvider')]
    public function viewHelperRespectsTimezone(string $timezone, mixed $date, string $expected): void
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getVariableProvider()->add('date', $date);
        $context->getVariableProvider()->add('timezone', $timezone);
        $context->getTemplatePaths()->setTemplateSource('<f:format.date timezone="{timezone}" date="{date}" format="Y-m-d H:i"/>');
        self::assertEquals($expected, new TemplateView($context)->render());
    }

    public static function viewHelperUsesIcuBasedPatternDataProvider(): \Generator
    {
        yield 'default value in english' => [
            '10:55:36 on a Tuesday',
            'HH:mm:ss \'on a\' cccc',
            'en-US',
        ];
        yield 'quarter of the year in french' => [
            '4e trimestre',
            'QQQQ',
            'fr',
        ];
        yield 'quarter of the year - no locale' => [
            '4th quarter of 2000',
            'QQQQ \'of\' yyyy',
        ];
    }

    #[DataProvider('viewHelperUsesIcuBasedPatternDataProvider')]
    #[Test]
    public function viewHelperUsesIcuBasedPattern(string $expected, string|int $pattern, ?string $locale = null): void
    {
        $date = '03/Oct/2000:14:55:36 +0400';
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getTemplatePaths()->setTemplateSource('<f:format.date date="' . $date . '" pattern="' . $pattern . '" locale="' . $locale . '"/>');
        self::assertEquals($expected, new TemplateView($context)->render());
    }
}
