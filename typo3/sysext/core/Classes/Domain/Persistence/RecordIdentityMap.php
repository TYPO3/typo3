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

namespace TYPO3\CMS\Core\Domain\Persistence;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The identity map for records is a database access design pattern used to improve
 * performance by providing a context-specific, in-memory cache to prevent duplicate retrieval
 * of the same object data from the database.
 *
 * In TYPO3 Context, an instance of the RecordIdentityMap is also shared in Frontend
 * (e.g. RecordFactory) and Backend (Page Module) to know which records have been created
 * already.
 *
 * For this reason, the identity map is shared, but needs to be explicitly shared, and
 * is thus, NOT, marked as a singleton.
 *
 * Since we deal with "overlays", the same uid can stand for different records. Records are
 * therefore stored by uid and
 * - the language (including overlay type and fallback chain) and workspace of the context they
 *   were created with, as this context is also used to resolve their relations
 * - the uid of the version and of the translation they have been overlaid with
 *
 * In TYPO3 Context, the identity map is especially important to avoid infinite recursions
 * when resolving relations in records but allows to re-use existing objects used by this
 * map.
 *
 * The purpose for the Identity Map for Records is currently only for reading record objects
 * within one records (not writing, and not shared between requests).
 *
 * @internal not part of TYPO3 Core API as it is used on a low-level basis to keep state of created record objects.
 */
class RecordIdentityMap
{
    /**
     * @var array<string, array<int, array<string, RecordInterface>>>
     */
    protected array $recordMap = [];

    public function add(RecordInterface $record, ?Context $context = null): void
    {
        $this->recordMap[$record->getMainType()][$record->getUid()][$this->createVariantIdentifier($record, $context)] = $record;
    }

    public function has(RecordInterface $record, ?Context $context = null): bool
    {
        return $this->find($record, $context) !== null;
    }

    /**
     * Returns the stored record with the same uid, version and translation as the given record,
     * if it has been created for the same language and workspace.
     */
    public function find(RecordInterface $record, ?Context $context = null): ?RecordInterface
    {
        return $this->recordMap[$record->getMainType()][$record->getUid()][$this->createVariantIdentifier($record, $context)] ?? null;
    }

    /**
     * Returns the record that has been added first for this uid, regardless of its language and version.
     * Use find() to get the record of a specific context.
     */
    public function findByIdentifier(string $mainType, int $identifier): RecordInterface
    {
        if ($this->hasIdentifier($mainType, $identifier)) {
            return reset($this->recordMap[$mainType][$identifier]);
        }
        throw new \InvalidArgumentException(
            'Record with type "' . $mainType . '" and identifier "' . $identifier . '" not found in the Identity Map.',
            1720730774
        );
    }

    /**
     * Whether a record with this uid has been added, regardless of its language and version.
     */
    public function hasIdentifier(string $mainType, int $identifier): bool
    {
        return isset($this->recordMap[$mainType][$identifier]);
    }

    protected function createVariantIdentifier(RecordInterface $record, ?Context $context): string
    {
        $context ??= GeneralUtility::makeInstance(Context::class);
        /** @var LanguageAspect $languageAspect */
        $languageAspect = $context->getAspect('language');
        $computedProperties = $record->getComputedProperties();
        return implode('|', [
            $languageAspect->getId(),
            $languageAspect->getContentId(),
            $languageAspect->getOverlayType(),
            implode(',', $languageAspect->getFallbackChain()),
            (int)$context->getPropertyFromAspect('workspace', 'id', 0),
            (int)$computedProperties->getVersionedUid(),
            (int)$computedProperties->getLocalizedUid(),
        ]);
    }
}
