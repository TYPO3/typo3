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

namespace TYPO3\CMS\Backend\Breadcrumb;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Dto\Breadcrumb\BreadcrumbNode;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Module\ModuleResolver;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Breadcrumb provider for TYPO3 sites.
 *
 * A site is not part of a page rootline here: its root page stands for the site itself.
 * When further nodes follow, the site node links to the site detail view, which is the
 * entry point for a single site. Without further nodes, the site is the current position
 * and carries no link.
 *
 * The NullSite stands for everything outside of a configured site. It has neither a root page
 * nor a detail view, so it is shown as the unlinked root of the installation.
 *
 * @internal This class is not part of TYPO3's public API.
 */
final readonly class SiteBreadcrumbProvider implements BreadcrumbProviderInterface
{
    public function __construct(
        private IconFactory $iconFactory,
        private ModuleProvider $moduleProvider,
        private ModuleResolver $moduleResolver,
        private UriBuilder $uriBuilder,
        private ModuleBreadcrumbBuilder $moduleBreadcrumbBuilder,
        private LoggerInterface $logger,
    ) {}

    public function supports(?BreadcrumbContext $context): bool
    {
        return $context?->mainContext instanceof SiteInterface;
    }

    public function generate(?BreadcrumbContext $context, ?ServerRequestInterface $request): array
    {
        if ($context === null || !$context->mainContext instanceof SiteInterface) {
            return [];
        }

        $breadcrumb = [];
        $currentModule = $this->moduleResolver->resolveModule($request);
        if ($currentModule !== null) {
            $breadcrumb = $this->moduleBreadcrumbBuilder->build($currentModule);
        }
        $breadcrumb[] = $this->buildSiteNode($context->mainContext, $context->hasSuffixNodes());

        return $breadcrumb;
    }

    public function getPriority(): int
    {
        return 10;
    }

    private function buildSiteNode(SiteInterface $site, bool $linkToDetailView): BreadcrumbNode
    {
        if ($site instanceof NullSite) {
            return new BreadcrumbNode(
                identifier: '0',
                label: (string)$GLOBALS['TYPO3_CONF_VARS']['SYS']['sitename'],
                icon: 'apps-pagetree-root',
            );
        }

        $url = null;
        if ($linkToDetailView && $this->moduleProvider->accessGranted('site_configuration', $this->getBackendUser())) {
            $url = (string)$this->uriBuilder->buildUriFromRoute('site_configuration.detail', ['site' => $site->getIdentifier()]);
        }

        $record = BackendUtility::getRecord('pages', $site->getRootPageId());
        if ($record === null) {
            return new BreadcrumbNode(
                identifier: 'site-' . $site->getIdentifier(),
                label: $site->getIdentifier(),
                url: $url,
            );
        }

        try {
            $icon = $this->iconFactory->getIconForRecord('pages', $record, IconSize::SMALL);
            return new BreadcrumbNode(
                identifier: 'site-' . $site->getIdentifier(),
                label: BackendUtility::cropToTitleLength(BackendUtility::getRecordTitle('pages', $record)),
                icon: $icon->getIdentifier(),
                iconOverlay: $icon->getOverlayIcon()?->getIdentifier(),
                url: $url,
            );
        } catch (\Exception $e) {
            $this->logger->error(
                'Failed to create breadcrumb node for site',
                ['site' => $site->getIdentifier(), 'exception' => $e->getMessage()],
            );
            return new BreadcrumbNode(
                identifier: 'site-' . $site->getIdentifier(),
                label: $site->getIdentifier(),
                url: $url,
            );
        }
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
