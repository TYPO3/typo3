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

namespace TYPO3\CMS\Redirects\Import;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DefaultValuesResolver;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Redirects\Event\ModifyRedirectImportItemEvent;
use TYPO3\CMS\Redirects\Import\Exception\UnresolvableRedirectTargetException;
use TYPO3\CMS\Redirects\Repository\RedirectRepository;
use TYPO3\CMS\Redirects\Security\RedirectPermissionGuard;

/**
 * Normalizes and checks every line of an import without writing anything. This is what the
 * preview of the module shows, and it is run again right before writing so that duplicate
 * and permission checks are never stale.
 *
 * Calling this instead of RedirectImporter is also all a dry run needs to be - there is no
 * separate flag for it.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectImportAnalyzer
{
    public function __construct(
        private RedirectTargetResolver $targetResolver,
        private RedirectRepository $redirectRepository,
        private RedirectPermissionGuard $redirectPermissionGuard,
        private RedirectStoragePageResolver $storagePageResolver,
        private DefaultValuesResolver $defaultValuesResolver,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param list<RedirectImportItem> $items
     * @return list<RedirectImportItem>
     */
    public function analyze(array $items, RedirectImportSettings $settings): array
    {
        $analyzed = [];
        $targetsBySource = [];
        foreach ($items as $item) {
            $item = $this->analyzeItem($item, $settings);
            if ($item->getState()->isImportable()) {
                // Nothing is written yet, so the repository cannot know about earlier lines.
                $path = $item->getRespectQueryParameters() ? $item->getSourcePath() : rtrim($item->getSourcePath(), '/');
                $source = $item->getSourceHost() . $path;
                if (isset($targetsBySource[$source])) {
                    $item = $this->asDuplicate($item, $targetsBySource[$source]);
                } else {
                    $targetsBySource[$source] = $item->getTargetLink();
                }
            }
            $analyzed[] = $item;
        }

        return $analyzed;
    }

    /**
     * Splits a source into host, path and the respect_query_parameters flag.
     *
     * These are derived from the input, never configured per line. A source carrying a query
     * string only ever works with respect_query_parameters set - without it RedirectService
     * looks up flat redirects by path alone and the redirect would silently never match.
     *
     * The resulting path has to hit the lookup form of RedirectService::matchRedirect()
     * exactly: "rtrim($path, '/') . '?' . $query". Query parameters are therefore neither
     * sorted nor re-encoded - the incoming query is compared as a literal string.
     *
     * @return array{0: string, 1: string, 2: bool} host, path, respectQueryParameters
     * @throws \InvalidArgumentException
     */
    public function normalizeSource(string $source, RedirectImportSettings $settings): array
    {
        $source = trim($source);
        if ($source === '') {
            throw new \InvalidArgumentException($this->label('error.sourceEmpty'), 1797411992);
        }

        // parse_url() only recognizes a host when a scheme is present, so add one for inputs
        // like "example.com/old-page". A leading slash always means "path only".
        $parsable = $source;
        if (!str_starts_with($source, '/') && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $source)) {
            $parsable = 'https://' . $source;
        }

        $parts = parse_url($parsable);
        if ($parts === false) {
            throw new \InvalidArgumentException($this->label('error.sourceUnparsable', ['source' => $source]), 1797411993);
        }

        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';

        if ($path === '') {
            throw new \InvalidArgumentException($this->label('error.sourceWithoutPath', ['source' => $source]), 1797411994);
        }
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        if ($query !== '') {
            // No trailing slash in front of the "?", this is the form looked up first.
            $sourcePath = rtrim($path, '/') . '?' . $query;
        } else {
            // The flat bucket is normalized when the redirect cache is built
            // (RedirectCacheService), so the trailing slash does not matter here. Stored the
            // way SlugService stores an auto created redirect.
            $sourcePath = $path;
        }

        return [$host !== '' ? $host : $settings->getSourceHost(), $sourcePath, $query !== ''];
    }

    private function analyzeItem(RedirectImportItem $item, RedirectImportSettings $settings): RedirectImportItem
    {
        $item = $this->eventDispatcher
            ->dispatch(new ModifyRedirectImportItemEvent($item, $settings))
            ->getItem();

        // A listener may have discarded the line by putting a final state on it.
        if ($item->getState() !== RedirectImportItemState::Pending) {
            return $item;
        }

        try {
            [$host, $path, $respectQueryParameters] = $this->normalizeSource($item->getSource(), $settings);
        } catch (\InvalidArgumentException $e) {
            return $item->withState(RedirectImportItemState::InvalidSource, $e->getMessage());
        }
        $item = $item->withNormalizedSource($host, $path, $respectQueryParameters);

        if ($this->targetEqualsSource($item->getSource(), $item->getTarget())) {
            return $item->withState(RedirectImportItemState::SourceEqualsTarget);
        }

        try {
            $item = $this->targetResolver->resolve($item, $settings);
        } catch (UnresolvableRedirectTargetException $e) {
            return $item->withState(RedirectImportItemState::TargetNotResolvable, $e->getMessage());
        }

        $isAllowed = $this->redirectPermissionGuard->isAllowedRedirect([
            'source_host' => $item->getSourceHost(),
            'target' => $item->getTargetLink(),
        ]);
        if (!$isAllowed) {
            return $item->withState(RedirectImportItemState::PermissionDenied);
        }
        if (!$this->redirectPermissionGuard->isAllowedField('respect_query_parameters')
            && $item->getRespectQueryParameters() !== $this->isRespectQueryParametersDefault($item, $settings)
        ) {
            return $item->withState(
                RedirectImportItemState::PermissionDenied,
                $this->label($item->getRespectQueryParameters() ? 'error.queryParametersNotAllowed' : 'error.queryParametersRequired')
            );
        }

        $existing = $this->redirectRepository->findOneBySource($item->getSourceHost(), $item->getSourcePath());
        if ($existing !== null) {
            return $this->asDuplicate($item->withExistingUid((int)$existing['uid']), (string)($existing['target'] ?? ''));
        }

        return $item->withState(RedirectImportItemState::Importable);
    }

    /**
     * DataHandler keeps the default value of a field the user is not allowed to modify.
     */
    private function isRespectQueryParametersDefault(RedirectImportItem $item, RedirectImportSettings $settings): bool
    {
        $defaultValues = $this->defaultValuesResolver->resolve(
            'sys_redirect',
            ['redirect_type' => $settings->getRedirectType()],
            BackendUtility::getPagesTSconfig($this->storagePageResolver->resolve($item))['TCAdefaults.'] ?? [],
            $this->getBackendUser()->getTSConfig()['TCAdefaults.'] ?? []
        );

        return (bool)($defaultValues['respect_query_parameters'] ?? false);
    }

    private function asDuplicate(RedirectImportItem $item, string $otherTarget): RedirectImportItem
    {
        return $item->withState(
            $otherTarget === $item->getTargetLink()
                ? RedirectImportItemState::DuplicateIdentical
                : RedirectImportItemState::DuplicateConflicting,
            $otherTarget
        );
    }

    /**
     * Compared on the raw input, before the target is resolved - a line pointing at itself
     * should not cost a routing lookup.
     */
    private function targetEqualsSource(string $source, string $target): bool
    {
        $normalize = static fn(string $value): string => rtrim(
            str_replace(['https://', 'http://'], '', trim($value)),
            '/'
        );

        return $normalize($source) === $normalize($target);
    }

    private function label(string $key, array $arguments = []): string
    {
        return $this->getLanguageService()->label('redirects.modules.redirects_import:' . $key, $arguments);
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
