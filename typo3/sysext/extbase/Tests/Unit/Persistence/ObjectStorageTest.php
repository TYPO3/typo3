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

namespace TYPO3\CMS\Extbase\Tests\Unit\Persistence;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\Entity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ObjectStorageTest extends UnitTestCase
{
    #[Test]
    public function currentForEmptyStorageReturnsNull(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        $result = $objectStorage->current();

        self::assertNull($result);
    }

    #[Test]
    public function countForEmptyStorageIsZero(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        self::assertCount(0, $objectStorage);
    }

    #[Test]
    public function getInfoForEmptyStorageReturnsNull(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        $result = $objectStorage->getInfo();

        self::assertNull($result);
    }

    #[Test]
    public function keyReturnsAStringForTheCurrentIteratorPosition(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        $objectStorage->rewind();

        self::assertIsString($objectStorage->key());
    }

    #[Test]
    public function keyIsUniqueForEveryAttachedObject(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        $objectStorage->attach(new Entity());
        $objectStorage->attach(new Entity());

        $keys = [];
        foreach ($objectStorage as $_) {
            $keys[] = $objectStorage->key();
        }

        self::assertCount(3, $keys);
        self::assertSame($keys, array_unique($keys));
    }

    #[Test]
    public function attachKeepsEqualButNotIdenticalObjectsApart(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $first = new Entity();
        $second = new Entity();
        // both objects are equal, but not identical
        self::assertEquals($first, $second);
        self::assertNotSame($first, $second);

        $objectStorage->attach($first, 'first');
        $objectStorage->attach($second, 'second');

        self::assertCount(2, $objectStorage);
        self::assertSame('first', $objectStorage[$first]);
        self::assertSame('second', $objectStorage[$second]);
        $objectStorage->detach($first);
        self::assertCount(1, $objectStorage);
        self::assertFalse($objectStorage->contains($first));
        self::assertTrue($objectStorage->contains($second));
    }

    #[Test]
    public function attachWithInformationMakesAttachedInformationAvailableUsingTheObjectAsKey(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $information = 'foo';

        $objectStorage->attach($object, $information);

        self::assertSame($information, $objectStorage[$object]);
    }

    #[Test]
    public function attachForEmptyStorageIncreasesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        self::assertCount(0, $objectStorage);

        $objectStorage->attach(new Entity());

        self::assertCount(1, $objectStorage);
    }

    #[Test]
    public function attachForNonEmptyStorageIncreasesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        self::assertCount(1, $objectStorage);

        $objectStorage->attach(new Entity());

        self::assertCount(2, $objectStorage);
    }

    #[Test]
    public function attachingAnObjectUsingArrayAssignmentWithInformationIncreasesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        self::assertCount(1, $objectStorage);

        $objectStorage[new Entity()] = 'bar';

        self::assertCount(2, $objectStorage);
    }

    #[Test]
    public function detachForAttachedObjectReducesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());

        $object = new Entity();
        $objectStorage->attach($object);
        self::assertCount(2, $objectStorage);

        $objectStorage->detach($object);

        self::assertCount(1, $objectStorage);
    }

    #[Test]
    public function offsetSetIncreasesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        self::assertCount(1, $objectStorage);

        $objectStorage->offsetSet(new Entity(), 'foo');

        self::assertCount(2, $objectStorage);
    }

    #[Test]
    public function offsetUnsetWithObjectReducesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        $object = new Entity();
        $objectStorage->attach($object);
        self::assertCount(2, $objectStorage);

        $objectStorage->offsetUnset($object);

        self::assertCount(1, $objectStorage);
    }

    #[Test]
    public function offsetUnsetWithIntegerKeyReducesCountByOne(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity());
        $object = new Entity();
        $objectStorage->attach($object);
        self::assertCount(2, $objectStorage);

        $objectStorage->offsetUnset(0);

        self::assertCount(1, $objectStorage);
    }

    #[Test]
    public function offsetGetForNoneExistingIntegerEntryReturnsNull(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        self::assertNull($objectStorage->offsetGet(1));
    }

    #[Test]
    public function offsetGetForNoneExistingObjectEntryReturnsNull(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();

        self::assertNull($objectStorage->offsetGet($object));
    }

    #[Test]
    public function offsetGetForObjectAttachedWithoutWithoutInformationReturnsNull(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object);

        self::assertNull($objectStorage->offsetGet($object));
    }

    #[Test]
    public function offsetGetForObjectWithInformationAttachedUsingArrayAssignmentReturnsTheAssociatedInformation(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $information = 'foo';
        $objectStorage[$object1] = $information;

        self::assertSame($information, $objectStorage->offsetGet($object1));
    }

    #[Test]
    public function offsetGetForObjectWithInformationAttachedUsingAttachReturnsTheAssociatedInformation(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $information = 'foo';
        $objectStorage->attach($object1, $information);

        self::assertSame($information, $objectStorage->offsetGet($object1));
    }

    #[Test]
    public function offsetGetWithIntegerKeyReturnsTheAssociatedObject(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object);

        self::assertSame($object, $objectStorage->offsetGet(0));
    }

    #[Test]
    public function offsetExistsWithObjectAddedToStorageReturnsTrue(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object);

        self::assertTrue($objectStorage->offsetExists($object));
    }

    #[Test]
    public function offsetExistsWithObjectNotAddedToStorageReturnsFalse(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        self::assertFalse($objectStorage->offsetExists(new Entity()));
    }

    #[Test]
    public function offsetExistsWithIntegerKeyInStorageReturnsTrue(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object);

        self::assertTrue($objectStorage->offsetExists(0));
    }

    #[Test]
    public function offsetExistsWithIntegerKeyNotInStorageReturnsFalse(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        self::assertFalse($objectStorage->offsetExists(0));
    }

    #[Test]
    public function offsetExistsWithNumericStringKeyNotInStorageReturnsFalse(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();

        self::assertFalse($objectStorage->offsetExists('0'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function informationDataProvider(): array
    {
        return [
            'integer' => [42],
            'string' => ['foo'],
            'array of strings' => [['bar', 'baz']],
        ];
    }

    #[DataProvider('informationDataProvider')]
    #[Test]
    public function getInfoReturnsTheInformationAssociatedWithTheCurrentIteratorEntry(mixed $information): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object, $information);
        $objectStorage->rewind();

        self::assertSame($information, $objectStorage->getInfo());
    }

    #[DataProvider('informationDataProvider')]
    #[Test]
    public function setInfoSetsTheInformationAssociatedWithTheCurrentIteratorEntry(mixed $information): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object);

        $objectStorage->setInfo($information);

        self::assertSame($information, $objectStorage[$object]);
    }

    #[DataProvider('informationDataProvider')]
    #[Test]
    public function setInfoOverwritesTheInformationAssociatedWithTheCurrentIteratorEntry(mixed $information): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();
        $objectStorage->attach($object, 'bar');

        $objectStorage->setInfo($information);

        self::assertSame($information, $objectStorage[$object]);
    }

    #[Test]
    public function removeAllRemovesObjectsContainedInAnotherStorageFromTheCurrentStorage(): void
    {
        $object1 = new Entity();
        /** @var ObjectStorage<Entity> $otherObjectStorage */
        $otherObjectStorage = new ObjectStorage();
        $otherObjectStorage->attach($object1);
        /** @var ObjectStorage<Entity> $objectStorageToRemoveFrom */
        $objectStorageToRemoveFrom = new ObjectStorage();
        $objectStorageToRemoveFrom->attach($object1);
        self::assertCount(1, $objectStorageToRemoveFrom);

        $objectStorageToRemoveFrom->removeAll($otherObjectStorage);

        self::assertCount(0, $objectStorageToRemoveFrom);
    }

    #[Test]
    public function removeAllRemovesRemovesObjectWithDifferentInformationFromTheCurrentStorage(): void
    {
        $object1 = new Entity();
        /** @var ObjectStorage<Entity> $otherObjectStorage */
        $otherObjectStorage = new ObjectStorage();
        $otherObjectStorage->attach($object1, 'foo');
        /** @var ObjectStorage<Entity> $objectStorageToRemoveFrom */
        $objectStorageToRemoveFrom = new ObjectStorage();
        $objectStorageToRemoveFrom->attach($object1, 'bar');
        self::assertCount(1, $objectStorageToRemoveFrom);

        $objectStorageToRemoveFrom->removeAll($otherObjectStorage);

        self::assertCount(0, $objectStorageToRemoveFrom);
    }

    #[Test]
    public function removeAllKeepsObjectsNotContainedInTheOtherStorage(): void
    {
        $object1 = new Entity();
        /** @var ObjectStorage<Entity> $otherObjectStorage */
        $otherObjectStorage = new ObjectStorage();
        $otherObjectStorage->attach($object1);
        /** @var ObjectStorage<Entity> $objectStorageToRemoveFrom */
        $objectStorageToRemoveFrom = new ObjectStorage();
        $objectStorageToRemoveFrom->attach($object1);
        $objectStorageToRemoveFrom->attach(new Entity());
        self::assertCount(2, $objectStorageToRemoveFrom);

        $objectStorageToRemoveFrom->removeAll($otherObjectStorage);

        self::assertCount(1, $objectStorageToRemoveFrom);
    }

    #[Test]
    public function removeAlIgnoresAdditionsObjectsContainedInOtherStorage(): void
    {
        $object1 = new Entity();
        /** @var ObjectStorage<Entity> $otherObjectStorage */
        $otherObjectStorage = new ObjectStorage();
        $otherObjectStorage->attach($object1);
        /** @var ObjectStorage<Entity> $objectStorageToRemoveFrom */
        $objectStorageToRemoveFrom = new ObjectStorage();
        $objectStorageToRemoveFrom->attach($object1);
        $objectStorageToRemoveFrom->attach(new Entity());
        self::assertCount(2, $objectStorageToRemoveFrom);

        $objectStorageToRemoveFrom->removeAll($otherObjectStorage);

        self::assertCount(1, $objectStorageToRemoveFrom);
    }

    /**
     * @return array<string, array{0: positive-int}>
     */
    public static function numberOfObjectsDataProvider(): array
    {
        return [
            'two objects' => [2],
            'three objects' => [3],
            'ten objects' => [10],
        ];
    }

    #[DataProvider('numberOfObjectsDataProvider')]
    #[Test]
    public function removeAllRemovesAllObjectsWhenGivenTheStorageItself(int $numberOfObjects): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objects = [];
        for ($i = 0; $i < $numberOfObjects; $i++) {
            $objects[$i] = new Entity();
            $objectStorage->attach($objects[$i]);
        }
        self::assertCount($numberOfObjects, $objectStorage);

        $objectStorage->removeAll($objectStorage);

        self::assertCount(0, $objectStorage);
        foreach ($objects as $object) {
            self::assertFalse($objectStorage->contains($object));
        }
    }

    #[Test]
    public function addAllAddsAllObjectsFromAnotherStorage(): void
    {
        $object = new Entity();
        /** @var ObjectStorage<Entity> $storageToAddFrom */
        $storageToAddFrom = new ObjectStorage();
        $storageToAddFrom->attach($object, 'foo');
        /** @var ObjectStorage<Entity> $storageToAddTo */
        $storageToAddTo = new ObjectStorage();
        self::assertFalse($storageToAddTo->contains($object));

        $storageToAddTo->addAll($storageToAddFrom);

        self::assertTrue($storageToAddTo->contains($object));
    }

    #[Test]
    public function addAllAlsoAddsInformationOfTheAddedObjects(): void
    {
        $object = new Entity();
        /** @var ObjectStorage<Entity> $storageToAddFrom */
        $storageToAddFrom = new ObjectStorage();
        $information = 'foo';
        $storageToAddFrom->attach($object, $information);
        /** @var ObjectStorage<Entity> $storageToAddTo */
        $storageToAddTo = new ObjectStorage();
        self::assertFalse($storageToAddTo->offsetExists($object));

        $storageToAddTo->addAll($storageToAddFrom);

        self::assertSame($information, $storageToAddTo[$object]);
    }

    #[Test]
    public function toArrayReturnsObjectsInStorageUsingIntegerKeys(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $objectStorage->attach($object1, 'foo');
        $object2 = new Entity();
        $objectStorage->attach($object2, 'bar');

        self::assertSame([0 => $object1, 1 => $object2], $objectStorage->toArray());
    }

    #[Test]
    public function getArrayReturnsObjectsInStorageUsingIntegerKeys(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $objectStorage->attach($object1, 'foo');
        $object2 = new Entity();
        $objectStorage->attach($object2, 'bar');

        self::assertSame([0 => $object1, 1 => $object2], $objectStorage->getArray());
    }

    #[Test]
    public function relationsAreNotDirtyOnAttaching(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object = new Entity();

        $objectStorage->attach($object);

        self::assertFalse($objectStorage->isRelationDirty($object));
    }

    #[Test]
    public function relationsAreNotDirtyOnAttachingAndRemoving(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();

        $objectStorage->attach($object1);
        $objectStorage->detach($object1);

        self::assertFalse($objectStorage->isRelationDirty($object1));
    }

    #[Test]
    public function relationsAreNotDirtyOnReAddingAtSamePosition(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $object2 = new Entity();
        $objectStorage->attach($object1);
        $objectStorage->attach($object2);

        $clonedStorage = clone $objectStorage;
        $objectStorage->removeAll($clonedStorage);
        $objectStorage->attach($object1);
        $objectStorage->attach($object2);

        self::assertFalse($objectStorage->isRelationDirty($object1));
        self::assertFalse($objectStorage->isRelationDirty($object2));
    }

    #[Test]
    public function relationsAreDirtyOnReAddingAtOtherPosition(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $object2 = new Entity();
        $objectStorage->attach($object1);
        $objectStorage->attach($object2);

        $clonedStorage = clone $objectStorage;
        $objectStorage->removeAll($clonedStorage);
        $objectStorage->attach($object2);
        $objectStorage->attach($object1);

        self::assertTrue($objectStorage->isRelationDirty($object1));
        self::assertTrue($objectStorage->isRelationDirty($object2));
    }

    #[Test]
    public function serializationPreservesObjectAccessAndPositions(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $objectStorage->attach(new Entity(), 'first');
        $objectStorage->attach(new Entity(), 'second');

        /* @phpstan-ignore unserialize.allowedClasses.insecure (Serialization within testing context does no harm) */
        $restoredStorage = unserialize(serialize($objectStorage), ['allowed_classes' => true]);
        [$first, $second] = $restoredStorage->toArray();

        self::assertTrue($restoredStorage->contains($first));
        self::assertSame('first', $restoredStorage[$first]);
        self::assertSame('second', $restoredStorage[$second]);
        self::assertSame(1, $restoredStorage->getPosition($first));
        self::assertSame(2, $restoredStorage->getPosition($second));
        self::assertSame($second, $restoredStorage[1]);
        $restoredStorage->detach($first);
        self::assertFalse($restoredStorage->contains($first));
        self::assertSame([$second], $restoredStorage->toArray());
    }

    #[Test]
    public function relationRemainsDirtyAfterSerialization(): void
    {
        /** @var ObjectStorage<Entity> $objectStorage */
        $objectStorage = new ObjectStorage();
        $object1 = new Entity();
        $objectStorage->attach($object1);
        $objectStorage->attach(new Entity());
        $objectStorage->detach($object1);
        $objectStorage->attach($object1);
        self::assertTrue($objectStorage->isRelationDirty($object1));

        /* @phpstan-ignore unserialize.allowedClasses.insecure (Serialization within testing context does no harm) */
        $unserializedObjectStorage = unserialize(serialize($objectStorage), ['allowed_classes' => true]);
        $unserializedObject = $unserializedObjectStorage->toArray()[1];

        self::assertTrue($unserializedObjectStorage->isRelationDirty($unserializedObject), 'Relation should remain dirty after serialization');
    }
}
