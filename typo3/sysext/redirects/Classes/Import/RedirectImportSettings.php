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

use TYPO3\CMS\Redirects\Repository\Demand;

/**
 * Configuration of one import run. Deliberately valid for all lines at once - everything
 * that varies per line (source host, source path, respect_query_parameters) is derived
 * from the input instead, see RedirectImportAnalyzer::normalizeSource().
 *
 * @internal This is a specific implementation for the redirect import and is not part of the Public TYPO3 API.
 */
final readonly class RedirectImportSettings
{
    public function __construct(
        private string $sourceHost = '*',
        private int $targetStatusCode = 307,
        private string $redirectType = Demand::DEFAULT_REDIRECT_TYPE,
    ) {}

    /**
     * Every value coming from the request is validated against the list of what is actually
     * available, so a manipulated form cannot smuggle in an unknown host, status code or type.
     *
     * @param list<string> $allowedSourceHosts As provided by SourceHostProvider
     * @param list<int> $allowedStatusCodes As configured in TCA
     * @param list<string> $allowedRedirectTypes As configured in TCA
     */
    public static function fromRequestBody(
        array $body,
        array $allowedSourceHosts,
        array $allowedStatusCodes,
        array $allowedRedirectTypes
    ): self {
        $sourceHost = (string)($body['sourceHost'] ?? '*');
        $statusCode = (int)($body['targetStatusCode'] ?? 307);
        $redirectType = (string)($body['redirectType'] ?? Demand::DEFAULT_REDIRECT_TYPE);

        return new self(
            sourceHost: in_array($sourceHost, $allowedSourceHosts, true) ? $sourceHost : '*',
            targetStatusCode: in_array($statusCode, $allowedStatusCodes, true) ? $statusCode : 307,
            redirectType: in_array($redirectType, $allowedRedirectTypes, true) ? $redirectType : Demand::DEFAULT_REDIRECT_TYPE,
        );
    }

    public function getSourceHost(): string
    {
        return $this->sourceHost;
    }

    public function getTargetStatusCode(): int
    {
        return $this->targetStatusCode;
    }

    public function getRedirectType(): string
    {
        return $this->redirectType;
    }
}
