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

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Breadcrumb\BreadcrumbContext;
use TYPO3\CMS\Backend\Controller\SiteConfigurationController;
use TYPO3\CMS\Backend\Controller\SiteSettingsController;
use TYPO3\CMS\Backend\Dto\Breadcrumb\BreadcrumbNode;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\RouteResult;
use TYPO3\CMS\Backend\Template\Components\Breadcrumb;
use TYPO3\CMS\Backend\Template\Components\DocHeaderComponent;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The site configuration module is not navigated via the page tree, so the site's root page is not
 * part of a rootline there: it stands for the site itself and links to the detail view, which is
 * the entry point for a single site.
 */
final class SiteBreadcrumbTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->importCSVDataSet(__DIR__ . '/../Template/Components/Fixtures/BreadcrumbTestPages.csv');
    }

    #[Test]
    public function detailViewMarksTheSiteAsCurrentPosition(): void
    {
        $nodes = $this->renderSiteConfigurationBreadcrumb(new Site('main', 1, []));

        self::assertCount(2, $nodes);
        self::assertSame('site_configuration', $nodes[0]->identifier);
        self::assertSame('Root Page', $nodes[1]->label);
        self::assertNull($nodes[1]->url, 'The detail view is the current position and carries no link');
    }

    #[Test]
    public function editViewLinksTheSiteToTheDetailView(): void
    {
        $nodes = $this->renderSiteConfigurationBreadcrumb(new Site('main', 1, []), [], 'Site configuration', 'actions-open');

        // Module node, site, current step - the module is not page-tree navigated, so no
        // virtual page root node is added in front of them.
        self::assertCount(3, $nodes);
        self::assertSame('site_configuration', $nodes[0]->identifier);

        self::assertSame('Root Page', $nodes[1]->label);
        self::assertNotNull($nodes[1]->url);
        self::assertStringContainsString('/module/site/configuration/detail', $nodes[1]->url);
        self::assertStringContainsString('site=main', $nodes[1]->url);

        self::assertSame('Site configuration', $nodes[2]->label);
        self::assertSame('actions-open', $nodes[2]->icon, 'Same icon as the overview button leading here');
        self::assertNull($nodes[2]->url, 'The current step carries no link');
    }

    #[Test]
    public function moduleNodeDoesNotLeadBackIntoTheEditRoute(): void
    {
        $nodes = $this->renderSiteConfigurationBreadcrumb(new Site('main', 1, []), [], 'Site configuration', 'actions-open');

        self::assertSame('site_configuration', $nodes[0]->identifier);
        self::assertNotNull($nodes[0]->url);
        self::assertStringNotContainsString('/configuration/edit', $nodes[0]->url);
    }

    #[Test]
    public function newSiteShowsItsRootPageUnlinked(): void
    {
        $nodes = $this->renderSiteConfigurationBreadcrumb(null, ['uid' => 2, 'pid' => 1, 'title' => 'Test Page'], 'Create new site', 'actions-plus');

        self::assertCount(3, $nodes);
        self::assertSame('site_configuration', $nodes[0]->identifier);
        self::assertSame('Test Page', $nodes[1]->label);
        self::assertNull($nodes[1]->url, 'There is no detail view for a site that does not exist yet');
        self::assertSame('Create new site', $nodes[2]->label);
        self::assertSame('actions-plus', $nodes[2]->icon);
        self::assertNull($nodes[2]->url);
    }

    #[Test]
    public function siteWithoutRootPageIsLabelledByItsIdentifier(): void
    {
        $nodes = $this->renderSiteConfigurationBreadcrumb(new Site('orphan', 4711, []), [], 'Site configuration', 'actions-open');

        self::assertCount(3, $nodes);
        self::assertSame('orphan', $nodes[1]->label);
        self::assertNotNull($nodes[1]->url);
        self::assertStringContainsString('site=orphan', $nodes[1]->url);
    }

    #[Test]
    public function siteSettingsLinkTheSiteToTheDetailView(): void
    {
        $request = $this->createSiteConfigurationRequest();
        $controller = $this->get(SiteSettingsController::class);
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);

        new \ReflectionMethod($controller, 'addDocHeaderBreadcrumb')->invoke($controller, $moduleTemplate, new Site('main', 1, []));

        $nodes = $this->get(Breadcrumb::class)->getBreadcrumb($request, $this->readBreadcrumbContext($moduleTemplate));

        self::assertCount(3, $nodes);
        self::assertSame('site_configuration', $nodes[0]->identifier);

        self::assertSame('Root Page', $nodes[1]->label);
        self::assertNotNull($nodes[1]->url);
        self::assertStringContainsString('/module/site/configuration/detail', $nodes[1]->url);
        self::assertStringContainsString('site=main', $nodes[1]->url);

        self::assertSame('actions-cog', $nodes[2]->icon, 'Same icon as the overview button leading here');
        self::assertNull($nodes[2]->url, 'The current step carries no link');
    }

    #[Test]
    public function siteIsNotLinkedForUsersWithoutAccessToTheSiteConfigurationModule(): void
    {
        $GLOBALS['BE_USER']->user['admin'] = 0;
        $suffixNode = new BreadcrumbNode(identifier: 'step', label: 'Some step');

        $nodes = $this->get(Breadcrumb::class)->getBreadcrumb(
            $this->createSiteConfigurationRequest(),
            new BreadcrumbContext(new Site('main', 1, []), [$suffixNode]),
        );

        self::assertSame('Root Page', $nodes[0]->label);
        self::assertNull($nodes[0]->url);
    }

    #[Test]
    public function nullSiteIsShownAsUnlinkedRootOfTheInstallation(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['sitename'] = 'My installation';

        $nodes = $this->get(Breadcrumb::class)->getBreadcrumb(
            $this->createSiteConfigurationRequest(),
            new BreadcrumbContext(new NullSite(), [new BreadcrumbNode(identifier: 'step', label: 'Some step')]),
        );

        self::assertCount(3, $nodes);
        self::assertSame('site_configuration', $nodes[0]->identifier);
        self::assertSame('My installation', $nodes[1]->label);
        self::assertSame('apps-pagetree-root', $nodes[1]->icon);
        self::assertNull($nodes[1]->url, 'There is no detail view for the NullSite');
        self::assertSame('Some step', $nodes[2]->label);
    }

    private function createSiteConfigurationRequest(): ServerRequestInterface
    {
        $module = $this->get(ModuleProvider::class)->getModule('site_configuration', $GLOBALS['BE_USER']);
        $route = new Route('/module/site/configuration/edit', [
            '_identifier' => 'site_configuration.edit',
            'module' => $module,
        ]);
        $request = new ServerRequest('https://example.com/typo3/module/site/configuration/edit')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $route)
            ->withAttribute('routing', new RouteResult($route))
            ->withAttribute('module', $module)
            ->withQueryParams(['site' => 'main']);

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    /**
     * @param array<string, mixed> $pageRecord
     * @return BreadcrumbNode[]
     */
    private function renderSiteConfigurationBreadcrumb(?Site $site, array $pageRecord = [], ?string $currentStepLabel = null, ?string $currentStepIcon = null): array
    {
        $request = $this->createSiteConfigurationRequest();
        $controller = $this->get(SiteConfigurationController::class);
        $moduleTemplate = $this->get(ModuleTemplateFactory::class)->create($request);

        new \ReflectionMethod($controller, 'addDocHeaderBreadcrumb')
            ->invoke($controller, $moduleTemplate, $site, $pageRecord, $currentStepLabel, $currentStepIcon);

        return $this->get(Breadcrumb::class)->getBreadcrumb($request, $this->readBreadcrumbContext($moduleTemplate));
    }

    private function readBreadcrumbContext(ModuleTemplate $moduleTemplate): BreadcrumbContext
    {
        $context = new \ReflectionProperty(DocHeaderComponent::class, 'breadcrumbContext')
            ->getValue($moduleTemplate->getDocHeaderComponent());
        self::assertInstanceOf(BreadcrumbContext::class, $context);

        return $context;
    }
}
