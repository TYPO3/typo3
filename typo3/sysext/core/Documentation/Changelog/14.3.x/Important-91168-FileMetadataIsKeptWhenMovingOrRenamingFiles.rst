..  include:: /Includes.rst.txt

..  _important-91168-1796415985:

=======================================================================
Important: #91168 - File metadata is kept when moving or renaming files
=======================================================================

See :issue:`91168`

Description
===========

Moving or renaming a file or a folder in a file storage re-indexed the
affected files and ran the metadata extraction again. Metadata edited in
the backend, for example a title or a copyright notice, was overwritten
with the extracted values.

The contents of a moved or renamed file do not change, so its metadata
is no longer extracted again. This applies to

*   :php:`ResourceStorage->moveFile()` and :php:`ResourceStorage->renameFile()`,
*   :php:`ResourceStorage->moveFolder()` and
    :php:`ResourceStorage->renameFolder()` for all files within the folder,
*   files the indexer of the scheduler task "File Abstraction Layer: Update
    storage index" detects as moved or renamed, and
*   files whose modification time changed while their contents did not,
    for example after :bash:`touch` or a copy that does not preserve
    timestamps.

Only metadata that is still empty is filled in: the dimensions of images
in storages using the :php:`Local` driver, and, when a file is moved to
another storage with automatic metadata extraction enabled, the values of
the registered extractors. A missing metadata record is created. Files with
changed contents are extracted again as before.

When looking for the origin of a moved file, the indexer now only
considers records of the same storage, and prefers a record with the same
file name if several missing records have the same contents.

Impact on extractors and event listeners
----------------------------------------

As a consequence, the following no longer happens when a file is moved or
renamed within a storage, unless metadata is filled in as described above:

*   Metadata extractors implementing
    :php:`\TYPO3\CMS\Core\Resource\Index\ExtractorInterface` are not called.
*   :php:`\TYPO3\CMS\Core\Resource\Event\AfterFileMetaDataUpdatedEvent` is
    not dispatched.

Extensions that rely on either, for example to derive metadata from the
file name or the folder of a file, or to update a search index, should
listen to the events dispatched for the operation itself instead:

*   :php:`\TYPO3\CMS\Core\Resource\Event\AfterFileMovedEvent`
*   :php:`\TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent`
*   :php:`\TYPO3\CMS\Core\Resource\Event\AfterFolderMovedEvent`
*   :php:`\TYPO3\CMS\Core\Resource\Event\AfterFolderRenamedEvent`

The folder events do not carry the files within the folder. They can be
fetched recursively from the folder at its new location, which is
:php:`getTargetFolder()` of :php:`AfterFolderMovedEvent` and
:php:`getFolder()` of :php:`AfterFolderRenamedEvent`.

An extension that wants to extract metadata again, as before, can call
:php:`\TYPO3\CMS\Core\Resource\Index\Indexer->updateIndexEntry()` from
such a listener. The second argument keeps the stored creation date of the
file. Keep in mind that this overwrites metadata edited by users:

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/ExtractMetaDataOfRelocatedFile.php

    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\Resource\Event\AfterFileMovedEvent;
    use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
    use TYPO3\CMS\Core\Resource\File;
    use TYPO3\CMS\Core\Resource\Index\Indexer;
    use TYPO3\CMS\Core\Utility\GeneralUtility;

    final class ExtractMetaDataOfRelocatedFile
    {
        #[AsEventListener]
        public function __invoke(AfterFileMovedEvent|AfterFileRenamedEvent $event): void
        {
            $file = $event->getFile();
            if ($file instanceof File) {
                GeneralUtility::makeInstance(Indexer::class, $file->getStorage())
                    ->updateIndexEntry($file, true);
            }
        }
    }

Files moved or renamed outside of TYPO3 and detected by the indexer do
not dispatch any of these events. Their index record keeps its uid and
only its identifier changes, so extensions that keep their own data per
file should look it up by the uid of the file, not by its identifier.

..  index:: FAL, PHP-API, ext:core
