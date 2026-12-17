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

use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Resource\Exception\IllegalFileExtensionException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFileAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Exception\InvalidHashException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\Service\ExtractorService;
use TYPO3\CMS\Core\Type\File\ImageInfo;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The FAL Indexer
 */
class Indexer implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected array $filesToUpdate = [];

    /**
     * @var array<int, int>
     */
    protected array $identifiedFileUids = [];
    protected ResourceStorage $storage;
    protected ?ExtractorService $extractorService = null;

    public function __construct(ResourceStorage $storage)
    {
        $this->storage = $storage;
    }

    /**
     * Create index entry
     *
     * @throws \InvalidArgumentException
     */
    public function createIndexEntry(string $identifier): File
    {
        if ($identifier === '') {
            throw new \InvalidArgumentException(
                'Invalid file identifier given. It must not empty.',
                1401732565
            );
        }

        $fileProperties = $this->gatherFileInformationArray($identifier);
        $fileIndexRepository = $this->getFileIndexRepository();

        $record = $fileIndexRepository->addRaw($fileProperties);
        $fileObject = $this->getResourceFactory()->getFileObject($record['uid'], $record);

        $metaData = $this->extractRequiredMetaData($fileObject);
        if ($this->storage->autoExtractMetadataEnabled()) {
            $fileIndexRepository->updateIndexingTime($fileObject->getUid());
            $metaData = array_merge($metaData, $this->getExtractorService()->extractMetaData($fileObject));
        }
        $fileObject->getMetaData()->add($metaData)->save();

        return $fileObject;
    }

    /**
     * Update index entry and extract the metadata again
     *
     * With $preserveCreationDate the stored creation date is kept, as the file system
     * changes its ctime when a file is moved or renamed without changing its content.
     */
    public function updateIndexEntry(File $fileObject, bool $preserveCreationDate = false): File
    {
        $updatedInformation = $this->gatherFileInformationArray($fileObject->getIdentifier());
        if ($preserveCreationDate && $fileObject->getCreationTime() > 0) {
            unset($updatedInformation['creation_date']);
        }
        $this->updateIndexEntryWithChangedContent($fileObject, $updatedInformation);
        return $fileObject;
    }

    /**
     * Update the index entry of a file that was moved or renamed without changing
     * its contents. The stored creation date and metadata are kept, as the file
     * system changes the ctime on both operations and metadata may have been edited.
     * Metadata the core requires, such as image dimensions, is filled in when it is
     * still empty. When the file was moved from another storage, the same applies
     * to metadata the extractors of the target storage provide.
     *
     * @internal only to be used by ResourceStorage and the Indexer itself
     */
    public function updateIndexEntryOfRelocatedFile(File $fileObject, bool $storageChanged = false): File
    {
        $this->updateIndexEntryWithUnchangedContent($fileObject, $this->gatherFileInformationArray($fileObject->getIdentifier()), $storageChanged);
        return $fileObject;
    }

    protected function updateIndexEntryWithChangedContent(File $fileObject, array $updatedInformation): void
    {
        $fileObject->updateProperties($updatedInformation);
        $this->persistIndexEntry($fileObject);

        $metaData = $this->extractRequiredMetaData($fileObject);
        if ($this->storage->autoExtractMetadataEnabled()) {
            $metaData = array_merge($metaData, $this->getExtractorService()->extractMetaData($fileObject));
        }
        $fileObject->getMetaData()->add($metaData)->save();
    }

    protected function updateIndexEntryWithUnchangedContent(File $fileObject, array $updatedInformation, bool $storageChanged): void
    {
        if ($fileObject->getCreationTime() > 0) {
            unset($updatedInformation['creation_date']);
        }
        $fileObject->updateProperties($updatedInformation);
        $this->persistIndexEntry($fileObject);

        $metaDataRepository = $this->getMetaDataRepository();
        $storedMetaData = $metaDataRepository->findDefaultLanguageRecordByFileUid($fileObject->getUid());
        $metaData = $this->extractRequiredMetaData($fileObject);
        if (($storageChanged || $storedMetaData === []) && $this->storage->autoExtractMetadataEnabled()) {
            $metaData = array_merge($metaData, $this->getExtractorService()->extractMetaData($fileObject));
        }
        if ($storedMetaData === []) {
            $fileObject->getMetaData()->add($metaDataRepository->createMetaDataRecord($fileObject->getUid(), $metaData));
            return;
        }
        $missingMetaData = array_filter(
            $metaData,
            fn(mixed $value, string $key): bool => $this->isEmptyMetaDataValue($storedMetaData[$key] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        if ($missingMetaData !== []) {
            $updatedMetaData = $metaDataRepository->update($fileObject->getUid(), $missingMetaData, $storedMetaData);
            $this->addWrittenMetaDataToFileObject($fileObject, array_intersect_key($updatedMetaData, $missingMetaData));
        }
    }

    /**
     * The file object may have loaded its metadata before it was written. Without the
     * written values, it would reset them in the database when it is saved later on.
     * Other values of the file object are kept, as they may not have been saved yet.
     */
    protected function addWrittenMetaDataToFileObject(File $fileObject, array $writtenMetaData): void
    {
        $metaDataOfFileObject = $fileObject->getMetaData()->get();
        $outdatedMetaData = array_filter(
            $writtenMetaData,
            fn(string $key): bool => $this->isEmptyMetaDataValue($metaDataOfFileObject[$key] ?? null),
            ARRAY_FILTER_USE_KEY
        );
        if ($outdatedMetaData !== []) {
            $fileObject->getMetaData()->add($outdatedMetaData);
        }
    }

    /**
     * Numeric columns such as width or latitude store zero, in any notation, when no value is set
     */
    protected function isEmptyMetaDataValue(mixed $value): bool
    {
        return $value === null || $value === '' || (is_numeric($value) && (float)$value === 0.0);
    }

    protected function persistIndexEntry(File $fileObject): void
    {
        $fileIndexRepository = $this->getFileIndexRepository();
        $extractionOutstanding = !$this->storage->autoExtractMetadataEnabled()
            && $this->isExtractionOutstanding($fileIndexRepository->findOneByUid($fileObject->getUid()) ?: [], $fileObject->getSha1());
        $fileIndexRepository->update($fileObject);
        if (!$extractionOutstanding) {
            $fileIndexRepository->updateIndexingTime($fileObject->getUid());
        }
    }

    /**
     * Unchanged content, e.g. of a moved file, must not be extracted again, as this
     * would overwrite edited metadata. A pending extraction has to stay pending.
     */
    protected function isExtractionOutstanding(array $indexRecord, string $currentContentHash): bool
    {
        return ($indexRecord['sha1'] ?? '') !== $currentContentHash
            || (int)$indexRecord['tstamp'] > (int)$indexRecord['last_indexed'];
    }

    public function processChangesInStorages(): void
    {
        // get all file-identifiers from the storage
        $availableFiles = $this->storage->getFileIdentifiersInFolder($this->storage->getRootLevelFolder(false)->getIdentifier(), true, true);
        $this->detectChangedFilesInStorage($availableFiles);
        $this->processChangedAndNewFiles();

        $this->detectMissingFiles();
    }

    public function runMetaDataExtraction(int $maximumFileCount = -1): void
    {
        $fileIndexRecords = $this->getFileIndexRepository()->findInStorageWithIndexOutstanding($this->storage, $maximumFileCount);
        foreach ($fileIndexRecords as $indexRecord) {
            $fileObject = $this->getResourceFactory()->getFileObject($indexRecord['uid'], $indexRecord);
            // Check for existence of file before extraction
            if ($fileObject->exists()) {
                try {
                    $this->extractMetaData($fileObject);
                } catch (InsufficientFileAccessPermissionsException $e) {
                    //  We skip files that are not accessible
                } catch (IllegalFileExtensionException $e) {
                    //  We skip files that have an extension that we don't allow
                }
            } else {
                // Mark file as missing and continue with next record
                $this->getFileIndexRepository()->markFileAsMissing($indexRecord['uid']);
            }
        }
    }

    /**
     * Extract metadata for given fileObject
     */
    public function extractMetaData(File $fileObject): void
    {
        $metaData = array_merge([
            $fileObject->getMetaData()->get(),
        ], $this->getExtractorService()->extractMetaData($fileObject));

        $fileObject->getMetaData()->add($metaData)->save();

        $this->getFileIndexRepository()->updateIndexingTime($fileObject->getUid());
    }

    /**
     * Since by now all files in filesystem have been looked at, it is safe to assume,
     * that files that are indexed, but not touched in this run, are missing
     */
    protected function detectMissingFiles(): void
    {
        foreach ($this->getFileIndexRepository()->iterateUidsAndIdentifiersInStorage($this->storage) as $record) {
            // Check if the record retrieved from the database was associated
            // with an existing file.
            // If yes: All is good, file is in index and in database.
            // If no: Database record may need to be marked as removed (extra check!)
            if (isset($this->identifiedFileUids[(int)$record['uid']])) {
                continue;
            }

            if (!$this->storage->hasFile($record['identifier'])) {
                $this->getFileIndexRepository()->markFileAsMissing((int)$record['uid']);
            }
        }
    }

    /**
     * Check whether the extractor service supports this file according to file type restrictions.
     */
    protected function isFileTypeSupportedByExtractor(File $file, ExtractorInterface $extractor): bool
    {
        $isSupported = true;
        $fileTypeRestrictions = $extractor->getFileTypeRestrictions();
        if (!empty($fileTypeRestrictions) && !in_array($file->getType(), $fileTypeRestrictions)) {
            $isSupported = false;
        }
        return $isSupported;
    }

    /**
     * Adds updated files to the processing queue
     */
    protected function detectChangedFilesInStorage(array $fileIdentifierArray): void
    {
        foreach ($fileIdentifierArray as $fileIdentifier) {
            // skip processed files
            if ($this->storage->isWithinProcessingFolder($fileIdentifier)) {
                continue;
            }
            // Get the modification time for file-identifier from the storage
            $modificationTime = $this->storage->getFileInfoByIdentifier($fileIdentifier, ['mtime']);
            // Look if the the modification time in FS is higher than the one in database (key needed on timestamps)
            $indexRecord = $this->getFileIndexRepository()->findOneByStorageAndIdentifier($this->storage, $fileIdentifier);

            if ($indexRecord !== false) {
                $this->identifiedFileUids[(int)$indexRecord['uid']] = (int)$indexRecord['uid'];

                if ((int)$indexRecord['modification_date'] !== $modificationTime['mtime'] || $indexRecord['missing']) {
                    $this->filesToUpdate[$fileIdentifier] = $indexRecord;
                }
            } else {
                $this->filesToUpdate[$fileIdentifier] = null;
            }
        }
    }

    /**
     * A file is assumed to be moved or renamed when an index entry of this storage
     * with the same content hash points to a file that no longer exists. If several
     * entries qualify, the one with the same file name is the most likely origin.
     */
    protected function findIndexEntryOfMovedFile(string $identifier): ?array
    {
        $fileHash = $this->storage->hashFileByIdentifier($identifier, 'sha1');
        $fileName = basename($identifier);
        $candidate = null;
        foreach ($this->getFileIndexRepository()->findByContentHash($fileHash) as $fileIndexEntry) {
            if ((int)$fileIndexEntry['storage'] !== $this->storage->getUid()
                || $this->storage->hasFile($fileIndexEntry['identifier'])
            ) {
                continue;
            }
            if (basename($fileIndexEntry['identifier']) === $fileName) {
                return $fileIndexEntry;
            }
            $candidate ??= $fileIndexEntry;
        }
        return $candidate;
    }

    /**
     * Processes the Files which have been detected as "changed or new"
     * in the storage
     */
    protected function processChangedAndNewFiles(): void
    {
        foreach ($this->filesToUpdate as $identifier => $data) {
            try {
                if ($data === null) {
                    $fileIndexEntry = $this->findIndexEntryOfMovedFile($identifier);
                    if ($fileIndexEntry !== null) {
                        $fileObject = $this->getResourceFactory()->getFileObject((int)$fileIndexEntry['uid'], $fileIndexEntry);
                        $fileObject->updateProperties(['identifier' => $identifier]);
                        $this->updateIndexEntryOfRelocatedFile($fileObject);
                    } else {
                        $fileObject = $this->createIndexEntry($identifier);
                    }
                    $this->identifiedFileUids[$fileObject->getUid()] = $fileObject->getUid();
                } else {
                    $fileObject = $this->getResourceFactory()->getFileObject($data['uid'], $data);
                    $updatedInformation = $this->gatherFileInformationArray($identifier);
                    if ($updatedInformation['sha1'] === $data['sha1']) {
                        $this->updateIndexEntryWithUnchangedContent($fileObject, $updatedInformation, false);
                    } else {
                        $this->updateIndexEntryWithChangedContent($fileObject, $updatedInformation);
                    }
                }
            } catch (InvalidHashException $e) {
                $this->logger->error('Unable to create hash for file: {identifier}', ['identifier' => $identifier]);
            } catch (\Exception $e) {
                $this->logger->error('Unable to index / update file with identifier {identifier}', [
                    'identifier' => $identifier,
                    'exception' => $e,
                ]);
            }
        }
    }

    /**
     * Since the core desperately needs image sizes in metadata table put them there
     * This should be called after every "content" update and "record" creation
     */
    protected function extractRequiredMetaData(File $fileObject): array
    {
        $metaData = [];

        // since the core desperately needs image sizes in metadata table do this manually
        // prevent doing this for remote storages, remote storages must provide the data with extractors
        if ($fileObject->isImage() && $this->storage->getDriverType() === 'Local') {
            $rawFileLocation = $fileObject->getForLocalProcessing(false);
            $imageInfo = GeneralUtility::makeInstance(ImageInfo::class, $rawFileLocation);
            $metaData = [
                'width' => $imageInfo->getWidth(),
                'height' => $imageInfo->getHeight(),
            ];
        }

        return $metaData;
    }

    /****************************
     *         UTILITY
     ****************************/
    /**
     * Collects the information to be cached in sys_file
     */
    protected function gatherFileInformationArray(string $identifier): array
    {
        $fileInfo = $this->storage->getFileInfoByIdentifier($identifier);
        $fileInfo = $this->transformFromDriverFileInfoArrayToFileObjectFormat($fileInfo);
        $fileInfo['type'] = $this->getFileType($fileInfo['mime_type'])->value;
        $fileInfo['sha1'] = $this->storage->hashFileByIdentifier($identifier, 'sha1');
        $fileInfo['missing'] = 0;

        return $fileInfo;
    }

    /**
     * Maps the mimetype to a sys_file table type
     */
    protected function getFileType(string $mimeType): FileType
    {
        return FileType::tryFromMimeType($mimeType);
    }

    /**
     * However it happened, the properties of a file object which
     * are persisted to the database are named different than the
     * properties the driver returns in getFileInfo.
     * Therefore, a mapping must happen.
     */
    protected function transformFromDriverFileInfoArrayToFileObjectFormat(array $fileInfo): array
    {
        $mappingInfo = [
            // 'driverKey' => 'fileProperty' Key is from the driver, value is for the property in the file
            'size' => 'size',
            'atime' => null,
            'mtime' => 'modification_date',
            'ctime' => 'creation_date',
            'mimetype' => 'mime_type',
        ];
        $mappedFileInfo = [];
        foreach ($fileInfo as $key => $value) {
            if (array_key_exists($key, $mappingInfo)) {
                if ($mappingInfo[$key] !== null) {
                    $mappedFileInfo[$mappingInfo[$key]] = $value;
                }
            } else {
                $mappedFileInfo[$key] = $value;
            }
        }
        return $mappedFileInfo;
    }

    protected function getFileIndexRepository(): FileIndexRepository
    {
        return GeneralUtility::makeInstance(FileIndexRepository::class);
    }

    protected function getMetaDataRepository(): MetaDataRepository
    {
        return GeneralUtility::makeInstance(MetaDataRepository::class);
    }

    protected function getResourceFactory(): ResourceFactory
    {
        return GeneralUtility::makeInstance(ResourceFactory::class);
    }

    protected function getExtractorService(): ExtractorService
    {
        if ($this->extractorService === null) {
            $this->extractorService = GeneralUtility::makeInstance(ExtractorService::class);
        }
        return $this->extractorService;
    }
}
