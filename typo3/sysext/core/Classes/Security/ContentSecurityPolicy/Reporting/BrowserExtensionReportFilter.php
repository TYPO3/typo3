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

namespace TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\BeforePersistingReportEvent;

/**
 * Skips reports on violations that were caused by a browser extension, since
 * those cannot be resolved by adjusting the policy of the website.
 *
 * @internal
 */
final readonly class BrowserExtensionReportFilter
{
    private const EXTENSION_SCHEMES = [
        'chrome-extension',
        'moz-extension',
        'safari-extension',
        'safari-web-extension',
    ];

    #[AsEventListener('security-csp-browser-extension-report-filter')]
    public function __invoke(BeforePersistingReportEvent $event): void
    {
        $details = $event->report?->details;
        if ($this->isExtensionUri($details['source-file'] ?? null)
            || $this->isExtensionUri($details['blocked-uri'] ?? null)
        ) {
            $event->report = null;
        }
    }

    private function isExtensionUri(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        // browsers might report just the scheme (`moz-extension`) instead of the complete URL
        $scheme = strtolower(explode(':', $value, 2)[0]);
        return in_array($scheme, self::EXTENSION_SCHEMES, true);
    }
}
