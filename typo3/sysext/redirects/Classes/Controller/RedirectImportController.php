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

namespace TYPO3\CMS\Redirects\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Redirects\Data\SourceHostProvider;
use TYPO3\CMS\Redirects\Import\RedirectImportAnalyzer;
use TYPO3\CMS\Redirects\Import\RedirectImporter;
use TYPO3\CMS\Redirects\Import\RedirectImportItem;
use TYPO3\CMS\Redirects\Import\RedirectImportParser;
use TYPO3\CMS\Redirects\Import\RedirectImportSettings;
use TYPO3\CMS\Redirects\Security\RedirectPermissionGuard;

/**
 * Imports redirects from a pasted list, resolving real target URLs to the page they point
 * at. Two steps, deliberately stateless: the preview posts the raw input back, so the
 * analysis is repeated right before writing instead of being cached in between.
 *
 * @internal This class is a specific TYPO3 Backend controller implementation and is not part of the Public TYPO3 API.
 */
#[AsController]
final class RedirectImportController
{
    private const LANGUAGE_FILE = 'redirects.modules.redirects_import';

    private TcaSchema $schema;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly RedirectImportParser $parser,
        private readonly RedirectImportAnalyzer $analyzer,
        private readonly RedirectImporter $importer,
        private readonly SourceHostProvider $sourceHostProvider,
        private readonly RedirectPermissionGuard $redirectPermissionGuard,
        TcaSchemaFactory $schemaFactory,
    ) {
        $this->schema = $schemaFactory->get('sys_redirect');
    }

    /**
     * Renders the form, and on POST the preview of what an import would do.
     */
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->prepareView($request);
        if (!$this->canEditRedirects()) {
            return $view->renderResponse('Import/Form');
        }

        if ($request->getMethod() !== 'POST') {
            $view->assign('settings', new RedirectImportSettings());
            return $view->renderResponse('Import/Form');
        }

        $body = (array)($request->getParsedBody() ?? []);
        $settings = $this->createSettings($body);
        $rawInput = (string)($body['rawInput'] ?? '');

        $view->assignMultiple([
            'settings' => $settings,
            'rawInput' => $rawInput,
        ]);

        // "Back" from the preview posts the input along, so the form comes up filled again
        // instead of throwing the pasted list away.
        if (isset($body['back'])) {
            return $view->renderResponse('Import/Form');
        }

        $items = $this->parser->parse($rawInput);
        if ($items === []) {
            $view->assign('emptyInput', true);
            return $view->renderResponse('Import/Form');
        }

        $items = $this->analyzer->analyze($items, $settings);
        $view->assignMultiple([
            'items' => $items,
            'hasImportableItems' => $this->countImportable($items) > 0,
        ]);

        return $view->renderResponse('Import/Preview');
    }

    /**
     * Writes the selected lines and shows the outcome above a fresh form.
     */
    public function importAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->prepareView($request);
        if ($request->getMethod() !== 'POST' || !$this->canEditRedirects()) {
            return $view->renderResponse('Import/Form');
        }

        $body = (array)($request->getParsedBody() ?? []);
        $settings = $this->createSettings($body);
        $rawInput = (string)($body['rawInput'] ?? '');

        $view->assign('settings', $settings);

        // Re-parsed and re-analyzed from the raw input instead of trusting a serialized
        // preview, so duplicate and permission checks are never stale. Every line the
        // analysis considers importable is written, the rest is reported.
        $items = $this->parser->parse($rawInput);

        $view->assign('result', $this->importer->import($items, $settings));

        return $view->renderResponse('Import/Form');
    }

    private function prepareView(ServerRequestInterface $request): ModuleTemplate
    {
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->getLanguageService()->translate('title', self::LANGUAGE_FILE));
        $view->makeDocHeaderModuleMenu();
        $view->getDocHeaderComponent()->setShortcutContext(
            'redirects_import',
            $this->getLanguageService()->translate('title', self::LANGUAGE_FILE)
        );
        $view->assignMultiple([
            'canEditRedirects' => $this->canEditRedirects(),
            'sourceHosts' => $this->sourceHostProvider->getHosts(true),
            'statusCodes' => $this->getAllowedStatusCodes(),
            'redirectTypes' => $this->getRedirectTypeLabels(),
        ]);

        return $view;
    }

    /**
     * @param list<RedirectImportItem> $items
     */
    private function countImportable(array $items): int
    {
        return count(array_filter($items, static fn(RedirectImportItem $item): bool => $item->getState()->isImportable()));
    }

    private function createSettings(array $body): RedirectImportSettings
    {
        return RedirectImportSettings::fromRequestBody(
            $body,
            $this->sourceHostProvider->getHosts(true),
            $this->getAllowedStatusCodes(),
            $this->getAllowedRedirectTypes(),
        );
    }

    /**
     * @return list<int>
     */
    private function getAllowedStatusCodes(): array
    {
        if (!$this->redirectPermissionGuard->isAllowedField('target_statuscode')) {
            return [];
        }
        $items = $this->schema->getField('target_statuscode')->getConfiguration()['items'] ?? [];

        return array_values(array_map(static fn(array $item): int => (int)$item['value'], $items));
    }

    /**
     * Types are the record types of sys_redirect. qrcode and short_url carry additional
     * fields, but their DataHandler hooks fill those in for new records, so they work here.
     *
     * @return list<string>
     */
    private function getAllowedRedirectTypes(): array
    {
        return array_keys($this->getRedirectTypeLabels());
    }

    /**
     * @return array<string, string> Record type => translated title of the type
     */
    private function getRedirectTypeLabels(): array
    {
        $languageService = $this->getLanguageService();
        $labels = [];
        // The keys of the sub schema collection are the record types themselves, while
        // getName() would return the qualified "sys_redirect.default".
        foreach ($this->schema->getSubSchemata() as $type => $subSchema) {
            $title = $subSchema->getTitle($languageService->sL(...));
            $labels[(string)$type] = $title !== '' ? $title : $this->schema->getTitle($languageService->sL(...));
        }
        return $labels;
    }

    private function canEditRedirects(): bool
    {
        return $this->getBackendUser()->check('tables_modify', 'sys_redirect');
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
