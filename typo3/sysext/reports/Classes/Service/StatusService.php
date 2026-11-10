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

namespace TYPO3\CMS\Reports\Service;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\ExtendedStatusProviderInterface;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\CMS\Reports\RequestAwareStatusProviderInterface;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Service for collecting and processing system status information
 *
 * @internal This is not part of the public API and may change at any time
 */
#[Autoconfigure(public: true)]
final readonly class StatusService
{
    public function __construct(
        private StatusRegistry $statusRegistry,
        private Registry $registry,
    ) {}

    /**
     * Runs the status providers and returns their statuses grouped by provider label, without
     * storing anything. Request-aware providers receive the given request. A provider that fails
     * is reported as an error status, so it does not hide the other statuses.
     *
     * Although this class is internal, this method has known consumers outside TYPO3 Core.
     * It stays available as a convenience method to query all statuses, or the statuses of
     * one group.
     *
     * @param string|null $group Only run the providers with this label
     * @return array<string, Status[]>
     */
    public function getSystemStatus(?ServerRequestInterface $request = null, ?string $group = null): array
    {
        return $this->collectStatuses($request, $group, false);
    }

    /**
     * Runs through all status providers without a request, e.g. for the scheduler task, and returns
     * all statuses collected. Providers offering a detailed status deliver that one instead.
     * The highest severity of each group is stored, see getStoredHighestSeverity().
     *
     * @return array<string, Status[]>
     */
    public function getDetailedSystemStatus(): array
    {
        $statusCollection = $this->collectStatuses(null, null, true);
        $this->storeHighestSeverities($statusCollection);
        return $statusCollection;
    }

    /**
     * Returns the labels of all registered status providers, each label once.
     *
     * @return list<string>
     */
    public function getStatusProviderGroups(): array
    {
        $groups = [];
        foreach ($this->statusRegistry->getProviders() as $provider) {
            $groups[$provider->getLabel()] = true;
        }
        return array_keys($groups);
    }

    /**
     * Stores the highest severity of each group of the given collection, see getStoredHighestSeverity().
     * Groups are stored separately, as they are collected by parallel requests.
     *
     * @param array<string, Status[]> $statusCollection
     */
    public function storeHighestSeverities(array $statusCollection): void
    {
        foreach ($statusCollection as $group => $statuses) {
            $this->registry->set('tx_reports', $this->getGroupSeverityKey((string)$group), $this->getHighestSeverity([$statuses]));
        }
    }

    /**
     * Determines the highest severity from the given statuses.
     *
     * @param array<Status[]> $statusCollection An array of Status objects.
     * @return int The highest severity found from the statuses.
     */
    public function getHighestSeverity(array $statusCollection): int
    {
        $highestSeverity = ContextualFeedbackSeverity::NOTICE;
        foreach ($statusCollection as $providerStatuses) {
            foreach ($providerStatuses as $status) {
                if ($status->getSeverity()->value > $highestSeverity->value) {
                    $highestSeverity = $status->getSeverity();
                }
                // Reached the highest severity level, no need to go on
                if ($highestSeverity === ContextualFeedbackSeverity::ERROR) {
                    break;
                }
            }
        }
        return $highestSeverity->value;
    }

    /**
     * Returns the highest severity remembered from the last run of each registered provider group,
     * or null if none has been run yet.
     *
     * The overall value is deliberately not stored: groups are run by parallel requests, which
     * would overwrite each other's result.
     *
     * @phpstan-impure
     */
    public function getStoredHighestSeverity(): ?int
    {
        $severities = [];
        foreach ($this->getStatusProviderGroups() as $group) {
            $severity = $this->registry->get('tx_reports', $this->getGroupSeverityKey($group));
            if ($severity !== null) {
                $severities[] = (int)$severity;
            }
        }
        return $severities === [] ? null : max($severities);
    }

    /**
     * Registry key for the severity of a provider group. The label is hashed,
     * as sys_registry.entry_key is limited to 128 characters.
     */
    private function getGroupSeverityKey(string $group): string
    {
        return 'status.group.' . md5($group);
    }

    /**
     * Sorts the status providers (alphabetically and puts primary status providers at the beginning)
     *
     * @template T
     * @param array<string, T> $statusCollection A collection of statuses (with providers)
     * @return array<string, T> The collection of statuses sorted by provider
     */
    public function sortStatusProviders(array $statusCollection): array
    {
        $languageService = $this->getLanguageService();

        // Extract the primary status collections, i.e. the status groups
        // that must appear on top of the status report
        // Change their keys to localized collection titles
        $primaryStatuses = [
            $languageService->sL('LLL:EXT:reports/Resources/Private/Language/locallang_reports.xlf:status_typo3') => $statusCollection['typo3'] ?? [],
            $languageService->sL('LLL:EXT:reports/Resources/Private/Language/locallang_reports.xlf:status_system') => $statusCollection['system'] ?? [],
            $languageService->sL('LLL:EXT:reports/Resources/Private/Language/locallang_reports.xlf:status_security') => $statusCollection['security'] ?? [],
            $languageService->sL('LLL:EXT:reports/Resources/Private/Language/locallang_reports.xlf:status_configuration') => $statusCollection['configuration'] ?? [],
        ];
        unset($statusCollection['typo3'], $statusCollection['system'], $statusCollection['security'], $statusCollection['configuration']);

        // Assemble list of secondary status collections with left-over collections
        // Change their keys using localized labels if available
        $secondaryStatuses = [];
        foreach ($statusCollection as $statusProviderId => $collection) {
            if (str_starts_with($statusProviderId, 'LLL:')) {
                // Label provided by extension
                $label = $languageService->sL($statusProviderId);
            } else {
                // Generic label
                // @todo phase this out
                $label = $languageService->sL('LLL:EXT:reports/Resources/Private/Language/locallang_reports.xlf:status_' . $statusProviderId);
            }
            $providerLabel = empty($label) ? $statusProviderId : $label;
            $secondaryStatuses[$providerLabel] = $collection;
        }
        // Sort the secondary status collections alphabetically
        ksort($secondaryStatuses);
        return array_merge($primaryStatuses, $secondaryStatuses);
    }

    /**
     * Sorts the statuses by severity
     *
     * @param array<string, Status> $statusCollection A collection of statuses per provider
     * @return list<Status> The collection of statuses sorted by severity
     */
    public function sortStatuses(array $statusCollection): array
    {
        $statuses = [];
        $sortTitle = [];
        $header = null;
        foreach ($statusCollection as $status) {
            if ($status->getTitle() === 'TYPO3') {
                $header = $status;
                continue;
            }
            $statuses[] = $status;
            $sortTitle[] = $status->getSeverity();
        }
        array_multisort($sortTitle, SORT_DESC, $statuses);
        // Making sure that the core version information is always on the top
        if (is_object($header)) {
            array_unshift($statuses, $header);
        }
        return $statuses;
    }

    /**
     * @return array<string, Status[]>
     */
    private function collectStatuses(?ServerRequestInterface $request, ?string $group, bool $preferDetailedStatus): array
    {
        $statusCollection = [];
        foreach ($this->statusRegistry->getProviders() as $provider) {
            $label = $provider->getLabel();
            if ($group !== null && $label !== $group) {
                continue;
            }
            $statusCollection[$label] = array_merge(
                $statusCollection[$label] ?? [],
                $this->getProviderStatuses($provider, $request, $preferDetailedStatus)
            );
        }
        return $statusCollection;
    }

    /**
     * @return Status[]
     */
    private function getProviderStatuses(StatusProviderInterface $provider, ?ServerRequestInterface $request, bool $preferDetailedStatus): array
    {
        try {
            return match (true) {
                $preferDetailedStatus && $provider instanceof ExtendedStatusProviderInterface => $provider->getDetailedStatus(),
                $provider instanceof RequestAwareStatusProviderInterface => $provider->getStatus($request),
                default => $provider->getStatus(),
            };
        } catch (\Throwable $e) {
            return [
                new Status(
                    $provider::class,
                    $this->getLanguageService()->sL('reports.reports:status_providerFailed'),
                    // Status messages are HTML
                    htmlspecialchars($e->getMessage() . ' (' . $e::class . ', code ' . $e->getCode() . ')'),
                    ContextualFeedbackSeverity::ERROR
                ),
            ];
        }
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
