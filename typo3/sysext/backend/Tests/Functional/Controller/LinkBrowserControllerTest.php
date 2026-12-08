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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\LinkBrowserController;
use TYPO3\CMS\Backend\Form\Behavior\OnFieldChangeTrait;
use TYPO3\CMS\Backend\Form\Behavior\ReloadOnFieldChange;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LinkBrowserControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/backend/Tests/Functional/Fixtures/Extensions/test_templates_link_browser',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            [
                'TSconfig' => implode("\n", [
                    'TCEMAIN.linkHandler.properties.cssClass.items.10.value = global-class',
                    'TCEMAIN.linkHandler.url.cssClass.items.10.value = url-class',
                    'TCEMAIN.linkHandler.properties.target.default = global-target',
                    'TCEMAIN.linkHandler.properties.cssClass.default = global-class',
                    'TCEMAIN.linkHandler.url.target.default = url-target',
                    'TCEMAIN.linkHandler.url.cssClass.default = url-class',
                    'templates.typo3/cms-backend.1765203300 >',
                ]),
            ],
            ['uid' => 1]
        );
    }

    public static function cssClassItemsOfDisplayedLinkHandlerAreRenderedDataProvider(): \Generator
    {
        yield 'new link opens page tab' => [
            '',
            [],
            'global-class',
            'url-class',
        ];
        yield 'existing external link opens url tab' => [
            'https://typo3.org',
            [],
            'url-class',
            'global-class',
        ];
        yield 'url tab selected explicitly' => [
            '',
            ['act' => 'url'],
            'url-class',
            'global-class',
        ];
    }

    #[DataProvider('cssClassItemsOfDisplayedLinkHandlerAreRenderedDataProvider')]
    #[Test]
    public function cssClassItemsOfDisplayedLinkHandlerAreRendered(string $currentValue, array $queryParams, string $expectedClass, string $unexpectedClass): void
    {
        $content = $this->renderLinkBrowser($queryParams, [], $currentValue);

        self::assertStringContainsString('<typo3-backend-combobox-choice value="' . $expectedClass . '">', $content);
        self::assertStringNotContainsString('<typo3-backend-combobox-choice value="' . $unexpectedClass . '">', $content);
    }

    public static function defaultsOfDisplayedLinkHandlerArePrefilledDataProvider(): \Generator
    {
        yield 'page tab opened by default' => [
            [],
            [],
            'global-target',
            'global-class',
        ];
        yield 'url tab selected explicitly' => [
            ['act' => 'url'],
            [],
            'url-target',
            'url-class',
        ];
        yield 'url tab opened as the only allowed type' => [
            [],
            ['allowedTypes' => 'url'],
            'url-target',
            'url-class',
        ];
    }

    #[DataProvider('defaultsOfDisplayedLinkHandlerArePrefilledDataProvider')]
    #[Test]
    public function defaultsOfDisplayedLinkHandlerArePrefilled(array $queryParams, array $fieldParams, string $expectedTarget, string $expectedClass): void
    {
        $content = $this->renderLinkBrowser($queryParams, $fieldParams, '');

        self::assertMatchesRegularExpression('/name="ltarget"[^>]*value="' . $expectedTarget . '"/', $content);
        self::assertMatchesRegularExpression('/name="lclass"[^>]*value="' . $expectedClass . '"/', $content);
    }

    #[Test]
    public function defaultsAreNotAppliedToExistingLink(): void
    {
        $content = $this->renderLinkBrowser([], [], 'https://typo3.org');

        self::assertMatchesRegularExpression('/name="ltarget"[^>]*value=""/', $content);
        self::assertMatchesRegularExpression('/name="lclass"[^>]*value=""/', $content);
    }

    public static function fieldChangeFunctionsKeepTheirValueTypesAfterUrlRoundtripDataProvider(): \Generator
    {
        yield 'reload with confirmation' => [true, '"confirmation":true'];
        yield 'reload without confirmation' => [false, '"confirmation":false'];
    }

    #[Test]
    #[DataProvider('fieldChangeFunctionsKeepTheirValueTypesAfterUrlRoundtripDataProvider')]
    public function fieldChangeFunctionsKeepTheirValueTypesAfterUrlRoundtrip(bool $confirmation, string $expectedData): void
    {
        $items = [new ReloadOnFieldChange($confirmation)];
        $forwarded = new class {
            use OnFieldChangeTrait;

            public function forward(array $items): array
            {
                return $this->forwardOnFieldChangeQueryParams($items);
            }
        };
        // Query parameters are strings again once they went through the URL
        parse_str(http_build_query($forwarded->forward($items)), $roundtripped);

        $content = $this->renderLinkBrowser([], [], 'https://typo3.org', $roundtripped);

        self::assertMatchesRegularExpression('/setOnFieldChangeItems.{0,60}typo3-backend-form-reload/s', $content);
        self::assertStringContainsString('"name":"typo3-backend-form-reload","data":{' . $expectedData . '}', $content);
    }

    public static function templateOverridesOfPageTsConfigOfCurrentPageAreUsedDataProvider(): \Generator
    {
        yield 'page tab on root level' => [0, [], 'Page link browser template from extension test_templates_link_browser'];
        yield 'url tab on root level' => [0, ['act' => 'url'], 'Url link browser template from extension test_templates_link_browser'];
        yield 'page tab on page removing the override' => [1, [], ''];
        yield 'url tab on page removing the override' => [1, ['act' => 'url'], ''];
        yield 'page tab on subpage of page removing the override' => [2, [], ''];
        yield 'url tab on subpage of page removing the override' => [2, ['act' => 'url'], ''];
    }

    #[DataProvider('templateOverridesOfPageTsConfigOfCurrentPageAreUsedDataProvider')]
    #[Test]
    public function templateOverridesOfPageTsConfigOfCurrentPageAreUsed(int $pageId, array $queryParams, string $expectedOverride): void
    {
        $content = $this->renderLinkBrowser($queryParams, [], '', ['pid' => $pageId]);

        if ($expectedOverride !== '') {
            self::assertStringContainsString($expectedOverride, $content);
        } else {
            self::assertStringNotContainsString('from extension test_templates_link_browser', $content);
        }
    }

    private function renderLinkBrowser(array $queryParams, array $fieldParams, string $currentValue, array $additionalParams = []): string
    {
        $request = new ServerRequest('https://www.example.com/typo3/wizard/link/browse', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute('route', new Route('/wizard/link/browse', ['_identifier' => 'wizard_link']))
            ->withQueryParams(array_merge($queryParams, [
                'P' => array_merge([
                    'table' => 'tt_content',
                    'uid' => 1,
                    'pid' => 1,
                    'field' => 'header_link',
                    'formName' => 'editform',
                    'itemName' => 'data[tt_content][1][header_link]',
                    'currentValue' => $currentValue,
                    'params' => $fieldParams,
                ], $additionalParams),
            ]));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(LinkBrowserController::class)->mainAction($request)->getBody();
    }
}
