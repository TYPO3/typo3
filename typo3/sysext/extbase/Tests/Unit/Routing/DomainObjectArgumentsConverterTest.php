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

namespace TYPO3\CMS\Extbase\Tests\Unit\Routing;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Extbase\Mvc\Exception\InvalidArgumentValueException;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Routing\DomainObjectArgumentsConverter;
use TYPO3\CMS\Extbase\Tests\Fixture\EntityFixture;
use TYPO3\CMS\Extbase\Tests\Fixture\StringBackedEnum;
use TYPO3\CMS\Extbase\Tests\Fixture\ValueObjectFixture;
use TYPO3\CMS\Extbase\Tests\Unit\Reflection\Fixture\ScopeValueObjectFixture;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DomainObjectArgumentsConverterTest extends UnitTestCase
{
    /**
     * Entities with an identity are replaced by their uid, on every nesting level.
     */
    #[Test]
    public function entitiesAreConvertedToTheirUid(): void
    {
        // Given
        $entity1 = new EntityFixture();
        $entity1->uid = 123;
        $entity2 = new EntityFixture();
        $entity2->uid = 321;
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertDomainObjectsToIdentityArrays([
            'foo' => ['bar' => 'baz'],
            'entity1' => $entity1,
            'second' => ['entity2' => $entity2],
        ]);

        // Then
        self::assertSame(
            ['foo' => ['bar' => 'baz'], 'entity1' => 123, 'second' => ['entity2' => 321]],
            $result
        );
    }

    /**
     * An object storage is turned into a list of the uids of its entities.
     */
    #[Test]
    public function objectStorageOfEntitiesIsConvertedToListOfUids(): void
    {
        // Given
        $entity = new EntityFixture();
        $entity->uid = 123;
        $objectStorage = new ObjectStorage();
        $objectStorage->attach($entity);
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertDomainObjectsToIdentityArrays(['foo' => ['bar' => 'baz'], 'objectStorage' => $objectStorage]);

        // Then
        self::assertSame(['foo' => ['bar' => 'baz'], 'objectStorage' => [123]], $result);
    }

    /**
     * Backed enums become their backing value, so that they can be used as URI argument.
     */
    #[Test]
    public function enumsAreConvertedToTheirValue(): void
    {
        // Given
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertDomainObjectsToIdentityArrays(['prefix' => ['enum' => StringBackedEnum::FirstCase]]);

        // Then
        self::assertSame(['prefix' => ['enum' => 'first']], $result);
    }

    /**
     * Stringable objects become their string representation.
     */
    #[Test]
    public function stringableObjectsAreConvertedToString(): void
    {
        // Given
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'string-from-stringable';
            }
        };
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertDomainObjectsToIdentityArrays(['prefix' => ['stringable' => $stringable]]);

        // Then
        self::assertSame(['prefix' => ['stringable' => 'string-from-stringable']], $result);
    }

    /**
     * A value object without identity is converted into an array of its properties.
     */
    #[Test]
    public function valueObjectWithoutIdentityIsConvertedToArrayOfProperties(): void
    {
        // Given
        $valueObject = new ValueObjectFixture();
        $valueObject->name = 'foo';
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertDomainObjectsToIdentityArrays(['object' => $valueObject]);

        // Then
        self::assertSame(
            ['object' => ['name' => 'foo', 'object' => null, 'uid' => null, 'pid' => null]],
            $result
        );
    }

    /**
     * An entity without identity can be serialized neither as uid nor as value object.
     */
    #[Test]
    public function entityWithoutIdentityThrowsException(): void
    {
        // Given
        $entity = new EntityFixture();
        $entity->name = 'foo';
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // Then
        $this->expectException(InvalidArgumentValueException::class);
        $this->expectExceptionCode(1260881688);

        // When
        $subject->convertDomainObjectsToIdentityArrays(['object' => $entity]);
    }

    /**
     * Properties of all visibilities of the concrete class are read, private properties of parent
     * classes, uninitialized and virtual properties are skipped, hooked properties yield the raw value.
     */
    #[Test]
    public function valueObjectConversionReadsPropertiesOfConcreteClassButNoPrivateParentProperties(): void
    {
        // Given
        $valueObject = new ScopeValueObjectFixture();
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertTransientObjectToArray($valueObject);

        // Then
        self::assertSame(
            [
                'ownPublic' => 'ownPublic',
                'ownProtected' => 'ownProtected',
                'ownPrivate' => 'ownPrivate',
                'hooked' => 'raw',
                'parentPublic' => 'parentPublic',
                'parentProtected' => 'parentProtected',
                'uid' => null,
                'pid' => null,
            ],
            $result
        );
    }

    /**
     * An object storage property of a value object is converted into a list of arrays.
     */
    #[Test]
    public function valueObjectWithObjectStorageIsConvertedToArrayOfProperties(): void
    {
        // Given
        $inner = new ValueObjectFixture();
        $inner->name = 'bar';
        $objectStorage = new ObjectStorage();
        $objectStorage->attach($inner);
        $valueObject = new ValueObjectFixture();
        $valueObject->name = 'foo';
        $valueObject->object = $objectStorage;
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertTransientObjectToArray($valueObject);

        // Then
        self::assertSame(
            [
                'name' => 'foo',
                'object' => [['name' => 'bar', 'object' => null, 'uid' => null, 'pid' => null]],
                'uid' => null,
                'pid' => null,
            ],
            $result
        );
    }

    /**
     * Nested value objects are converted recursively, nested objects with identity become their uid.
     */
    #[Test]
    public function nestedValueObjectsAreConvertedRecursively(): void
    {
        // Given
        $innermost = new ValueObjectFixture();
        $innermost->name = 'foo';
        $innermost->uid = 99;
        $inner = new ValueObjectFixture();
        $inner->object = $innermost;
        $valueObject = new ValueObjectFixture();
        $valueObject->object = $inner;
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $result = $subject->convertTransientObjectToArray($valueObject);

        // Then
        self::assertSame(
            [
                'name' => '',
                'object' => ['name' => '', 'object' => 99, 'uid' => null, 'pid' => null],
                'uid' => null,
                'pid' => null,
            ],
            $result
        );
    }

    /**
     * Iterators are turned into arrays, using toArray() where the iterator provides it.
     */
    #[Test]
    public function iteratorsAreConvertedToArray(): void
    {
        // Given
        $entity = new EntityFixture();
        $objectStorage = new ObjectStorage();
        $objectStorage->attach($entity);
        $splObjectStorage = new \SplObjectStorage();
        $splObjectStorage->offsetSet($entity);
        $subject = new DomainObjectArgumentsConverter(new ReflectionService(new NullFrontend('extbase'), 'converter-test'));

        // When
        $fromObjectStorage = $subject->convertIteratorToArray($objectStorage);
        $fromSplObjectStorage = $subject->convertIteratorToArray($splObjectStorage);
        $fromArrayIterator = $subject->convertIteratorToArray(new \ArrayIterator(['a' => 1]));

        // Then
        self::assertSame([$entity], $fromObjectStorage);
        self::assertSame([$entity], $fromSplObjectStorage);
        self::assertSame(['a' => 1], $fromArrayIterator);
    }
}
