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

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject;
use TYPO3\CMS\Extbase\Persistence\Exception\UnknownObjectException;
use TYPO3\CMS\Extbase\Persistence\Exception\UnmanagedObjectException;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;

/**
 * The Extbase Persistence Manager
 */
#[Autoconfigure(public: true)]
class PersistenceManager implements PersistenceManagerInterface
{
    protected array $newObjects = [];
    protected ObjectStorage $changedObjects;
    protected ObjectStorage $addedObjects;
    protected ObjectStorage $removedObjects;
    protected QueryFactoryInterface $queryFactory;
    protected BackendInterface $backend;
    protected Session $persistenceSession;

    /**
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function __construct(
        QueryFactoryInterface $queryFactory,
        BackendInterface $backend,
        Session $persistenceSession,
        protected readonly CleanStateTracker $cleanStateTracker
    ) {
        $this->queryFactory = $queryFactory;
        $this->backend = $backend;
        $this->persistenceSession = $persistenceSession;

        $this->addedObjects = new ObjectStorage();
        $this->removedObjects = new ObjectStorage();
        $this->changedObjects = new ObjectStorage();
    }

    /**
     * Registers a repository
     *
     * @param class-string $className The class name of the repository to be registered
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function registerRepositoryClassName(string $className): void {}

    /**
     * Returns the number of records matching the query.
     */
    public function getObjectCountByQuery(QueryInterface $query): int
    {
        return $this->backend->getObjectCountByQuery($query);
    }

    /**
     * Returns the object data matching the `$query`.
     * @return list<array<string,mixed>>
     */
    public function getObjectDataByQuery(QueryInterface $query): array
    {
        return $this->backend->getObjectDataByQuery($query);
    }

    /**
     * Returns the (internal) identifier for the object, if it is known to the
     * backend. Otherwise, `null` is returned.
     *
     * Note: this returns an identifier even if the object has not been
     * persisted in case of AOP-managed entities. Use `isNewObject()` if you need
     * to distinguish those cases.
     */
    public function getIdentifierByObject(object $object): ?string
    {
        return $this->backend->getIdentifierByObject($object);
    }

    /**
     * Returns the object with the (internal) identifier if it is known to the
     * backend. Otherwise, `null` is returned.
     */
    public function getObjectByIdentifier(string|int $identifier, ?string $objectType = null, bool $useLazyLoading = false): ?object
    {
        if (isset($this->newObjects[$identifier])) {
            return $this->newObjects[$identifier];
        }
        // Delegate to backend which handles language-aware session lookup
        return $this->backend->getObjectByIdentifier((string)$identifier, $objectType);
    }

    /**
     * Commits new objects and changes to objects in the current persistence
     * session into the backend.
     */
    public function persistAll(): void
    {
        // hand in only aggregate roots, leaving handling of subobjects to
        // the underlying storage layer
        // reconstituted entities must be fetched from the session and checked
        // for changes by the underlying backend as well!
        $this->backend->setAggregateRootObjects($this->addedObjects);
        $this->backend->setChangedEntities($this->changedObjects);
        $this->backend->setDeletedEntities($this->removedObjects);
        $this->backend->commit();

        $this->addedObjects = new ObjectStorage();
        $this->removedObjects = new ObjectStorage();
        $this->changedObjects = new ObjectStorage();
    }

    /**
     * Return a query object for the given type.
     *
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     *
     * @template T of object
     * @param class-string<T> $type
     * @return QueryInterface<T>
     */
    public function createQueryForType(string $type): QueryInterface
    {
        return $this->queryFactory->create($type);
    }

    /**
     * Adds an object to the persistence.
     *
     * @throws UnmanagedObjectException
     */
    public function add(object $object): void
    {
        $this->assertObjectIsNotUnmanaged($object);
        $this->addedObjects->attach($object);
        $this->removedObjects->detach($object);
    }

    /**
     * Removes an object to the persistence.
     */
    public function remove(object $object): void
    {
        if ($this->addedObjects->contains($object)) {
            $this->addedObjects->detach($object);
        } else {
            $this->removedObjects->attach($object);
        }
    }

    /**
     * Update an object in the persistence.
     *
     * @throws UnknownObjectException
     * @throws UnmanagedObjectException
     */
    public function update(object $object): void
    {
        $this->assertObjectIsNotUnmanaged($object);
        if ($this->isNewObject($object)) {
            throw new UnknownObjectException('The object of type "' . get_class($object) . '" given to update must be persisted already, but is new.', 1249479819);
        }
        $this->changedObjects->attach($object);
    }

    /**
     * An object with a uid that was neither loaded nor inserted by the persistence layer, for example an
     * unserialized or cloned entity, would be written without knowing what has changed.
     */
    private function assertObjectIsNotUnmanaged(object $object): void
    {
        $isPersisted = $object instanceof AbstractDomainObject && $object->getUid() !== null;
        $isUnmanaged = $isPersisted && !$this->cleanStateTracker->contains($object);
        if ($isUnmanaged) {
            throw new UnmanagedObjectException(
                sprintf('The object of type "%s" with uid %d is not managed by the persistence layer, for example because it was unserialized or cloned. Fetch it from the repository (or let the property mapper convert its identity) and apply the changes before adding or updating it.', $object::class, $object->getUid()),
                1792353210
            );
        }
    }

    /**
     * Initializes the persistence manager, called by Extbase.
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function initializeObject(): void
    {
        $this->backend->setPersistenceManager($this);
    }

    /**
     * Clears the in-memory state of the persistence.
     *
     * Managed instances become detached, any fetches will
     * return data directly from the persistence "backend".
     *
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function clearState(): void
    {
        $this->newObjects = [];
        $this->addedObjects = new ObjectStorage();
        $this->removedObjects = new ObjectStorage();
        $this->changedObjects = new ObjectStorage();
        $this->persistenceSession->destroy();
    }

    /**
     * Checks if the given object has ever been persisted.
     *
     * @param object $object The object to check
     * @return bool TRUE if the object is new, FALSE if the object exists in the persistence session
     */
    public function isNewObject(object $object): bool
    {
        return $this->persistenceSession->hasObject($object) === false;
    }

    /**
     * Registers an object which has been created or cloned during this request.
     *
     * A "new" object does not necessarily
     * have to be known by any repository or be persisted in the end.
     *
     * Objects registered with this method must be known to the getObjectByIdentifier()
     * method.
     *
     * @param object $object The new object to register
     *
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function registerNewObject(object $object): void
    {
        $identifier = $this->getIdentifierByObject($object);
        $this->newObjects[$identifier] = $object;
    }

    /**
     * Tear down the persistence
     *
     * This method is called in functional tests to reset the storage between tests.
     * The implementation is optional and depends on the underlying persistence backend.
     *
     * @internal only to be used within Extbase, not part of TYPO3 Core API.
     */
    public function tearDown(): void
    {
        if (method_exists($this->backend, 'tearDown')) {
            $this->backend->tearDown();
        }
    }
}
