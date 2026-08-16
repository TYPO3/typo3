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

/**
 * One line of an import, carrying both the raw input and everything derived from it on the
 * way through parser, resolver, analyzer and importer. Enriched via the with*() methods.
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectImportItem
{
    public function __construct(
        private int $line,
        private string $source,
        private string $target,
        private RedirectImportItemState $state = RedirectImportItemState::Pending,
        private string $message = '',
        // Derived from the source, see RedirectImportAnalyzer::normalizeSource()
        private string $sourceHost = '',
        private string $sourcePath = '',
        private bool $respectQueryParameters = false,
        // Derived from the target, see RedirectTargetResolver
        private string $targetLink = '',
        private ?int $pageId = null,
        private ?int $languageId = null,
        private ?int $existingUid = null,
        private ?int $createdUid = null,
    ) {}

    public function getLine(): int
    {
        return $this->line;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getTarget(): string
    {
        return $this->target;
    }

    public function getState(): RedirectImportItemState
    {
        return $this->state;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getSourceHost(): string
    {
        return $this->sourceHost;
    }

    public function getSourcePath(): string
    {
        return $this->sourcePath;
    }

    public function getRespectQueryParameters(): bool
    {
        return $this->respectQueryParameters;
    }

    public function getTargetLink(): string
    {
        return $this->targetLink;
    }

    public function getPageId(): ?int
    {
        return $this->pageId;
    }

    public function getLanguageId(): ?int
    {
        return $this->languageId;
    }

    public function getExistingUid(): ?int
    {
        return $this->existingUid;
    }

    public function getCreatedUid(): ?int
    {
        return $this->createdUid;
    }

    /**
     * True when the target could be resolved to a page of this installation.
     */
    public function isInternalTarget(): bool
    {
        return $this->pageId !== null;
    }

    /**
     * True only for a target that really belongs to no site of this installation. A target
     * that failed to resolve is neither internal nor external - it has no resolution at all,
     * and must not be presented as an external URL.
     */
    public function isExternalTarget(): bool
    {
        return $this->pageId === null && $this->targetLink !== '';
    }

    public function withSource(string $source, string $target): self
    {
        return new self(
            line: $this->line,
            source: $source,
            target: $target,
            state: $this->state,
            message: $this->message,
            sourceHost: $this->sourceHost,
            sourcePath: $this->sourcePath,
            respectQueryParameters: $this->respectQueryParameters,
            targetLink: $this->targetLink,
            pageId: $this->pageId,
            languageId: $this->languageId,
            existingUid: $this->existingUid,
            createdUid: $this->createdUid,
        );
    }

    public function withNormalizedSource(string $sourceHost, string $sourcePath, bool $respectQueryParameters): self
    {
        return new self(
            line: $this->line,
            source: $this->source,
            target: $this->target,
            state: $this->state,
            message: $this->message,
            sourceHost: $sourceHost,
            sourcePath: $sourcePath,
            respectQueryParameters: $respectQueryParameters,
            targetLink: $this->targetLink,
            pageId: $this->pageId,
            languageId: $this->languageId,
            existingUid: $this->existingUid,
            createdUid: $this->createdUid,
        );
    }

    public function withResolvedTarget(string $targetLink, ?int $pageId, ?int $languageId): self
    {
        return new self(
            line: $this->line,
            source: $this->source,
            target: $this->target,
            state: $this->state,
            message: $this->message,
            sourceHost: $this->sourceHost,
            sourcePath: $this->sourcePath,
            respectQueryParameters: $this->respectQueryParameters,
            targetLink: $targetLink,
            pageId: $pageId,
            languageId: $languageId,
            existingUid: $this->existingUid,
            createdUid: $this->createdUid,
        );
    }

    public function withState(RedirectImportItemState $state, string $message = ''): self
    {
        return new self(
            line: $this->line,
            source: $this->source,
            target: $this->target,
            state: $state,
            message: $message,
            sourceHost: $this->sourceHost,
            sourcePath: $this->sourcePath,
            respectQueryParameters: $this->respectQueryParameters,
            targetLink: $this->targetLink,
            pageId: $this->pageId,
            languageId: $this->languageId,
            existingUid: $this->existingUid,
            createdUid: $this->createdUid,
        );
    }

    public function withExistingUid(int $existingUid): self
    {
        return new self(
            line: $this->line,
            source: $this->source,
            target: $this->target,
            state: $this->state,
            message: $this->message,
            sourceHost: $this->sourceHost,
            sourcePath: $this->sourcePath,
            respectQueryParameters: $this->respectQueryParameters,
            targetLink: $this->targetLink,
            pageId: $this->pageId,
            languageId: $this->languageId,
            existingUid: $existingUid,
            createdUid: $this->createdUid,
        );
    }

    public function withCreatedUid(int $createdUid): self
    {
        return new self(
            line: $this->line,
            source: $this->source,
            target: $this->target,
            state: $this->state,
            message: $this->message,
            sourceHost: $this->sourceHost,
            sourcePath: $this->sourcePath,
            respectQueryParameters: $this->respectQueryParameters,
            targetLink: $this->targetLink,
            pageId: $this->pageId,
            languageId: $this->languageId,
            existingUid: $this->existingUid,
            createdUid: $createdUid,
        );
    }
}
