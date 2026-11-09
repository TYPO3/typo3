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

namespace TYPO3\CMS\Frontend\Upgrades;

use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Migrates links to content elements stored as page link with a numeric
 * fragment ("t3://page?uid=13#123") to record links
 * ("t3://record?identifier=content&uid=123"). Links which cannot be expressed
 * as record link without changing their target keep the page link and get the
 * former implicit "c" prefix of the fragment ("t3://page?uid=13#c123"), which
 * renders the same URL as before.
 *
 * @since 15.0
 * @internal This class is only meant to be used within EXT:install and is not part of the TYPO3 Core API.
 */
#[UpgradeWizard('contentElementLinkMigration')]
final class ContentElementLinkMigration implements UpgradeWizardInterface
{
    private const string PAGE_LINK_WITH_NUMERIC_FRAGMENT = '/t3:\/\/page\?uid=([^&#"\'\s<>]+)([^#"\'\s<>]*)#(\d+)(?=["\'\s<>]|$)/';

    /**
     * @var array<string, bool>
     */
    private array $contentElementOnPage = [];

    /**
     * @var array<int, string>
     */
    private array $tableOfRecordLinkHandlerContent = [];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly PageAncestryResolver $pageAncestryResolver,
        private readonly SiteFinder $siteFinder,
        private readonly PageTsConfigFactory $pageTsConfigFactory,
    ) {}

    public function getTitle(): string
    {
        return 'Migrate links to content elements to record links';
    }

    public function getDescription(): string
    {
        return 'Links to content elements were stored as page link with the uid of the content element as'
            . ' fragment, for example "t3://page?uid=13#123". They are migrated to record links'
            . ' ("t3://record?identifier=content&uid=123"). Links with further parameters, or to a content'
            . ' element which is not stored on the linked page, links in records on the root level (pid 0),'
            . ' in page properties or in redirects, in link fields which do not allow record links, and links'
            . ' in records on pages where the record link handler "content" does not link to content elements'
            . ' keep the page link with the anchor "#c123".'
            . ' Update the reference index after running this wizard.'
            . $this->describeRecordLinkHandlersContentOfOtherTables();
    }

    /**
     * The wizard keeps page links on pages where the identifier "content" links to another
     * table. The configuration of such an installation is merged with the one shipped by
     * EXT:frontend though, which is reported here.
     */
    private function describeRecordLinkHandlersContentOfOtherTables(): string
    {
        $conflicts = [];
        foreach ($this->getTablesOfRecordLinkHandlerContentOfRootPages() as $pageId => $table) {
            if ($table !== 'tt_content') {
                $conflicts[] = '"' . $table . '" on page ' . $pageId;
            }
        }
        if ($conflicts === []) {
            return '';
        }
        return ' ATTENTION: The record link handler "content" is configured for another table: '
            . implode(', ', $conflicts) . '. TYPO3 now ships a record link handler "content" for'
            . ' content elements, which is merged with this configuration. Rename the record link'
            . ' handler and migrate its links before running this wizard, see the changelog'
            . ' "Breaking: #111379".';
    }

    public function updateNecessary(): bool
    {
        if (array_diff($this->getTablesOfRecordLinkHandlerContentOfRootPages(), ['tt_content']) !== []) {
            return true;
        }
        foreach ($this->getLinkFields() as $table => $fields) {
            foreach (array_keys($fields) as $field) {
                foreach ($this->getRowsWithContentElementLinks($table, $field) as $_) {
                    return true;
                }
            }
        }
        return false;
    }

    public function executeUpdate(): bool
    {
        foreach ($this->getLinkFields() as $table => $fields) {
            $connection = $this->connectionPool->getConnectionForTable($table);
            foreach ($fields as $field => ['isHtml' => $isHtml, 'allowsRecordLinks' => $allowsRecordLinks]) {
                foreach (iterator_to_array($this->getRowsWithContentElementLinks($table, $field)) as $uid => $row) {
                    // The table of a record link is resolved via page TSconfig of the record holding
                    // the link. Redirects and pages of type "Link" resolve record link targets
                    // differently than page targets, so they keep the page link. DataHandler
                    // removes a record link from a field which does not allow it.
                    $allowRecordLink = $allowsRecordLinks
                        && $row['pid'] > 0
                        && !in_array($table, ['pages', 'sys_redirect'], true)
                        && $this->getTableOfRecordLinkHandlerContent($row['pid']) === 'tt_content';
                    $connection->update(
                        $table,
                        [$field => $this->migrateLinks($row['value'], $isHtml, $allowRecordLink)],
                        ['uid' => $uid]
                    );
                }
            }
        }
        return true;
    }

    public function getPrerequisites(): array
    {
        return [
            DatabaseUpdatedPrerequisite::class,
        ];
    }

    /**
     * Fields holding typolinks, with flags whether their value is HTML (RTE) and
     * whether the field accepts record links of the identifier "content"
     *
     * @return array<string, array<string, array{isHtml: bool, allowsRecordLinks: bool}>>
     */
    private function getLinkFields(): array
    {
        $linkFields = [];
        foreach ($this->tcaSchemaFactory->all() as $table => $schema) {
            $columns = null;
            foreach ($schema->getFields() as $field) {
                $softReferenceKeys = $field->getSoftReferenceKeys();
                if ($softReferenceKeys === false) {
                    continue;
                }
                $softReferenceKeys = array_map(static fn(string $key): string => explode('[', $key, 2)[0], $softReferenceKeys);
                $isHtml = in_array('typolink_tag', $softReferenceKeys, true);
                if (!$isHtml && !in_array('typolink', $softReferenceKeys, true)) {
                    continue;
                }
                $columns ??= array_change_key_case(
                    $this->connectionPool->getConnectionForTable($table)->createSchemaManager()->listTableColumns($table)
                );
                if (isset($columns[strtolower($field->getName())])) {
                    $allowedTypes = $field->getConfiguration()['allowedTypes'] ?? null;
                    $linkFields[$table][$field->getName()] = [
                        'isHtml' => $isHtml,
                        'allowsRecordLinks' => !is_array($allowedTypes)
                            || ($allowedTypes[0] ?? '') === '*'
                            || in_array('record', $allowedTypes, true)
                            || in_array('content', $allowedTypes, true),
                    ];
                }
            }
        }
        return $linkFields;
    }

    /**
     * @return \Generator<int, array{pid: int, value: string}> Field values by uid
     */
    private function getRowsWithContentElementLinks(string $table, string $field): \Generator
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $result = $queryBuilder
            ->select('uid', 'pid', $field)
            ->from($table)
            ->where(
                $queryBuilder->expr()->like(
                    $field,
                    $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards('t3://page?uid=') . '%#%')
                )
            )
            ->executeQuery();
        while ($row = $result->fetchAssociative()) {
            if (preg_match(self::PAGE_LINK_WITH_NUMERIC_FRAGMENT, (string)$row[$field])) {
                yield (int)$row['uid'] => ['pid' => (int)$row['pid'], 'value' => (string)$row[$field]];
            }
        }
    }

    /**
     * Installations may use the identifier "content" for a record link handler of another table.
     * The user TSconfig of the backend user running the wizard must not influence the migration.
     */
    private function getTableOfRecordLinkHandlerContent(int $pageId): string
    {
        if (!isset($this->tableOfRecordLinkHandlerContent[$pageId])) {
            $rootLine = $this->pageAncestryResolver->resolve($pageId, 0)->getRawPages();
            ksort($rootLine);
            try {
                $site = $this->siteFinder->getSiteByPageId($pageId);
            } catch (SiteNotFoundException) {
                $site = new NullSite();
            }
            $pageTsConfig = $this->pageTsConfigFactory->create($rootLine, $site)->getPageTsConfigArray();
            $this->tableOfRecordLinkHandlerContent[$pageId] = (string)($pageTsConfig['TCEMAIN.']['linkHandler.']['content.']['configuration.']['table'] ?? '');
        }
        return $this->tableOfRecordLinkHandlerContent[$pageId];
    }

    /**
     * The table of the record link handler "content" of the root level and of the pages on the
     * root level or marked as root of a site, where it is usually configured
     *
     * @return array<int, string>
     */
    private function getTablesOfRecordLinkHandlerContentOfRootPages(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $pageIds = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('is_siteroot', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
                ),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $tables = [];
        foreach ([0, ...$pageIds] as $pageId) {
            $table = $this->getTableOfRecordLinkHandlerContent((int)$pageId);
            if ($table !== '') {
                $tables[(int)$pageId] = $table;
            }
        }
        return $tables;
    }

    private function migrateLinks(string $value, bool $isHtml, bool $allowRecordLink): string
    {
        return (string)preg_replace_callback(
            self::PAGE_LINK_WITH_NUMERIC_FRAGMENT,
            function (array $matches) use ($isHtml, $allowRecordLink): string {
                [, $pageUid, $parameters, $contentUid] = $matches;
                if ($allowRecordLink
                    && $parameters === ''
                    && MathUtility::canBeInterpretedAsInteger($pageUid)
                    && $this->isContentElementOnPage((int)$contentUid, (int)$pageUid)
                ) {
                    return 't3://record?identifier=content' . ($isHtml ? '&amp;' : '&') . 'uid=' . $contentUid;
                }
                return 't3://page?uid=' . $pageUid . $parameters . '#c' . $contentUid;
            },
            $value
        );
    }

    private function isContentElementOnPage(int $contentUid, int $pageUid): bool
    {
        $cacheIdentifier = $contentUid . '-' . $pageUid;
        if (!isset($this->contentElementOnPage[$cacheIdentifier])) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
            $queryBuilder->getRestrictions()->removeAll();
            $this->contentElementOnPage[$cacheIdentifier] = (int)$queryBuilder
                ->count('uid')
                ->from('tt_content')
                ->where(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($contentUid, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
                )
                ->executeQuery()
                ->fetchOne() > 0;
        }
        return $this->contentElementOnPage[$cacheIdentifier];
    }
}
