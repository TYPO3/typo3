..  include:: /Includes.rst.txt

..  _feature-102079-1756482906:

===========================================================================
Feature: #102079 - Introduce BeforePersistingReportEvent for CSP violations
===========================================================================

See :issue:`102079`

Description
===========

When a Content-Security-Policy violation report needs to be persisted, the
:php:`\TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\BeforePersistingReportEvent`
can be used to provide an alternative report or to prevent a particular report
from being persisted.

Example
-------

..  code-block:: php

    <?php
    declare(strict_types=1);

    namespace Example\Demo\EventListener;

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\BeforePersistingReportEvent;
    use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\Report;

    final class BeforePersistingReportEventListener
    {
        private const EXTENSION_SCHEMES = [
            'chrome-extension',
            'moz-extension',
            'safari-extension',
            'safari-web-extension',
        ];

        #[AsEventListener('example/security/before-persisting-csp-report')]
        public function __invoke(BeforePersistingReportEvent $event): void
        {
            // Avoid persisting CSP violations caused by browser extensions
            $details = $event->originalReport->details;
            if ($this->isBrowserExtension($details['source-file'] ?? '')
                || $this->isBrowserExtension($details['blocked-uri'] ?? '')
            ) {
                $event->report = null;
                return;
            }

            // Otherwise, adjust the report and provide custom metadata
            $event->report = new Report(
                $event->originalReport->scope,
                $event->originalReport->status,
                $event->originalReport->requestTime,
                array_merge(
                    $event->originalReport->meta,
                    ['x-example' => '... additional metadata ...']
                ),
                $event->originalReport->details,
                $event->originalReport->summary,
                $event->originalReport->uuid,
                $event->originalReport->created,
                $event->originalReport->changed
            );
        }

        private function isBrowserExtension(string $uri): bool
        {
            // Browsers might report just the scheme instead of the complete URL
            $scheme = strtolower(explode(':', $uri, 2)[0]);
            return in_array($scheme, self::EXTENSION_SCHEMES, true);
        }
    }

Impact
======

The new
:php-short:`\TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\BeforePersistingReportEvent`
allows custom control over whether and how Content-Security-Policy violation
reports are persisted in TYPO3.

..  index:: Backend, Frontend, PHP-API, ext:core
