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

namespace TYPO3\CMS\Extbase\Persistence\Generic;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Cache\Flush\CacheFlushDemand;
use TYPO3\CMS\Core\Cache\Flush\CacheFlusher;
use TYPO3\CMS\Core\Cache\Flush\CacheFlushingContext;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\MovedPositionResolver;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Schema\LanguageMarker;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Configuration\Exception\NoServerRequestGivenException;
use TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject;
use TYPO3\CMS\Extbase\DomainObject\AbstractValueObject;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Event\Persistence\EntityAddedToPersistenceEvent;
use TYPO3\CMS\Extbase\Event\Persistence\EntityFinalizedAfterPersistenceEvent;
use TYPO3\CMS\Extbase\Event\Persistence\EntityPersistedEvent;
use TYPO3\CMS\Extbase\Event\Persistence\EntityRemovedFromPersistenceEvent;
use TYPO3\CMS\Extbase\Event\Persistence\EntityUpdatedInPersistenceEvent;
use TYPO3\CMS\Extbase\Event\Persistence\ModifyQueryBeforeFetchingObjectCountEvent;
use TYPO3\CMS\Extbase\Event\Persistence\ModifyQueryBeforeFetchingObjectDataEvent;
use TYPO3\CMS\Extbase\Event\Persistence\ModifyResultAfterFetchingObjectCountEvent;
use TYPO3\CMS\Extbase\Event\Persistence\ModifyResultAfterFetchingObjectDataEvent;
use TYPO3\CMS\Extbase\Persistence\Exception\IllegalRelationTypeException;
use TYPO3\CMS\Extbase\Persistence\Exception\UnmanagedObjectException;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap\Relation;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\Generic\Storage\BackendInterface as StorageBackendInterface;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Reflection\ClassSchema\Property;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * A persistence backend. This backend maps objects to the relational model of the storage backend.
 * It persists all added, removed and changed objects.
 *
 * Warning: This is a stateful-shared service!
 *
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
class Backend implements BackendInterface
{
    protected PersistenceManagerInterface $persistenceManager;
    protected ObjectStorage $aggregateRootObjects;
    protected ObjectStorage $deletedEntities;
    protected ObjectStorage $changedEntities;
    protected ObjectStorage $visitedDuringPersistence;
    protected CacheFlushDemand $cacheFlushDemand;
    /** @var array<string, DomainObjectInterface> */
    protected array $formerToOneChildren = [];
    /** @var array<string, true> */
    protected array $attachedToOneChildren = [];

    public function __construct(
        protected readonly ConfigurationManagerInterface $configurationManager,
        protected readonly Session $session,
        protected readonly ReflectionService $reflectionService,
        protected readonly StorageBackendInterface $storageBackend,
        protected readonly DataMapFactory $dataMapFactory,
        protected readonly EventDispatcherInterface $eventDispatcher,
        protected readonly ReferenceIndex $referenceIndex,
        protected readonly TcaSchemaFactory $tcaSchemaFactory,
        protected readonly PersistenceCorrelationScope $correlationScope,
        protected readonly CacheFlusher $cacheFlusher,
        protected readonly CleanStateTracker $cleanStateTracker,
    ) {
        $this->aggregateRootObjects = new ObjectStorage();
        $this->deletedEntities = new ObjectStorage();
        $this->changedEntities = new ObjectStorage();
        $this->cacheFlushDemand = CacheFlushDemand::create();
    }

    public function setPersistenceManager(PersistenceManagerInterface $persistenceManager): void
    {
        $this->persistenceManager = $persistenceManager;
    }

    /**
     * Returns the number of records matching the query.
     *
     * @return int
     */
    public function getObjectCountByQuery(QueryInterface $query)
    {
        $event = new ModifyQueryBeforeFetchingObjectCountEvent($query);
        $this->eventDispatcher->dispatch($event);
        $query = $event->getQuery();
        $result = $this->storageBackend->getObjectCountByQuery($query);
        $event = new ModifyResultAfterFetchingObjectCountEvent($query, $result);
        $this->eventDispatcher->dispatch($event);
        return $event->getResult();
    }

    /**
     * Returns the object data matching the $query.
     *
     * @return list<array<string,mixed>>
     */
    public function getObjectDataByQuery(QueryInterface $query)
    {
        $event = new ModifyQueryBeforeFetchingObjectDataEvent($query);
        $this->eventDispatcher->dispatch($event);
        $query = $event->getQuery();
        $result = $this->storageBackend->getObjectDataByQuery($query);
        $event = new ModifyResultAfterFetchingObjectDataEvent($query, $result);
        $this->eventDispatcher->dispatch($event);
        return $event->getResult();
    }

    /**
     * Returns the (internal) identifier for the object, if it is known to the
     * backend. Otherwise NULL is returned.
     *
     * The returned identifier is the base identifier (UID or UID_localizedUID)
     * without the language content identifier suffix, suitable for use as an external identifier.
     *
     * @param object $object
     * @return string|null The identifier for the object if it is known, or NULL
     */
    public function getIdentifierByObject($object)
    {
        if ($object instanceof LazyLoadingProxy) {
            $object = $object->_loadRealInstance();
        }

        if (!is_object($object)) {
            return null;
        }

        $identifier = $this->session->getIdentifierByObject($object);
        if ($identifier === null) {
            return null;
        }

        return EntityIdentity::baseIdentifierOf($identifier);
    }

    /**
     * Returns the object with the (internal) identifier, if it is known to the
     * backend. Otherwise NULL is returned.
     *
     * @param string $identifier
     * @param string $className
     * @return object|null The object for the identifier if it is known, or NULL
     */
    public function getObjectByIdentifier($identifier, $className)
    {
        $query = $this->persistenceManager->createQueryForType($className);
        // This allows to fetch IDs for languages for default language AND language IDs
        // This is especially important when using the PropertyMapper of the Extbase MVC part to get
        // an object of the translated version of the incoming ID of a record.
        // "Free" mode (OVERLAYS_OFF) is mapped to OVERLAYS_MIXED - overlays need to be enabled for the
        // identity lookup, but hiding untranslated records is not a configured intent in free mode.
        // This is consistent with the same handling for related objects in DataMapper->getPreparedQuery().
        $languageAspect = $query->getQuerySettings()->getLanguageAspect();
        $languageAspect = new LanguageAspect(
            $languageAspect->getId(),
            $languageAspect->getContentId(),
            $languageAspect->getOverlayType() === LanguageAspect::OVERLAYS_OFF ? LanguageAspect::OVERLAYS_MIXED : $languageAspect->getOverlayType(),
            $languageAspect->getFallbackChain()
        );

        // Build language-aware session identifier
        $sessionIdentifier = (string)EntityIdentity::fromBaseIdentifier($identifier, $languageAspect);
        if ($this->session->hasIdentifier($sessionIdentifier, $className)) {
            return $this->session->getObjectByIdentifier($sessionIdentifier, $className);
        }

        $query->getQuerySettings()->setLanguageAspect($languageAspect);
        $query->getQuerySettings()->setRespectStoragePage(false);
        $query->getQuerySettings()->setRespectSysLanguage(false);
        return $query->matching($query->equals('uid', $identifier))->execute()->getFirst();
    }

    /**
     * Checks if the given object has ever been persisted.
     *
     * @param object $object The object to check
     * @return bool TRUE if the object is new, FALSE if the object exists in the repository
     */
    public function isNewObject($object)
    {
        return $this->getIdentifierByObject($object) === null;
    }

    /**
     * Sets the aggregate root objects
     */
    public function setAggregateRootObjects(ObjectStorage $objects)
    {
        $this->aggregateRootObjects = $objects;
    }

    /**
     * Sets the changed objects
     */
    public function setChangedEntities(ObjectStorage $entities)
    {
        $this->changedEntities = $entities;
    }

    /**
     * Sets the deleted objects
     */
    public function setDeletedEntities(ObjectStorage $entities)
    {
        $this->deletedEntities = $entities;
    }

    /**
     * Commits the current persistence session.
     */
    public function commit()
    {
        $this->correlationScope->reset();
        $this->formerToOneChildren = [];
        $this->attachedToOneChildren = [];
        $this->persistObjects();
        $this->removeFormerToOneChildren();
        $this->processDeletedObjects();
        $this->flushCachesOfPersistedRecords();
    }

    /**
     * Flushes the caches of the pages the persisted records are located on,
     * unless "persistence.enableAutomaticCacheClearing" is disabled. Cache
     * commands of Page TSconfig may flush further pages and cache tags, but
     * never the "pages" group or all caches.
     */
    protected function flushCachesOfPersistedRecords(): void
    {
        $demand = $this->cacheFlushDemand;
        $this->cacheFlushDemand = CacheFlushDemand::create();
        if ($demand->isEmpty() || !$this->isAutomaticCacheClearingEnabled()) {
            return;
        }
        $this->cacheFlusher->flush($demand, new CacheFlushingContext(canFlushPagesGroup: false, canFlushAllCaches: false));
    }

    protected function isAutomaticCacheClearingEnabled(): bool
    {
        try {
            $frameworkConfiguration = $this->configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK);
        } catch (NoServerRequestGivenException) {
            // Without a request, the persistence layer falls back to the default of the setting
            return true;
        }
        return (bool)($frameworkConfiguration['persistence']['enableAutomaticCacheClearing'] ?? true);
    }

    /**
     * Traverse and persist all aggregate roots and their object graph.
     */
    protected function persistObjects(): void
    {
        $checkedObjects = new ObjectStorage();
        foreach ($this->aggregateRootObjects as $object) {
            $this->assertObjectGraphIsManaged($object, $checkedObjects);
        }
        foreach ($this->changedEntities as $object) {
            $this->assertObjectGraphIsManaged($object, $checkedObjects);
        }
        $this->visitedDuringPersistence = new ObjectStorage();
        foreach ($this->aggregateRootObjects as $object) {
            /** @var DomainObjectInterface $object */
            if ($this->isNew($object)) {
                $this->insertObject($object);
            }
            $this->persistObject($object);
        }
        foreach ($this->changedEntities as $object) {
            $this->persistObject($object);
        }
    }

    /**
     * Makes sure that no object with a uid that the persistence layer does not manage is reachable from the given
     * object, before anything is written. Such an object, for example an unserialized or cloned entity, would be
     * written without knowing what has changed and would add its relations a second time.
     *
     * @throws UnmanagedObjectException
     */
    protected function assertObjectGraphIsManaged(DomainObjectInterface $object, ObjectStorage $checkedObjects): void
    {
        if ($checkedObjects->contains($object)) {
            return;
        }
        $checkedObjects->attach($object);
        $isUnmanaged = $object instanceof AbstractDomainObject && !$this->isNew($object) && !$this->cleanStateTracker->contains($object);
        if ($isUnmanaged) {
            throw new UnmanagedObjectException(
                sprintf('The object of type "%s" with uid %d is not managed by the persistence layer, for example because it was unserialized or cloned. Fetch it from the repository (or let the property mapper convert its identity) and apply the changes before adding or updating it.', $object::class, $object->getUid()),
                1792353237
            );
        }
        $dataMap = $this->dataMapFactory->buildDataMap($object::class);
        foreach ($this->reflectionService->getClassSchema($object::class)->getDomainObjectProperties() as $property) {
            $propertyName = $property->name;
            $propertyValue = $dataMap->isPersistableProperty($propertyName) ? $this->reflectionService->getRawEntityPropertyValue($object, $propertyName) : null;
            if ($propertyValue === null || $this->propertyValueIsLazyLoaded($propertyValue)) {
                continue;
            }
            foreach ($propertyValue instanceof ObjectStorage ? $propertyValue : [$propertyValue] as $relatedObject) {
                if ($relatedObject instanceof DomainObjectInterface && !$this->propertyValueIsLazyLoaded($relatedObject)) {
                    $this->assertObjectGraphIsManaged($relatedObject, $checkedObjects);
                }
            }
        }
    }

    /**
     * Persists the given object.
     */
    protected function persistObject(DomainObjectInterface $object): void
    {
        if (isset($this->visitedDuringPersistence[$object])) {
            return;
        }
        $row = [];
        $queue = [];
        $className = get_class($object);
        $dataMap = $this->dataMapFactory->buildDataMap($className);
        $classSchema = $this->reflectionService->getClassSchema($className);
        foreach ($classSchema->getDomainObjectProperties() as $property) {
            $propertyName = $property->name;
            if (!$dataMap->isPersistableProperty($propertyName)) {
                continue;
            }
            $propertyValue = $this->reflectionService->getRawEntityPropertyValue($object, $propertyName);
            if ($this->propertyValueIsLazyLoaded($propertyValue) && !$this->cleanStateTracker->isEntityPropertyDirty($object, $propertyName)) {
                continue;
            }
            $columnMap = $dataMap->getColumnMap($propertyName);
            if ($propertyValue instanceof ObjectStorage) {
                $cleanProperty = $this->cleanStateTracker->getOriginalEntityData($object)[$propertyName] ?? null;
                // objectstorage needs to be persisted if the object is new, the objectstorage is dirty, meaning it has
                // been changed after initial build, or an empty objectstorage is present and the cleanstate objectstorage
                // has childelements, meaning all elements should been removed from the objectstorage
                if ($this->isNew($object) || $this->cleanStateTracker->isEntityDirty($propertyValue) || ($propertyValue->count() === 0 && $cleanProperty && $cleanProperty->count() > 0)) {
                    $this->persistObjectStorage($propertyValue, $object, $propertyName, $row);
                    $this->cleanStateTracker->setOriginalEntityData($propertyValue);
                }
                foreach ($propertyValue as $containedObject) {
                    if ($containedObject instanceof DomainObjectInterface) {
                        $queue[] = $containedObject;
                    }
                }
            } elseif ($columnMap->typeOfRelation === Relation::HAS_AND_BELONGS_TO_MANY
                && ($propertyValue instanceof DomainObjectInterface || ($propertyValue === null && !$property->isObjectStorageType()))
            ) {
                if ($this->isNew($object) || $this->cleanStateTracker->isEntityPropertyDirty($object, $propertyName)) {
                    $this->persistSingleObjectRelation($propertyValue, $object, $propertyName, $columnMap, $row);
                }
                if ($propertyValue !== null) {
                    $queue[] = $propertyValue;
                }
            } elseif ($propertyValue instanceof DomainObjectInterface) {
                if ($this->cleanStateTracker->isEntityPropertyDirty($object, $propertyName)) {
                    $isToOne = $this->isToOneRelationViaForeignField($columnMap);
                    if ($this->isNew($propertyValue)) {
                        $this->insertObject($propertyValue, $object, $propertyName);
                    } elseif ($isToOne) {
                        $this->attachToOneChild($propertyValue, $object, $columnMap);
                    }
                    if ($isToOne) {
                        $this->rememberFormerToOneChild($object, $propertyName, $propertyValue);
                        $row[$columnMap->columnName] = 1;
                    } else {
                        $row[$columnMap->columnName] = $this->getPlainValue($propertyValue, null, $property);
                    }
                }
                $queue[] = $propertyValue;
            } elseif ($this->isNew($object) || $this->cleanStateTracker->isEntityPropertyDirty($object, $propertyName)) {
                if ($this->isToOneRelationViaForeignField($columnMap)) {
                    $this->rememberFormerToOneChild($object, $propertyName, null);
                }
                $row[$columnMap->columnName] = $this->getPlainValue($propertyValue, $columnMap, $property);
            }
        }
        if (!$this->isNew($object)
            && $this->cleanStateTracker->contains($object)
            && $this->cleanStateTracker->isEntityPropertyDirty($object, AbstractDomainObject::PROPERTY_PID)
        ) {
            $pageId = (int)$object->getPid();
            $row[AbstractDomainObject::PROPERTY_PID] = $pageId;
            foreach ($this->getInlineChildObjectsMovingWithParent($object) as $childObject) {
                $this->reflectionService->setRawEntityPropertyValue($childObject, AbstractDomainObject::PROPERTY_PID, $pageId);
                // A child persisted earlier in this run has to be visited again to write its new page
                $this->visitedDuringPersistence->detach($childObject);
                $queue[] = $childObject;
            }
        }
        $isRowWritten = !empty($row);
        if ($isRowWritten) {
            $this->updateObject($object, $row);
        }
        // An object that was inserted by this persistence run becomes managed, even if it had nothing left to write
        $isInsertedObject = !$this->cleanStateTracker->contains($object);
        if ($isRowWritten || $isInsertedObject) {
            $this->cleanStateTracker->setOriginalEntityData($object);
        }
        $this->visitedDuringPersistence[$object] = $object->getUid();
        foreach ($queue as $queuedObject) {
            $this->persistObject($queuedObject);
        }
        $this->eventDispatcher->dispatch(new EntityPersistedEvent($object));
    }

    /**
     * Returns the persisted children of the inline relations of an object, which move along with it
     * to another page, as DataHandler moves them, unless the field sets "disableMovingChildrenWithParent".
     *
     * @return list<DomainObjectInterface>
     */
    protected function getInlineChildObjectsMovingWithParent(DomainObjectInterface $object): array
    {
        $className = get_class($object);
        $dataMap = $this->dataMapFactory->buildDataMap($className);
        $schema = $this->tcaSchemaFactory->has($dataMap->tableName) ? $this->tcaSchemaFactory->get($dataMap->tableName) : null;
        if ($schema !== null && $dataMap->recordType !== null && $schema->hasSubSchema((string)$dataMap->recordType)) {
            $schema = $schema->getSubSchema((string)$dataMap->recordType);
        }
        $childObjects = [];
        foreach ($this->reflectionService->getClassSchema($className)->getDomainObjectProperties() as $property) {
            $propertyName = $property->name;
            if (!$dataMap->isPersistableProperty($propertyName)) {
                continue;
            }
            $columnMap = $dataMap->getColumnMap($propertyName);
            if ($columnMap->parentKeyFieldName === null
                || !in_array($columnMap->typeOfRelation, [Relation::HAS_ONE, Relation::HAS_MANY], true)
            ) {
                continue;
            }
            if ($schema !== null
                && $schema->hasField($columnMap->columnName)
                && ($schema->getField($columnMap->columnName)->getConfiguration()['behaviour']['disableMovingChildrenWithParent'] ?? false)
            ) {
                continue;
            }
            $propertyValue = $this->reflectionService->getRawEntityPropertyValue($object, $propertyName);
            if ($propertyValue instanceof LazyLoadingProxy) {
                $propertyValue = $propertyValue->_loadRealInstance();
            }
            // Iterating a lazy object storage loads the children that are not in memory yet
            foreach ($propertyValue instanceof ObjectStorage ? $propertyValue : [$propertyValue] as $childObject) {
                if ($childObject instanceof DomainObjectInterface && !$this->isNew($childObject)) {
                    $childObjects[] = $childObject;
                }
            }
        }
        return $childObjects;
    }

    /**
     * A 1:1 relation stored in the child record: the child points to the parent, the parent column holds the
     * number of children.
     */
    protected function isToOneRelationViaForeignField(?ColumnMap $columnMap): bool
    {
        return $columnMap?->typeOfRelation === Relation::HAS_ONE && $columnMap->parentKeyFieldName !== null;
    }

    /**
     * Points an existing child of a 1:1 relation to the parent. New children get this from insertObject().
     */
    protected function attachToOneChild(DomainObjectInterface $child, DomainObjectInterface $parentObject, ColumnMap $columnMap): void
    {
        $row = [$columnMap->parentKeyFieldName => $this->reflectionService->getRawEntityPropertyValue($parentObject, AbstractDomainObject::PROPERTY_LOCALIZED_UID) ?: $parentObject->getUid()];
        if ($columnMap->parentTableFieldName !== null) {
            $row[$columnMap->parentTableFieldName] = $this->dataMapFactory->buildDataMap(get_class($parentObject))->tableName;
        }
        $this->updateObject($child, array_merge($columnMap->relationTableMatchFields, $row));
        $this->attachedToOneChildren[$this->getToOneChildKey($child)] = true;
    }

    /**
     * Remembers the child a 1:1 relation held before, if it was replaced or removed. It is deleted at the end of
     * the commit, unless it was attached to another parent in the meantime.
     */
    protected function rememberFormerToOneChild(DomainObjectInterface $parentObject, string $propertyName, ?DomainObjectInterface $currentChild): void
    {
        $formerChild = $this->cleanStateTracker->getOriginalEntityData($parentObject)[$propertyName] ?? null;
        if ($formerChild instanceof LazyLoadingProxy) {
            $formerChild = $formerChild->_loadRealInstance();
        }
        if ($formerChild instanceof DomainObjectInterface && !$this->isNew($formerChild)
            && ($currentChild === null || $this->getToOneChildKey($formerChild) !== $this->getToOneChildKey($currentChild))
        ) {
            $this->formerToOneChildren[$this->getToOneChildKey($formerChild)] = $formerChild;
        }
    }

    /**
     * The clean state may hold a lazy proxy instead of the loaded child, so children are identified by class and uid.
     */
    protected function getToOneChildKey(DomainObjectInterface $child): string
    {
        return $child::class . ':' . $child->getUid();
    }

    protected function removeFormerToOneChildren(): void
    {
        foreach ($this->formerToOneChildren as $key => $formerChild) {
            if (!isset($this->attachedToOneChildren[$key])) {
                $this->removeEntity($formerChild);
            }
        }
    }

    /**
     * Checks, if the property value is lazy loaded and was not initialized
     */
    protected function propertyValueIsLazyLoaded(mixed $propertyValue): bool
    {
        if ($propertyValue instanceof LazyLoadingProxy) {
            return true;
        }
        if (($propertyValue instanceof LazyObjectStorage) && $propertyValue->isInitialized() === false) {
            return true;
        }
        if (is_object($propertyValue) && new \ReflectionClass($propertyValue)->isUninitializedLazyObject($propertyValue)) {
            return true;
        }
        return false;
    }

    /**
     * Persists an object storage. Objects of a 1:n or m:n relation are queued and processed with the parent object.
     * A 1:1 relation gets persisted immediately. Objects which were removed from the property were detached from
     * the parent object. They will not be deleted by default. You have to add the attribute
     * #[\TYPO3\CMS\Extbase\Attribute\ORM\Cascade(['value' => 'remove'])] to the property if you want them to
     * be deleted as well.
     *
     * @param \TYPO3\CMS\Extbase\Persistence\ObjectStorage $objectStorage The object storage to be persisted.
     * @param DomainObjectInterface $parentObject The parent object. One of the properties holds the object storage.
     * @param string $propertyName The name of the property holding the object storage.
     * @param array $row The row array of the parent object to be persisted. It's passed by reference and gets filled with either a comma separated list of uids (csv) or the number of contained objects.
     */
    protected function persistObjectStorage(
        ObjectStorage $objectStorage,
        DomainObjectInterface $parentObject,
        string $propertyName,
        array &$row
    ): void {
        $className = get_class($parentObject);
        $dataMapper = GeneralUtility::makeInstance(DataMapper::class);
        $columnMap = $this->dataMapFactory->buildDataMap($className)->getColumnMap($propertyName);
        $property = $this->reflectionService->getClassSchema($className)->getProperty($propertyName);
        foreach ($this->getRemovedChildObjects($parentObject, $propertyName) as $removedObject) {
            $this->detachObjectFromParentObject($removedObject, $parentObject, $propertyName);
            if ($columnMap->typeOfRelation === Relation::HAS_MANY && $property->cascade === 'remove') {
                $this->removeEntity($removedObject);
            }
        }

        $objectsKeepingTheirPosition = $this->getObjectsKeepingTheirPosition($objectStorage, $parentObject, $propertyName);
        $cleanProperty = $this->cleanStateTracker->getOriginalEntityData($parentObject)[$propertyName] ?? null;
        // Children sorted otherwise, e.g. by DataHandler in steps of 256, would keep their place before a new or
        // moved child at its position, so all children are numbered from 1, as DataHandler does for the relation.
        $renumberAllChildren = $columnMap->typeOfRelation === Relation::HAS_MANY
            && !empty($columnMap->childSortByFieldName)
            && $this->hasChildWithChangedPosition($objectStorage, $cleanProperty);
        $currentUids = [];
        $sortingPosition = 1;
        $updateSortingOfFollowing = false;

        foreach ($objectStorage as $object) {
            /** @var DomainObjectInterface $object */
            if (empty($currentUids)) {
                $sortingPosition = 1;
            } else {
                $sortingPosition++;
            }
            if ($this->isNew($object)) {
                $this->insertObject($object, $parentObject);
                $this->attachObjectToParentObject($object, $parentObject, $propertyName, $sortingPosition);
                // if a new object is inserted, all objects after this need to have their sorting updated
                $updateSortingOfFollowing = true;
            } elseif ($cleanProperty === null || $cleanProperty->getPosition($object) === null) {
                // if parent object is new then it doesn't have cleanProperty yet; before attaching object it's clean position is null
                $this->attachObjectToParentObject($object, $parentObject, $propertyName, $sortingPosition);
                // if a relation is dirty (speaking the same object is removed and added again at a different position), all objects after this needs to be updated the sorting
                $updateSortingOfFollowing = true;
            } elseif ($objectStorage->isRelationDirty($object) || $cleanProperty->getPosition($object) !== $objectStorage->getPosition($object)) {
                $this->updateRelationOfObjectToParentObject($object, $parentObject, $propertyName, $sortingPosition, !isset($objectsKeepingTheirPosition[$object]));
                $updateSortingOfFollowing = true;
            } elseif ($renumberAllChildren) {
                $this->updateRelationOfObjectToParentObject($object, $parentObject, $propertyName, $sortingPosition, false);
            } elseif ($updateSortingOfFollowing) {
                if ($sortingPosition > $objectStorage->getPosition($object)) {
                    $this->updateRelationOfObjectToParentObject($object, $parentObject, $propertyName, $sortingPosition, !isset($objectsKeepingTheirPosition[$object]));
                } else {
                    $sortingPosition = $objectStorage->getPosition($object);
                }
            }
            $currentUids[] = $object->getUid();
        }

        if ($columnMap->parentKeyFieldName === null) {
            $row[$columnMap->columnName] = implode(',', $currentUids);
        } else {
            $row[$columnMap->columnName] = $dataMapper->countRelated($parentObject, $propertyName);
        }
    }

    /**
     * Checks whether a child of the object storage is new, was attached or was moved since it was fetched.
     */
    private function hasChildWithChangedPosition(ObjectStorage $objectStorage, ?ObjectStorage $cleanProperty): bool
    {
        foreach ($objectStorage as $object) {
            if ($this->isNew($object)
                || $cleanProperty?->getPosition($object) === null
                || $objectStorage->isRelationDirty($object)
                || $cleanProperty->getPosition($object) !== $objectStorage->getPosition($object)
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the children of a 1:n relation that already belonged to the parent object and were not moved
     * among their siblings. Persisting their relation renumbers them at most, which is no modification.
     *
     * @return \SplObjectStorage<object, mixed>
     */
    private function getObjectsKeepingTheirPosition(ObjectStorage $objectStorage, DomainObjectInterface $parentObject, string $propertyName): \SplObjectStorage
    {
        $objectsKeepingTheirPosition = new \SplObjectStorage();
        $columnMap = $this->dataMapFactory->buildDataMap(get_class($parentObject))->getColumnMap($propertyName);
        $cleanProperty = $this->cleanStateTracker->getOriginalEntityData($parentObject)[$propertyName] ?? null;
        if ($columnMap->typeOfRelation !== Relation::HAS_MANY || !$cleanProperty instanceof ObjectStorage) {
            return $objectsKeepingTheirPosition;
        }
        $formerPositions = [];
        foreach ($cleanProperty->toArray() as $position => $object) {
            $formerPositions[spl_object_id($object)] = $position;
        }
        $objects = array_filter(
            $objectStorage->toArray(),
            static fn(object $object): bool => isset($formerPositions[spl_object_id($object)])
        );
        $movedPositions = [];
        if (!empty($columnMap->childSortByFieldName)) {
            $movedPositions = MovedPositionResolver::resolve(
                array_map(static fn(object $object): int => $formerPositions[spl_object_id($object)], $objects)
            );
        }
        foreach (array_diff_key($objects, $movedPositions) as $object) {
            $objectsKeepingTheirPosition[$object] = null;
        }
        return $objectsKeepingTheirPosition;
    }

    /**
     * Persists an MM field that holds at most one related object, as DataHandler does. One MM row for
     * the related object replaces the existing MM rows of the property. The field of the parent object
     * gets the number of relations, 0 or 1.
     *
     * @param array $row The row of the parent object to be persisted, passed by reference. It gets the number of relations.
     */
    private function persistSingleObjectRelation(
        ?DomainObjectInterface $relatedObject,
        DomainObjectInterface $parentObject,
        string $propertyName,
        ColumnMap $columnMap,
        array &$row
    ): void {
        $relationMatchFields = [];
        if ($columnMap->parentKeyFieldName !== null) {
            $parentUid = (int)($this->reflectionService->getRawEntityPropertyValue($parentObject, AbstractDomainObject::PROPERTY_LOCALIZED_UID) ?: $parentObject->getUid());
            $relationMatchFields[$columnMap->parentKeyFieldName] = $parentUid;
        }
        $this->storageBackend->removeRow(
            $columnMap->relationTableName,
            array_merge($columnMap->relationTableMatchFields, $relationMatchFields)
        );
        if ($relatedObject !== null) {
            if ($this->isNew($relatedObject)) {
                $this->insertObject($relatedObject, $parentObject);
            }
            $this->insertRelationInRelationtable($relatedObject, $parentObject, $propertyName, 1);
        }
        $row[$columnMap->columnName] = $relatedObject === null ? 0 : 1;
    }

    /**
     * Returns the removed objects determined by a comparison of the clean property value
     * with the actual property value.
     */
    protected function getRemovedChildObjects(DomainObjectInterface $object, string $propertyName): array
    {
        $removedObjects = [];
        $cleanPropertyValue = $this->cleanStateTracker->getOriginalEntityData($object)[$propertyName] ?? null;
        if (is_array($cleanPropertyValue) || $cleanPropertyValue instanceof \Iterator) {
            $propertyValue = $this->reflectionService->getRawEntityPropertyValue($object, $propertyName);
            foreach ($cleanPropertyValue as $containedObject) {
                if (!$propertyValue->contains($containedObject)) {
                    $removedObjects[] = $containedObject;
                }
            }
        }
        return $removedObjects;
    }

    /**
     * Updates the fields defining the relation between the object and the parent object.
     */
    protected function attachObjectToParentObject(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $parentPropertyName,
        int $sortingPosition = 0
    ): void {
        $parentDataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $parentColumnMap = $parentDataMap->getColumnMap($parentPropertyName);
        if ($parentColumnMap->typeOfRelation === Relation::HAS_MANY) {
            $this->attachObjectToParentObjectRelationHasMany($object, $parentObject, $parentPropertyName, $sortingPosition);
        } elseif ($parentColumnMap->typeOfRelation === Relation::HAS_AND_BELONGS_TO_MANY) {
            $this->insertRelationInRelationtable($object, $parentObject, $parentPropertyName, $sortingPosition);
        }
    }

    /**
     * Updates the fields defining the relation between the object and the parent object.
     */
    protected function updateRelationOfObjectToParentObject(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $parentPropertyName,
        int $sortingPosition = 0,
        bool $updateModificationDate = true
    ): void {
        $parentDataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $parentColumnMap = $parentDataMap->getColumnMap($parentPropertyName);
        if ($parentColumnMap->typeOfRelation === Relation::HAS_MANY) {
            $this->attachObjectToParentObjectRelationHasMany($object, $parentObject, $parentPropertyName, $sortingPosition, $updateModificationDate);
        } elseif ($parentColumnMap->typeOfRelation === Relation::HAS_AND_BELONGS_TO_MANY) {
            $this->updateRelationInRelationTable($object, $parentObject, $parentPropertyName, $sortingPosition);
        }
    }

    /**
     * Updates fields defining the relation between the object and the parent object in relation has-many.
     *
     * @throws IllegalRelationTypeException
     */
    protected function attachObjectToParentObjectRelationHasMany(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $parentPropertyName,
        int $sortingPosition = 0,
        bool $updateModificationDate = true
    ): void {
        $parentDataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $parentColumnMap = $parentDataMap->getColumnMap($parentPropertyName);
        if ($parentColumnMap->typeOfRelation !== Relation::HAS_MANY) {
            throw new IllegalRelationTypeException(
                'Parent column relation type is ' . Relation::class . '::' . $parentColumnMap->typeOfRelation->name
                . ' but should be ' . Relation::class . '::' . Relation::HAS_MANY->name,
                1345368105
            );
        }
        $row = [];
        if ($parentColumnMap->parentKeyFieldName !== null) {
            $row[$parentColumnMap->parentKeyFieldName] = $this->reflectionService->getRawEntityPropertyValue($parentObject, AbstractDomainObject::PROPERTY_LOCALIZED_UID) ?: $parentObject->getUid();
            if ($parentColumnMap->parentTableFieldName !== null) {
                $row[$parentColumnMap->parentTableFieldName] = $parentDataMap->tableName;
            }
            $row = array_merge($parentColumnMap->relationTableMatchFields, $row);
        }
        $childSortByFieldName = $parentColumnMap->childSortByFieldName;
        if (!empty($childSortByFieldName)) {
            $row[$childSortByFieldName] = $sortingPosition;
        }
        if (!empty($row)) {
            $this->updateObject($object, $row, $updateModificationDate);
        }
    }

    /**
     * Updates the fields defining the relation between the object and the parent object.
     */
    protected function detachObjectFromParentObject(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $parentPropertyName
    ): void {
        $parentDataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $parentColumnMap = $parentDataMap->getColumnMap($parentPropertyName);
        if ($parentColumnMap->typeOfRelation === Relation::HAS_MANY) {
            $row = [];
            if ($parentColumnMap->parentKeyFieldName !== null) {
                $row[$parentColumnMap->parentKeyFieldName] = 0;
                if ($parentColumnMap->parentTableFieldName !== null) {
                    $row[$parentColumnMap->parentTableFieldName] = '';
                }
                if (!empty($parentColumnMap->relationTableMatchFields)) {
                    $row = array_merge(array_fill_keys(array_keys($parentColumnMap->relationTableMatchFields), ''), $row);
                }
            }
            if (!empty($parentColumnMap->childSortByFieldName)) {
                $row[$parentColumnMap->childSortByFieldName] = 0;
            }
            if (!empty($row)) {
                $this->updateObject($object, $row);
            }
        } elseif ($parentColumnMap->typeOfRelation === Relation::HAS_AND_BELONGS_TO_MANY) {
            $this->deleteRelationFromRelationtable($object, $parentObject, $parentPropertyName);
        }
    }

    /**
     * Inserts an object in the storage backend
     */
    protected function insertObject(
        DomainObjectInterface $object,
        ?DomainObjectInterface $parentObject = null,
        string $parentPropertyName = ''
    ): void {
        if ($object instanceof AbstractValueObject) {
            $result = $this->getUidOfAlreadyPersistedValueObject($object);
            if ($result !== null) {
                $this->reflectionService->setRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_UID, $result);
                return;
            }
        }
        $className = get_class($object);
        $dataMap = $this->dataMapFactory->buildDataMap($className);
        $row = [];
        $classSchema = $this->reflectionService->getClassSchema($className);
        foreach ($classSchema->getDomainObjectProperties() as $property) {
            $propertyName = $property->name;
            if (!$dataMap->isPersistableProperty($propertyName)) {
                continue;
            }
            $propertyValue = $this->reflectionService->getRawEntityPropertyValue($object, $propertyName);
            if ($this->propertyValueIsLazyLoaded($propertyValue)) {
                continue;
            }
            $columnMap = $dataMap->getColumnMap($propertyName);
            if ($columnMap->typeOfRelation === Relation::HAS_ONE) {
                $row[$columnMap->columnName] = 0;
            } elseif ($columnMap->typeOfRelation !== Relation::NONE) {
                if ($columnMap->parentKeyFieldName === null) {
                    // CSV type relation
                    $row[$columnMap->columnName] = '';
                } else {
                    // MM type relation
                    $row[$columnMap->columnName] = 0;
                }
            } elseif ($propertyValue !== null) {
                $row[$columnMap->columnName] = $this->getPlainValue($propertyValue, $columnMap, $property);
            }
        }
        $this->addCommonFieldsToRow($object, $row);
        if ($dataMap->languageIdColumnName !== null && $this->reflectionService->getRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LANGUAGE_UID) === null) {
            $row[$dataMap->languageIdColumnName] = LanguageMarker::DEFAULT_LANGUAGE;
            $this->reflectionService->setRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LANGUAGE_UID, LanguageMarker::DEFAULT_LANGUAGE);
        }
        if ($dataMap->translationOriginColumnName !== null) {
            $row[$dataMap->translationOriginColumnName] = 0;
        }
        if ($dataMap->translationOriginDiffSourceName !== null) {
            $row[$dataMap->translationOriginDiffSourceName] = '';
        }
        if ($parentObject !== null && $parentPropertyName) {
            $parentColumnDataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject))->getColumnMap($parentPropertyName);
            $row = array_merge($parentColumnDataMap->relationTableMatchFields, $row);
            if ($parentColumnDataMap->parentKeyFieldName !== null) {
                $row[$parentColumnDataMap->parentKeyFieldName] = (int)$parentObject->getUid();
            }
        }

        if ($parentObject) {
            // Ensure a nested object respects the storage PID for new records or inherits the storage PID from
            // the parent object.
            $storagePidForObject = $this->determineStoragePageIdForNewRecord($object);
            if ($storagePidForObject === 0) {
                $storagePidForObject = $parentObject->getPid() ?? 0;
            }
            $row['pid'] = $storagePidForObject;
        }

        $uid = $this->storageBackend->addRow($dataMap->tableName, $row);
        $localizedUid = $this->reflectionService->getRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LOCALIZED_UID);
        $identifier = (string)EntityIdentity::fromRow(['uid' => $uid, '_LOCALIZED_UID' => $localizedUid]);
        $this->reflectionService->setRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_UID, $uid);
        $this->reflectionService->setRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_PID, (int)$row['pid']);
        if ($uid >= 1) {
            $this->cacheFlushDemand = $this->cacheFlushDemand->withRecord($dataMap->tableName, $uid);
            $this->eventDispatcher->dispatch(new EntityAddedToPersistenceEvent($object));
        }

        $this->referenceIndex->updateRefIndexTable($dataMap->tableName, $uid);
        $this->session->registerObject($object, $identifier);
        if ($uid >= 1) {
            $this->eventDispatcher->dispatch(new EntityFinalizedAfterPersistenceEvent($object));
        }
    }

    /**
     * Tests, if the given Value Object already exists in the storage backend and if so, it returns the uid.
     *
     * @return int|null The matching uid if an object was found, else null
     */
    protected function getUidOfAlreadyPersistedValueObject(AbstractValueObject $object): ?int
    {
        return $this->storageBackend->getUidOfAlreadyPersistedValueObject($object);
    }

    /**
     * Inserts mm-relation into a relation table
     *
     * @return int The uid of the inserted row
     */
    protected function insertRelationInRelationtable(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $propertyName,
        ?int $sortingPosition = null
    ): int {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $columnMap = $dataMap->getColumnMap($propertyName);
        $parentUid = $parentObject->getUid();
        if ($this->reflectionService->getRawEntityPropertyValue($parentObject, AbstractDomainObject::PROPERTY_LOCALIZED_UID) !== null) {
            $parentUid = $this->reflectionService->getRawEntityPropertyValue($parentObject, AbstractDomainObject::PROPERTY_LOCALIZED_UID);
        }
        $row = [];
        if ($columnMap->parentKeyFieldName !== null) {
            $row[$columnMap->parentKeyFieldName] = (int)$parentUid;
        }
        if ($columnMap->childKeyFieldName !== null) {
            $row[$columnMap->childKeyFieldName] = (int)$object->getUid();
        }
        if ($columnMap->childSortByFieldName !== null) {
            $row[$columnMap->childSortByFieldName] = $sortingPosition ?? 0;
        }
        $relationTableName = $columnMap->relationTableName;
        if ($this->tcaSchemaFactory->has($relationTableName)) {
            $row[AbstractDomainObject::PROPERTY_PID] = $this->determineStoragePageIdForNewRecord();
        }
        $row = array_merge($columnMap->relationTableMatchFields, $row);
        return $this->storageBackend->addRow($relationTableName, $row, true);
    }

    /**
     * Updates mm-relation in a relation table
     *
     * @return bool TRUE if update was successfully
     */
    protected function updateRelationInRelationTable(
        DomainObjectInterface $object,
        DomainObjectInterface $parentObject,
        string $propertyName,
        int $sortingPosition = 0
    ): bool {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $columnMap = $dataMap->getColumnMap($propertyName);
        $row = [];
        if ($columnMap->parentKeyFieldName !== null) {
            $row[$columnMap->parentKeyFieldName] = (int)$parentObject->getUid();
        }
        if ($columnMap->childKeyFieldName !== null) {
            $row[$columnMap->childKeyFieldName] = (int)$object->getUid();
        }
        if ($columnMap->childSortByFieldName !== null) {
            $row[$columnMap->childSortByFieldName] = $sortingPosition;
        }
        $relationTableName = $columnMap->relationTableName;
        $row = array_merge($columnMap->relationTableMatchFields, $row);
        $this->storageBackend->updateRelationTableRow($relationTableName, $row);
        return true;
    }

    /**
     * Delete all mm-relations of a parent from a relation table
     *
     * @return bool TRUE if delete was successfully
     */
    protected function deleteAllRelationsFromRelationtable(
        DomainObjectInterface $parentObject,
        string $parentPropertyName
    ): bool {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $columnMap = $dataMap->getColumnMap($parentPropertyName);
        $relationTableName = $columnMap->relationTableName;
        $relationMatchFields = [];
        if ($columnMap->parentKeyFieldName !== null) {
            $relationMatchFields[$columnMap->parentKeyFieldName] = (int)$parentObject->getUid();
        }
        $relationMatchFields = array_merge($columnMap->relationTableMatchFields, $relationMatchFields);
        $this->storageBackend->removeRow($relationTableName, $relationMatchFields);
        return true;
    }

    /**
     * Delete an mm-relation from a relation table
     */
    protected function deleteRelationFromRelationtable(
        DomainObjectInterface $relatedObject,
        DomainObjectInterface $parentObject,
        string $parentPropertyName
    ): bool {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($parentObject));
        $columnMap = $dataMap->getColumnMap($parentPropertyName);
        $relationTableName = $columnMap->relationTableName;
        $relationMatchFields = [];
        if ($columnMap->parentKeyFieldName !== null) {
            $relationMatchFields[$columnMap->parentKeyFieldName] = (int)$parentObject->getUid();
        }
        if ($columnMap->childKeyFieldName !== null) {
            $relationMatchFields[$columnMap->childKeyFieldName] = (int)$relatedObject->getUid();
        }
        $relationMatchFields = array_merge($columnMap->relationTableMatchFields, $relationMatchFields);
        $this->storageBackend->removeRow($relationTableName, $relationMatchFields);
        return true;
    }

    /**
     * Updates a given object in the storage
     */
    protected function updateObject(DomainObjectInterface $object, array $row, bool $updateModificationDate = true): void
    {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($object));
        $this->addCommonFieldsToRow($object, $row);
        if (!$updateModificationDate && $dataMap->modificationDateColumnName !== null) {
            unset($row[$dataMap->modificationDateColumnName]);
        }
        $row['uid'] = $object->getUid();
        if ($dataMap->languageIdColumnName !== null) {
            $row[$dataMap->languageIdColumnName] = (int)$this->reflectionService->getRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LANGUAGE_UID);
            if ($this->reflectionService->getRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LOCALIZED_UID) !== null) {
                $row['uid'] = $this->reflectionService->getRawEntityPropertyValue($object, AbstractDomainObject::PROPERTY_LOCALIZED_UID);
            }
        }
        $this->storageBackend->updateRow($dataMap->tableName, $row);
        $this->cacheFlushDemand = $this->cacheFlushDemand->withRecord($dataMap->tableName, (int)$row['uid']);
        $previousPageId = $this->cleanStateTracker->getOriginalEntityData($object)[AbstractDomainObject::PROPERTY_PID] ?? null;
        if (isset($row['pid']) && $previousPageId !== null && (int)$previousPageId !== (int)$row['pid']) {
            // Page TSconfig of both pages applies, and both pages get flushed
            $this->cacheFlushDemand = $this->cacheFlushDemand
                ->withRecord($dataMap->tableName, (int)$row['uid'], (int)$previousPageId)
                ->withRecord($dataMap->tableName, (int)$row['uid'], (int)$row['pid']);
        }
        $this->eventDispatcher->dispatch(new EntityUpdatedInPersistenceEvent($object));
        $this->referenceIndex->updateRefIndexTable($dataMap->tableName, (int)$row['uid']);
    }

    /**
     * Adds common database fields to a row
     */
    protected function addCommonFieldsToRow(DomainObjectInterface $object, array &$row): void
    {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($object));
        $this->addCommonDateFieldsToRow($object, $row);
        if ($dataMap->recordTypeColumnName !== null && $dataMap->recordType !== null) {
            $row[$dataMap->recordTypeColumnName] = $dataMap->recordType;
        }
        if ($this->isNew($object) && !isset($row['pid'])) {
            $row['pid'] = $this->determineStoragePageIdForNewRecord($object);
        }
    }

    /**
     * Adjusts the common date fields of the given row to the current time
     */
    protected function addCommonDateFieldsToRow(DomainObjectInterface $object, array &$row): void
    {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($object));
        if ($this->isNew($object) && $dataMap->creationDateColumnName !== null) {
            $row[$dataMap->creationDateColumnName] = $GLOBALS['EXEC_TIME'];
        }
        if ($dataMap->modificationDateColumnName !== null) {
            $row[$dataMap->modificationDateColumnName] = $GLOBALS['EXEC_TIME'];
        }
    }

    /**
     * Iterate over deleted aggregate root objects and process them
     */
    protected function processDeletedObjects(): void
    {
        foreach ($this->deletedEntities as $entity) {
            if ($this->session->hasObject($entity)) {
                $this->removeEntity($entity);
                $this->session->unregisterReconstitutedEntity($entity);
                $this->session->unregisterObject($entity);
            }
        }
        $this->deletedEntities = new ObjectStorage();
    }

    /**
     * Deletes an object
     */
    protected function removeEntity(DomainObjectInterface $object, bool $markAsDeleted = true): void
    {
        $dataMap = $this->dataMapFactory->buildDataMap(get_class($object));
        if ($markAsDeleted === true && $dataMap->deletedFlagColumnName !== null) {
            $deletedColumnName = $dataMap->deletedFlagColumnName;
            $row = [
                'uid' => $object->getUid(),
                $deletedColumnName => 1,
            ];
            $this->addCommonDateFieldsToRow($object, $row);
            $this->storageBackend->updateRow($dataMap->tableName, $row);
        } else {
            $this->storageBackend->removeRow($dataMap->tableName, ['uid' => $object->getUid()]);
        }
        $this->cacheFlushDemand = $this->cacheFlushDemand->withRecord($dataMap->tableName, (int)$object->getUid(), $object->getPid());
        $this->eventDispatcher->dispatch(new EntityRemovedFromPersistenceEvent($object));

        $this->removeRelatedObjects($object);
        $this->referenceIndex->updateRefIndexTable($dataMap->tableName, $object->getUid());
    }

    /**
     * Remove related objects
     */
    protected function removeRelatedObjects(DomainObjectInterface $object): void
    {
        $className = get_class($object);
        $dataMap = $this->dataMapFactory->buildDataMap($className);
        $classSchema = $this->reflectionService->getClassSchema($className);
        foreach ($classSchema->getDomainObjectProperties() as $property) {
            $propertyName = $property->name;
            $columnMap = $dataMap->getColumnMap($propertyName);
            if ($columnMap === null) {
                continue;
            }
            $propertyValue = $this->reflectionService->getRawEntityPropertyValue($object, $propertyName);
            if ($property->cascade === 'remove') {
                if ($columnMap->typeOfRelation === Relation::HAS_MANY) {
                    foreach ($propertyValue as $containedObject) {
                        $this->removeEntity($containedObject);
                    }
                } elseif ($propertyValue instanceof DomainObjectInterface) {
                    $this->removeEntity($propertyValue);
                }
            } elseif ($dataMap->deletedFlagColumnName === null
                && $columnMap->typeOfRelation === Relation::HAS_AND_BELONGS_TO_MANY
            ) {
                $this->deleteAllRelationsFromRelationtable($object, $propertyName);
            }
        }
    }

    /**
     * Determine the storage page ID for a given NEW record
     *
     * This does the following:
     * - If the domain object has an accessible property 'pid' (i.e. through a getPid() method), that is used to store the record.
     * - If there is a TypoScript configuration "classes.CLASSNAME.newRecordStoragePid", that is used to store new records.
     * - If there is no such TypoScript configuration, it uses the first value of The "storagePid" taken for reading records.
     *
     * @return int the storage Page ID where the object should be stored
     */
    protected function determineStoragePageIdForNewRecord(?DomainObjectInterface $object = null): int
    {
        $frameworkConfiguration = [];
        try {
            $frameworkConfiguration = $this->configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK);
        } catch (NoServerRequestGivenException) {
            // Fallback to empty array if ConfigurationManager has not been initialized with a Request.
            // This implies storagePid 0. This is a measure to specifically allow running the extbase
            // persistence layer without a Request, which may be useful in some CLI scenarios (and can
            // be convenient in tests) when no other code branches of extbase that have a hard dependency
            // to the Request (e.g. controllers / view) are used.
        }

        if ($object !== null) {
            if (ObjectAccess::isPropertyGettable($object, AbstractDomainObject::PROPERTY_PID)) {
                $pid = ObjectAccess::getProperty($object, AbstractDomainObject::PROPERTY_PID);
                if (isset($pid)) {
                    return (int)$pid;
                }
            }
            $className = get_class($object);
            if (isset($frameworkConfiguration['persistence']['classes'][$className]) && !empty($frameworkConfiguration['persistence']['classes'][$className]['newRecordStoragePid'])) {
                return (int)$frameworkConfiguration['persistence']['classes'][$className]['newRecordStoragePid'];
            }
        }
        $storagePidList = GeneralUtility::intExplode(',', (string)($frameworkConfiguration['persistence']['storagePid'] ?? '0'));
        return $storagePidList[0];
    }

    /**
     * Returns a plain value, i.e. objects are flattened out if possible.
     * Checks explicitly for null values as DataMapper's getPlainValue would convert this to 'NULL'.
     * For null values, the expected DB null value will be considered.
     *
     * @param mixed $input The value that will be converted
     * @param ColumnMap|null $columnMap Optional column map for retrieving the date storage format
     * @param Property|null $property The current property
     * @return int|string|null
     */
    protected function getPlainValue(mixed $input, ?ColumnMap $columnMap = null, ?Property $property = null)
    {
        if ($input !== null) {
            return GeneralUtility::makeInstance(DataMapper::class)->getPlainValue($input, $columnMap);
        }

        if ($columnMap?->type === TableColumnType::DATETIME) {
            return QueryHelper::transformDateTimeToDatabaseValue(
                null,
                $columnMap->isNullable,
                $columnMap->dateTimeFormat ?? 'datetime',
                $columnMap->dateTimeStorageFormat
            );
        }

        if ($property === null) {
            return null;
        }

        $className = $property->getPrimaryType()?->getClassName();

        if ($className === null) {
            return null;
        }

        // Nullable domain model property
        if (is_subclass_of($className, DomainObjectInterface::class)) {
            return 0;
        }
        return null;
    }

    private function isNew(DomainObjectInterface $object): bool
    {
        return $object->getUid() === null;
    }
}
