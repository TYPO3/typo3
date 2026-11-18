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

namespace TYPO3\CMS\Core\DataHandling\Localization;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Schema\Capability\LanguageAwareSchemaCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Decides which record a translated record is the translation of, and finds the translations of a record.
 *
 * The transOrigPointerField (l10n_parent) decides: a record pointing to a default language record
 * is its translation, whatever its translationSource (l10n_source) says. The translation source
 * only names the record the content was taken from, which may be a translation in another
 * language or a record the editor no longer connects it to. Only a record without a parent,
 * a copy in free mode, counts for the record it was copied from.
 *
 * A schema without language support has no translations: nothing is found and no parent is returned.
 *
 * @internal not part of TYPO3 Core API
 */
final readonly class TranslationIdentity
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Resolves the record a translated row is the translation of.
     *
     * @return non-negative-int uid of the translation parent, or of the record a copy in free mode was copied from, 0 if none
     */
    public function getTranslationParent(TcaSchema $schema, array $row): int
    {
        if (!$schema->isLanguageAware()) {
            return 0;
        }
        $languageCapability = $this->getLanguageCapability($schema);
        $parent = (int)($row[$languageCapability->getTranslationOriginPointerField()->getName()] ?? 0);
        if ($parent > 0 || !$languageCapability->hasTranslationSourceField()) {
            return max(0, $parent);
        }
        return max(0, (int)($row[$languageCapability->getTranslationSourceField()->getName()] ?? 0));
    }

    /**
     * Resolves the default language record a translated row is connected to.
     *
     * Rows in the default language and rows for all languages (-1) are connected to no record.
     *
     * Unlike getTranslationParent(), a copy in free mode is not connected to the record it was copied from.
     * A connected translation shares its translations with the record it is connected to.
     *
     * @return non-negative-int uid of the default language record, 0 if none
     */
    public function getConnectedParent(TcaSchema $schema, array $row): int
    {
        if (!$schema->isLanguageAware()) {
            return 0;
        }
        $languageCapability = $this->getLanguageCapability($schema);
        if ((int)($row[$languageCapability->getLanguageField()->getName()] ?? 0) <= LanguageMarker::DEFAULT_LANGUAGE) {
            return 0;
        }
        return max(0, (int)($row[$languageCapability->getTranslationOriginPointerField()->getName()] ?? 0));
    }

    /**
     * Rows of the translations of a record, with the workspace overlay applied.
     *
     * In a workspace, a record stays the translation of the record its live record points to,
     * as publishing keeps the translation parent of the live record. Language, page and
     * translation source are taken from the workspace version, so every candidate is checked
     * again after the overlay. Versions, moved ones included, are returned by the uid of their
     * live record.
     *
     * The rows found are the translations of a single record: one per language, apart from
     * deleted records and duplicates in broken data.
     *
     * @param int $uid Live uid of the record to find the translations of
     * @param int|null $pid Only find translations on this page
     * @param int|null $languageId Only find the translation in this language, otherwise all translations
     * @param int[] $limitToLanguageIds Used when $languageId is null: translated languages to include, all if empty
     * @return list<array<string, mixed>>
     */
    public function findTranslationRows(
        TcaSchema $schema,
        int $uid,
        ?int $pid,
        ?int $languageId,
        array $limitToLanguageIds,
        int $workspaceId,
        bool $includeDeletedRecords,
    ): array {
        if (!$schema->isLanguageAware()) {
            return [];
        }
        $table = $schema->getName();
        $languageCapability = $this->getLanguageCapability($schema);
        $languageFieldName = $languageCapability->getLanguageField()->getName();
        $translationOriginPointerFieldName = $languageCapability->getTranslationOriginPointerField()->getName();
        $limitToLanguageIds = array_map(intval(...), $limitToLanguageIds);

        $queryBuilder = $this->createQueryBuilder($table, $includeDeletedRecords);
        $queryBuilder->getRestrictions()->add(new WorkspaceRestriction($workspaceId));
        $queryBuilder
            ->select('*')
            ->from($table)
            ->where($this->createTranslationConstraint($queryBuilder, $languageCapability, [$uid]));
        if ($languageId !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq($languageFieldName, $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT))
            );
        } else {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->gt($languageFieldName, $queryBuilder->createNamedParameter(LanguageMarker::DEFAULT_LANGUAGE, Connection::PARAM_INT))
            );
            if ($limitToLanguageIds !== []) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in($languageFieldName, $queryBuilder->createNamedParameter($limitToLanguageIds, Connection::PARAM_INT_ARRAY))
                );
            }
        }
        if ($pid !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT))
            );
        }

        $candidates = [];
        $liveUidsOfMovedVersions = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            $liveUid = (int)($row['t3ver_oid'] ?? 0);
            if ($liveUid > 0) {
                $liveUidsOfMovedVersions[$liveUid] = $liveUid;
                continue;
            }
            $candidates[(int)$row['uid']] = $row;
        }
        $liveUidsOfMovedVersions = array_diff_key($liveUidsOfMovedVersions, $candidates);
        if ($liveUidsOfMovedVersions !== []) {
            $queryBuilder = $this->createQueryBuilder($table, $includeDeletedRecords);
            $liveRows = $queryBuilder
                ->select('*')
                ->from($table)
                ->where(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter(array_values($liveUidsOfMovedVersions), Connection::PARAM_INT_ARRAY))
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($liveRows as $row) {
                $candidates[(int)$row['uid']] = $row;
            }
        }
        ksort($candidates);

        $rows = [];
        foreach ($candidates as $liveRow) {
            $row = $liveRow;
            BackendUtility::workspaceOL($table, $row, $workspaceId);
            if (!is_array($row) || VersionState::tryFrom($row['t3ver_state'] ?? 0) === VersionState::DELETE_PLACEHOLDER) {
                continue;
            }
            $rowLanguageId = (int)($row[$languageFieldName] ?? 0);
            if ($languageId !== null && $rowLanguageId !== $languageId) {
                continue;
            }
            if ($languageId === null
                && ($rowLanguageId <= LanguageMarker::DEFAULT_LANGUAGE || ($limitToLanguageIds !== [] && !in_array($rowLanguageId, $limitToLanguageIds, true)))
            ) {
                continue;
            }
            if ($pid !== null && (int)$row['pid'] !== $pid) {
                continue;
            }
            $rowWithLiveTranslationParent = array_replace($row, [$translationOriginPointerFieldName => $liveRow[$translationOriginPointerFieldName] ?? 0]);
            if ($this->getTranslationParent($schema, $rowWithLiveTranslationParent) !== $uid) {
                continue;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Constraint matching all rows which are translations of one of the given records, see getTranslationParent().
     *
     * @param int[] $uids Uids of the records to match the translations of
     */
    public function createTranslationConstraint(QueryBuilder $queryBuilder, LanguageAwareSchemaCapability $languageCapability, array $uids): CompositeExpression|string
    {
        $uidsParameter = $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY);
        $translationOriginPointerFieldName = $languageCapability->getTranslationOriginPointerField()->getName();
        $translationOriginPointerConstraint = $queryBuilder->expr()->in($translationOriginPointerFieldName, $uidsParameter);
        if (!$languageCapability->hasTranslationSourceField()) {
            return $translationOriginPointerConstraint;
        }

        return $queryBuilder->expr()->or(
            $translationOriginPointerConstraint,
            $queryBuilder->expr()->and(
                $queryBuilder->expr()->eq($translationOriginPointerFieldName, $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->in($languageCapability->getTranslationSourceField()->getName(), $uidsParameter)
            )
        );
    }

    private function getLanguageCapability(TcaSchema $schema): LanguageAwareSchemaCapability
    {
        return $schema->getCapability(TcaSchemaCapability::Language);
    }

    private function createQueryBuilder(string $table, bool $includeDeletedRecords): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        if (!$includeDeletedRecords) {
            $queryBuilder->getRestrictions()->add(new DeletedRestriction());
        }
        return $queryBuilder;
    }
}
