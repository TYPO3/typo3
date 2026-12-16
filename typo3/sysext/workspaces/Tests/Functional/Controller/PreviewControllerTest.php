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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\PolicyProvider;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Workspaces\Controller\PreviewController;
use TYPO3\CMS\Workspaces\Preview\PreviewUriBuilder;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PreviewControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8', 'iso' => 'en'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF8', 'iso' => 'de'],
        'NL' => ['id' => 2, 'title' => 'Dutch', 'locale' => 'nl_NL.UTF8', 'iso' => 'nl'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/fe_groups.csv');
        $backendUser = $this->setUpBackendUser(1);
        $backendUser->workspace = 91;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(91));
        $this->get(Context::class)->setAspect(
            'visibility',
            VisibilityAspect::create()
                ->withIncludeHiddenPages(true)
                ->withIncludeHiddenContent(true)
                ->withIncludeScheduledRecords(true),
        );
        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://example.com/'),
                $this->buildLanguageConfiguration('DE', 'https://example.com/de/'),
                $this->buildLanguageConfiguration('NL', 'https://example.nl/'),
            ],
        );
    }

    public static function previewUrlsDataProvider(): array
    {
        return [
            'page without access restriction' => [
                2,
                ['path' => '/public', 'ADMCMD_simUser' => null],
                ['path' => '/public', 'ADMCMD_simUser' => null],
            ],
            'restricted page without draft version' => [
                3,
                ['path' => '/restricted', 'ADMCMD_simUser' => '1'],
                ['path' => '/restricted', 'ADMCMD_simUser' => '1'],
            ],
            'restricted page with draft version restricted to the same group' => [
                4,
                ['path' => '/restricted-modified', 'ADMCMD_simUser' => '1'],
                ['path' => '/restricted-modified', 'ADMCMD_simUser' => '1'],
            ],
            'page restricted in draft version only' => [
                5,
                ['path' => '/restricted-only-in-draft', 'ADMCMD_simUser' => null],
                ['path' => '/restricted-only-in-draft', 'ADMCMD_simUser' => '2'],
            ],
            'live and draft version restricted to different groups' => [
                6,
                ['path' => '/different-groups', 'ADMCMD_simUser' => '1'],
                ['path' => '/different-groups', 'ADMCMD_simUser' => '1,2'],
            ],
            'restricted page created in workspace' => [
                7,
                null,
                ['path' => '/new-restricted', 'ADMCMD_simUser' => '3'],
            ],
            'page shown at any login' => [
                10,
                ['path' => '/show-at-any-login', 'ADMCMD_simUser' => '1'],
                ['path' => '/show-at-any-login', 'ADMCMD_simUser' => '1'],
            ],
            'page with start time in the future' => [
                11,
                ['path' => '/scheduled', 'ADMCMD_simUser' => null],
                ['path' => '/scheduled', 'ADMCMD_simUser' => null],
            ],
            'page with end time in the past' => [
                12,
                ['path' => '/expired', 'ADMCMD_simUser' => null],
                ['path' => '/expired', 'ADMCMD_simUser' => null],
            ],
            'page with start time in the future in draft version only' => [
                13,
                ['path' => '/scheduled-in-draft', 'ADMCMD_simUser' => null],
                ['path' => '/scheduled-in-draft', 'ADMCMD_simUser' => null],
            ],
            'parent page needs a group, grandparent page starts in the future' => [
                32,
                ['path' => '/section/restricted/page', 'ADMCMD_simUser' => '1'],
                ['path' => '/section/restricted/page', 'ADMCMD_simUser' => '1'],
            ],
        ];
    }

    #[DataProvider('previewUrlsDataProvider')]
    #[Test]
    public function handleRequestRendersPreviewUrlsForPage(int $pageId, ?array $expectedLiveUrl, array $expectedDraftUrl): void
    {
        $content = $this->renderPreview($pageId);

        self::assertSame($expectedLiveUrl, $this->extractPreviewUrl($content, 'live'));
        self::assertSame($expectedDraftUrl, $this->extractPreviewUrl($content, 'workspace'));
    }

    public static function draftUrlOfTranslationCreatedInWorkspaceDataProvider(): array
    {
        return [
            'page without access restriction' => [
                8,
                ['path' => '/de/translated-in-draft-de', 'ADMCMD_simUser' => null],
            ],
            'restricted page' => [
                9,
                ['path' => '/de/restricted-translated-in-draft-de', 'ADMCMD_simUser' => '1'],
            ],
        ];
    }

    #[DataProvider('draftUrlOfTranslationCreatedInWorkspaceDataProvider')]
    #[Test]
    public function handleRequestRendersDraftUrlOfTranslationCreatedInWorkspace(int $pageId, array $expectedDraftUrl): void
    {
        $content = $this->renderPreview($pageId, 1);

        self::assertSame($expectedDraftUrl, $this->extractPreviewUrl($content, 'workspace'));
    }

    public static function draftUrlRendersDraftVersionInFrontendDataProvider(): array
    {
        return [
            'restricted page with draft version restricted to the same group' => [4, 'Restricted modified (draft)'],
            'page restricted in draft version only' => [5, 'Restricted only in draft (draft)'],
            'live and draft version restricted to different groups' => [6, 'Different groups (draft)'],
            'page with start time in the future' => [11, 'Scheduled'],
            'page with end time in the past' => [12, 'Expired'],
            'page with start time in the future in draft version only' => [13, 'Scheduled in draft (draft)'],
            'parent page needs a group, grandparent page starts in the future' => [32, 'Page in restricted section'],
            'grandparent page starts later than parent page' => [34, 'Page in scheduled subsection'],
            'parent page starts in the future in draft version only' => [35, 'Page below scheduled in draft'],
        ];
    }

    #[DataProvider('draftUrlRendersDraftVersionInFrontendDataProvider')]
    #[Test]
    public function draftUrlRendersDraftVersionInFrontend(int $pageId, string $expectedTitle): void
    {
        $this->setUpFrontendRootPage(1);
        $this->addTypoScriptToTemplateRecord(1, 'page = PAGE' . LF . 'page.10 = TEXT' . LF . 'page.10.field = title');
        preg_match('/class="typo3-workspace-view-workspace [^"]*" src="([^"]*)"/', $this->renderPreview($pageId), $matches);

        $response = $this->executeFrontendSubRequest(
            new InternalRequest(html_entity_decode($matches[1])),
            new InternalRequestContext()->withBackendUserId(1)->withWorkspaceId(91)
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString($expectedTitle, (string)$response->getBody());
    }

    public static function previewLinkContainsPagePathDataProvider(): array
    {
        return [
            'page without schedule' => [2, '/public'],
            'page with start time in the future' => [11, '/scheduled'],
            'page with end time in the past' => [12, '/expired'],
            'page with start time in the future in draft version only' => [13, '/scheduled-in-draft'],
        ];
    }

    #[DataProvider('previewLinkContainsPagePathDataProvider')]
    #[Test]
    public function previewLinkContainsPagePath(int $pageId, string $expectedPath): void
    {
        $uri = $this->get(PreviewUriBuilder::class)->buildUriForPage($pageId);

        self::assertSame($expectedPath, parse_url($uri, PHP_URL_PATH));
        self::assertStringContainsString('ADMCMD_prev=', $uri);
    }

    public static function previewLinkRendersPageWithoutBackendLoginDataProvider(): array
    {
        return [
            'page without schedule' => [2, 'Public'],
            'page with start time in the future' => [11, 'Scheduled'],
            'page with end time in the past' => [12, 'Expired'],
            'page with start time in the future in draft version only' => [13, 'Scheduled in draft (draft)'],
            'grandparent page starts later than parent page' => [34, 'Page in scheduled subsection'],
            'parent page starts in the future in draft version only' => [35, 'Page below scheduled in draft'],
        ];
    }

    #[DataProvider('previewLinkRendersPageWithoutBackendLoginDataProvider')]
    #[Test]
    public function previewLinkRendersPageWithoutBackendLogin(int $pageId, string $expectedTitle): void
    {
        $this->setUpFrontendRootPage(1);
        $this->addTypoScriptToTemplateRecord(1, 'page = PAGE' . LF . 'page.10 = TEXT' . LF . 'page.10.field = title');
        $uri = $this->get(PreviewUriBuilder::class)->buildUriForPage($pageId);

        $response = $this->executeFrontendSubRequest(new InternalRequest($uri));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString($expectedTitle, (string)$response->getBody());
    }

    #[Test]
    public function sliderModeIsActiveIfNoPreviewModeIsStored(): void
    {
        $content = $this->renderPreview(1);

        self::assertStringContainsString('data-active-preview-mode="slider"', $content);
        self::assertStringContainsString('typo3-workspace-preview-slider', $content);
        self::assertStringNotContainsString('typo3-workspace-topbar-slider-hidden', $content);
    }

    public static function storedPreviewModeIsActiveDataProvider(): array
    {
        return [
            'vbox' => ['vbox'],
            'hbox' => ['hbox'],
        ];
    }

    #[Test]
    #[DataProvider('storedPreviewModeIsActiveDataProvider')]
    public function storedPreviewModeIsActive(string $previewMode): void
    {
        $GLOBALS['BE_USER']->uc['workspaces']['previewMode'] = $previewMode;

        $content = $this->renderPreview(1);

        self::assertStringContainsString('data-active-preview-mode="' . $previewMode . '"', $content);
        self::assertStringContainsString('typo3-workspace-preview-' . $previewMode, $content);
        self::assertStringNotContainsString('typo3-workspace-preview-slider', $content);
        self::assertStringContainsString('typo3-workspace-topbar-slider-hidden', $content);
    }

    #[Test]
    public function unknownStoredPreviewModeFallsBackToFirstAllowedMode(): void
    {
        $GLOBALS['BE_USER']->uc['workspaces']['previewMode'] = 'bogus';

        $content = $this->renderPreview(1);

        self::assertStringContainsString('data-active-preview-mode="slider"', $content);
        self::assertStringNotContainsString('bogus', $content);
        self::assertStringNotContainsString('typo3-workspace-topbar-slider-hidden', $content);
    }

    #[Test]
    public function contentSecurityPolicyAllowsFramesOfLanguageOnAnotherHost(): void
    {
        $this->renderPreview(1, 2);

        $policy = $this->get(PolicyProvider::class)->provideFor(Scope::backend());
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.nl')));
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.nl/another-page')));
    }

    /**
     * The frames may load the origins of all hosts of the preview, because a page in the
     * frames can link to its translation on another host.
     */
    #[Test]
    public function contentSecurityPolicyAllowsFramesOfAllHostsOfThePreview(): void
    {
        $this->renderPreview(1);

        $policy = $this->get(PolicyProvider::class)->provideFor(Scope::backend());
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.nl/another-page')));
        self::assertFalse($policy->coversDirective(Directive::FrameSrc, new UriValue('https://unknown.example.org/')));
    }

    #[Test]
    public function contentSecurityPolicyLeavesOutFramesOfLanguagesTheBackendUserHasNoAccessTo(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users_editor.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_workspace')->update('sys_workspace', ['members' => 'be_users_2'], ['uid' => 91]);
        $backendUser = $this->setUpBackendUser(2);
        $backendUser->workspace = 91;

        $this->renderPreview(1);

        $policy = $this->get(PolicyProvider::class)->provideFor(Scope::backend());
        self::assertFalse($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.nl/another-page')));
    }

    /**
     * The resolver returns no origins if they take too much of the header. The preview then
     * still has to show the page.
     */
    #[Test]
    public function contentSecurityPolicyAllowsFramesOfThePageIfTheBackendUserHasTooManyHosts(): void
    {
        foreach (range(1, 100) as $number) {
            $this->writeSiteConfiguration(
                'site-' . $number,
                $this->buildSiteConfiguration(1000 + $number, 'https://site-' . $number . '.example.org/'),
                [$this->buildDefaultLanguageConfiguration('EN', '/')],
            );
        }

        $this->renderPreview(1, 2);

        $policy = $this->get(PolicyProvider::class)->provideFor(Scope::backend());
        self::assertTrue($policy->coversDirective(Directive::FrameSrc, new UriValue('https://example.nl/')));
        self::assertFalse($policy->coversDirective(Directive::FrameSrc, new UriValue('https://site-1.example.org/')));
    }

    private function renderPreview(int $pageId, int $languageId = 0): string
    {
        $request = new ServerRequest('https://example.com/typo3/module/workspaces/preview')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/workspaces/preview', ['packageName' => 'typo3/cms-workspaces', '_identifier' => 'workspace_previewcontrols']))
            ->withQueryParams(['id' => $pageId, 'L' => $languageId]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(PreviewController::class)->handleRequest($request)->getBody();
    }

    private function extractPreviewUrl(string $content, string $frame): ?array
    {
        if (!preg_match('/class="typo3-workspace-view-' . $frame . ' [^"]*" src="([^"]*)"/', $content, $matches)) {
            return null;
        }
        $url = html_entity_decode($matches[1]);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $queryParameters);
        return [
            'path' => parse_url($url, PHP_URL_PATH),
            'ADMCMD_simUser' => $queryParameters['ADMCMD_simUser'] ?? null,
        ];
    }
}
