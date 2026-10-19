<?php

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

namespace TYPO3\CMS\Core\Resource\Index;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\RootLevelRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Database\Schema\Information\ColumnInfo;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataCreatedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataDeletedEvent;
use TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataUpdatedEvent;
use TYPO3\CMS\Core\Resource\Event\EnrichFileMetaDataEvent;
use TYPO3\CMS\Core\Resource\Exception\InvalidUidException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Type\File\ImageInfo;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Repository Class as an abstraction layer to sys_file_metadata
 *
 * Every access to table sys_file_metadata which is not handled by DataHandler
 * has to use this Repository class. It resolves the workspace and the language
 * version of a metadata record for the current context.
 */
#[Autoconfigure(public: true)]
readonly class MetaDataRepository
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {}

    /**
     * Returns array of meta-data properties
     */
    public function findByFile(File $file): array
    {
        $record = $this->findByFileUid($file->getUid());

        // It could be possible that the meta information is freshly
        // created and inserted into the database. If this is the case
        // we have to take care about correct meta information for width and
        // height in case of an image.
        // This logic can be transferred into a custom PSR-14 event listener in the future by just using
        // the AfterMetaDataCreated event.
        if (!empty($record['crdate']) && (int)$record['crdate'] === $GLOBALS['EXEC_TIME']) {
            if ($file->isType(FileType::IMAGE) && $file->getStorage()->getDriverType() === 'Local') {
                $fileNameAndPath = $file->getForLocalProcessing(false);

                $imageInfo = GeneralUtility::makeInstance(ImageInfo::class, $fileNameAndPath);

                $additionalMetaInformation = [
                    'width' => $imageInfo->getWidth(),
                    'height' => $imageInfo->getHeight(),
                ];

                $this->update($file->getUid(), $additionalMetaInformation, $record);
            }
            $record = $this->findByFileUid($file->getUid());
        }

        return $record;
    }

    /**
     * Retrieves metadata for file
     *
     * @param int $uid
     * @return array<string, string> $metaData
     * @throws InvalidUidException
     */
    public function findByFileUid(int $uid): array
    {
        $record = $this->findDefaultLanguageRecordByFileUid($uid);
        if ($record === []) {
            return [];
        }

        // The default language record is the basis for resolving both the workspace and the
        // language version of the metadata.
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        $pageRepository->versionOL('sys_file_metadata', $record);
        if (!is_array($record)) {
            // Deleted in the current workspace
            return [];
        }
        // getLanguageOverlay() also calls versionOL() on the language overlaid record
        $record = $pageRepository->getLanguageOverlay('sys_file_metadata', $record) ?? $record;

        return $this->eventDispatcher->dispatch(new EnrichFileMetaDataEvent($uid, (int)$record['uid'], $record))->getRecord();
    }

    /**
     * Retrieves the stored metadata record of a file in the default language, without resolving
     * its workspace or language version. This is the record that is written to, which still
     * exists if findByFileUid() returns nothing because the record is deleted in the current
     * workspace.
     *
     * @return array<string, string>
     * @throws InvalidUidException
     * @internal
     */
    public function findDefaultLanguageRecordByFileUid(int $uid): array
    {
        if ($uid <= 0) {
            throw new InvalidUidException('Metadata can only be retrieved for indexed files. UID: "' . $uid . '"', 1381590731);
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $queryBuilder->getRestrictions()
            ->add(GeneralUtility::makeInstance(RootLevelRestriction::class))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, $this->context->getAspect('workspace')->getId()));

        $record = $queryBuilder
            ->select('*')
            ->from('sys_file_metadata')
            ->where(
                $queryBuilder->expr()->eq('file', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter([LanguageMarker::DEFAULT_LANGUAGE, LanguageMarker::ALL_LANGUAGES], Connection::PARAM_INT_ARRAY))
            )
            // assure deterministic sorting across all databases
            ->orderBy('uid', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record ?: [];
    }

    /**
     * Create empty
     */
    public function createMetaDataRecord(int $fileUid, array $additionalFields = []): array
    {
        $emptyRecord = [
            'file' => $fileUid,
            'pid' => 0,
            'crdate' => $GLOBALS['EXEC_TIME'],
            'tstamp' => $GLOBALS['EXEC_TIME'],
            'l10n_diffsource' => '',
        ];
        $emptyRecord = array_merge($emptyRecord, $this->filterAndCropToTableColumns($additionalFields));

        $connection = $this->connectionPool->getConnectionForTable('sys_file_metadata');
        $connection->insert(
            'sys_file_metadata',
            $emptyRecord,
            ['l10n_diffsource' => Connection::PARAM_LOB]
        );

        $record = $emptyRecord;
        $record['uid'] = $connection->lastInsertId();

        return $this->eventDispatcher->dispatch(new AfterFileMetaDataCreatedEvent($fileUid, (int)$record['uid'], $record))->getRecord();
    }

    /**
     * @internal
     */
    public function copyTranslations(int $sourceFileUid, int $targetFileUid): void
    {
        $sourceDefaultLanguageRecord = $this->findDefaultLanguageRecordByFileUid($sourceFileUid);
        $targetDefaultLanguageRecord = $this->findDefaultLanguageRecordByFileUid($targetFileUid);
        if ($sourceDefaultLanguageRecord === [] || $targetDefaultLanguageRecord === []) {
            return;
        }
        $sourceDefaultLanguageUid = (int)$sourceDefaultLanguageRecord['uid'];
        $targetDefaultLanguageUid = (int)$targetDefaultLanguageRecord['uid'];
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $queryBuilder->getRestrictions()
            ->add(GeneralUtility::makeInstance(RootLevelRestriction::class))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, 0));
        $translations = $queryBuilder
            ->select('*')
            ->from('sys_file_metadata')
            ->where(
                $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter([$sourceDefaultLanguageUid, $targetDefaultLanguageUid], Connection::PARAM_INT_ARRAY))
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $existingTargetLanguages = [];
        foreach ($translations as $translation) {
            if ((int)$translation['l10n_parent'] === $targetDefaultLanguageUid) {
                $existingTargetLanguages[(int)$translation['sys_language_uid']] = true;
            }
        }
        foreach ($translations as $translation) {
            if ((int)$translation['l10n_parent'] !== $sourceDefaultLanguageUid || isset($existingTargetLanguages[(int)$translation['sys_language_uid']])) {
                continue;
            }
            unset($translation['uid'], $translation['file'], $translation['crdate'], $translation['tstamp']);
            $translation['l10n_parent'] = $targetDefaultLanguageUid;
            $this->createMetaDataRecord($targetFileUid, $translation);
        }
    }

    /**
     * Updates the metadata record in the database
     *
     * @param int $fileUid the file uid to update
     * @param array $updateData Data to update
     * @param ?array $metaDataFromDatabase Current meta data from database
     * @return array The updated database record - or just $metaDataFromDatabase if no update was done
     * @internal
     */
    public function update(int $fileUid, array $updateData, ?array $metaDataFromDatabase = null): array
    {
        // backwards compatibility layer
        $metaDataFromDatabase ??= $this->findByFileUid($fileUid);

        $updateRow = $this->filterAndCropToTableColumns($updateData);
        if ($updateRow === []) {
            // No valid keys to update - return current database row
            return $metaDataFromDatabase;
        }
        if (array_key_exists('uid', $updateRow)) {
            unset($updateRow['uid']);
        }
        $updateRow = array_diff_assoc($updateRow, $metaDataFromDatabase);
        if ($updateRow === []) {
            // Nothing to update - return current database row
            return $metaDataFromDatabase;
        }

        $updateRow['tstamp'] = time();
        $this->connectionPool->getConnectionForTable('sys_file_metadata')->update(
            'sys_file_metadata',
            $updateRow,
            [
                'uid' => (int)$metaDataFromDatabase['uid'],
            ]
        );

        return $this->eventDispatcher->dispatch(
            new AfterFileMetaDataUpdatedEvent($fileUid, (int)$metaDataFromDatabase['uid'], array_merge($metaDataFromDatabase, $updateRow))
        )->getRecord();
    }

    /**
     * Remove all metadata records for a certain file from the database
     *
     * @param int $fileUid
     */
    public function removeByFileUid(int $fileUid): void
    {
        $this->connectionPool->getConnectionForTable('sys_file_metadata')->delete(
            'sys_file_metadata',
            [
                'file' => $fileUid,
            ]
        );
        $this->eventDispatcher->dispatch(new AfterFileMetaDataDeletedEvent($fileUid));
    }

    /**
     * Removes values without a database column and crops string values to the
     * length of their column, so that overlong values, e.g. extracted from a
     * file, do not break the query.
     */
    private function filterAndCropToTableColumns(array $data): array
    {
        $tableFields = $this->getTableFields();
        $row = array_intersect_key($data, $tableFields);
        foreach ($row as $fieldName => $value) {
            $length = $tableFields[$fieldName]->length ?? null;
            if (!is_string($value) || $length === null) {
                continue;
            }
            $row[$fieldName] = match ($tableFields[$fieldName]->typeName) {
                'string' => mb_substr($value, 0, $length),
                'text' => mb_strcut($value, 0, $length),
                default => $value,
            };
        }
        return $row;
    }

    /**
     * Gets the fields that are available in the table
     *
     * @return array<string, ColumnInfo>
     */
    protected function getTableFields(): array
    {
        return $this->connectionPool
            ->getConnectionForTable('sys_file_metadata')
            ->getSchemaInformation()
            ->listTableColumnInfos('sys_file_metadata');
    }
}
