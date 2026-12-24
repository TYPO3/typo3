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

namespace TYPO3\CMS\Extbase\Tests\Functional\Persistence\Generic\Mapper;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Exception\InvalidClassException;
use TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnsupportedRelationException;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\Exception\UnknownPropertyTypeException;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Tests\Functional\Persistence\Generic\Mapper\Fixtures\HydrationFixtureEntity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Domain\Model\Blog;
use TYPO3Tests\BlogExample\Domain\Model\Comment;
use TYPO3Tests\BlogExample\Domain\Model\CustomDate;
use TYPO3Tests\BlogExample\Domain\Model\DateExample;
use TYPO3Tests\BlogExample\Domain\Model\DateTimeImmutableExample;
use TYPO3Tests\BlogExample\Domain\Model\Post;
use TYPO3Tests\BlogExample\Domain\Model\RestrictedComment;
use TYPO3Tests\BlogExample\Domain\Model\SplObjectStorageBlog;
use TYPO3Tests\BlogExample\Domain\Repository\RestrictedCommentRepository;
use TYPO3Tests\TestDataMapper\Domain\Model\ConstructorPromotionExample;
use TYPO3Tests\TestDataMapper\Domain\Model\CustomDateTime;
use TYPO3Tests\TestDataMapper\Domain\Model\Enum\IntegerBackedEnum;
use TYPO3Tests\TestDataMapper\Domain\Model\Enum\StringBackedEnum;
use TYPO3Tests\TestDataMapper\Domain\Model\Example;
use TYPO3Tests\TestDataMapper\Domain\Model\SystemCapabilities;
use TYPO3Tests\TestDataMapper\Domain\Model\TraversableDomainObjectExample;

final class DataMapperTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/test_data_mapper',
    ];

    protected ReflectionService $reflectionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reflectionService = $this->get(ReflectionService::class);

        $GLOBALS['BE_USER'] = new BackendUserAuthentication();

        $request = new ServerRequest()->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);
    }

    #[Test]
    public function dateValuesAreStoredInUtcInIntegerDatabaseFields(): void
    {
        $example = new DateExample();
        $date = new \DateTime('2016-03-06T12:40:00+01:00');
        $example->setDatetimeInt($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($example);
        $persistenceManager->clearState();

        /** @var DateExample $example */
        $example = $persistenceManager->getObjectByIdentifier($uid, DateExample::class);

        self::assertEquals($example->getDatetimeInt()->getTimestamp(), $date->getTimestamp());
    }

    #[Test]
    public function dateValuesAreStoredInUtcInTextDatabaseFields(): void
    {
        $example = new DateExample();
        $date = new \DateTime('2016-03-06T12:40:00+01:00');
        $example->setDatetimeText($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($example);
        $persistenceManager->clearState();

        /** @var DateExample $example */
        $example = $persistenceManager->getObjectByIdentifier($uid, DateExample::class);

        self::assertEquals($example->getDatetimeText()->getTimestamp(), $date->getTimestamp());
    }

    #[Test]
    public function dateValuesAreStoredInLocalTimeInDatetimeDatabaseFields(): void
    {
        $example = new DateExample();
        $date = new \DateTime('2016-03-06T12:40:00');
        $example->setDatetimeDatetime($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($example);
        $persistenceManager->clearState();

        /** @var DateExample $example */
        $example = $persistenceManager->getObjectByIdentifier($uid, DateExample::class);

        self::assertEquals($example->getDatetimeDatetime()->getTimestamp(), $date->getTimestamp());
    }

    #[Test]
    public function dateValuesAreStoredInLocalTimeFromCustomDateTimeObject(): void
    {
        $example = new DateExample();
        $date = new CustomDate('2016-03-06T00:00:00+01:00');
        $example->setCustomDate($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($example);
        $persistenceManager->clearState();

        /** @var DateExample $example */
        $example = $persistenceManager->getObjectByIdentifier($uid, DateExample::class);

        self::assertEquals($example->getCustomDate()->format('Y-m-d'), $date->format('Y-m-d'));
    }

    #[Test]
    public function dateTimeImmutableIntIsHandledAsDateTime(): void
    {
        $subject = new DateTimeImmutableExample();
        $date = new \DateTimeImmutable('2018-07-24T20:40:00');
        $subject->setDatetimeImmutableInt($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($subject);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($subject);
        $persistenceManager->clearState();

        /** @var DateTimeImmutableExample $subject */
        $subject = $persistenceManager->getObjectByIdentifier($uid, DateTimeImmutableExample::class);

        self::assertEquals($date, $subject->getDatetimeImmutableInt());
    }

    #[Test]
    public function dateTimeImmutableTextIsHandledAsDateTime(): void
    {
        $subject = new DateTimeImmutableExample();
        $date = new \DateTimeImmutable('2018-07-24T20:40:00');
        $subject->setDatetimeImmutableText($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($subject);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($subject);
        $persistenceManager->clearState();

        /** @var DateTimeImmutableExample $subject */
        $subject = $persistenceManager->getObjectByIdentifier($uid, DateTimeImmutableExample::class);

        self::assertEquals($date, $subject->getDatetimeImmutableText());
    }

    #[Test]
    public function dateTimeImmutableDateTimeIsHandledAsDateTime(): void
    {
        $subject = new DateTimeImmutableExample();
        $date = new \DateTimeImmutable('2018-07-24T20:40:00');
        $subject->setDatetimeImmutableDatetime($date);

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($subject);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($subject);
        $persistenceManager->clearState();

        /** @var DateTimeImmutableExample $subject */
        $subject = $persistenceManager->getObjectByIdentifier($uid, DateTimeImmutableExample::class);

        self::assertSame($date->getTimestamp(), $subject->getDatetimeImmutableDatetime()->getTimestamp());
    }

    #[Test]
    public function mapMapsArrayToObject(): void
    {
        $rows = [['uid' => 1234]];
        $dataMapper = $this->get(DataMapper::class);

        $mappedObjectArray = $dataMapper->map(Blog::class, $rows);

        self::assertCount(1, $mappedObjectArray);
        self::assertSame(1234, $mappedObjectArray[0]->getUid());
    }

    #[Test]
    public function mapMapsArrayToObjectFromPersistence(): void
    {
        $rows1 = [['uid' => 1234, 'title' => 'From persistence']];
        $rows2 = [['uid' => 1234, 'title' => 'Already persisted']];
        $dataMapper = $this->get(DataMapper::class);

        $dataMapper->map(Blog::class, $rows1);
        $mappedObjectArray = $dataMapper->map(Blog::class, $rows2);

        self::assertCount(1, $mappedObjectArray);
        self::assertSame(1234, $mappedObjectArray[0]->getUid());
        self::assertSame('From persistence', $mappedObjectArray[0]->getTitle());
    }

    #[Test]
    public function thawPropertiesThawsBackedEnum(): void
    {
        $rows = [[
            'uid' => 1,
            'string_backed_enum' => 'One',
            'nullable_string_backed_enum' => 'One',
            'integer_backed_enum' => 1,
            'nullable_integer_backed_enum' => 1,
        ]];

        /** @var Example[] $objects */
        $objects = $this->get(DataMapper::class)->map(Example::class, $rows);

        $object = $objects[0] ?? null;
        self::assertInstanceOf(Example::class, $object);

        self::assertSame(StringBackedEnum::ONE, $object->stringBackedEnum);
        self::assertSame(StringBackedEnum::ONE, $object->nullableStringBackedEnum);
        self::assertSame(IntegerBackedEnum::ONE, $object->integerBackedEnum);
        self::assertSame(IntegerBackedEnum::ONE, $object->nullableIntegerBackedEnum);
    }

    #[Test]
    public function thawPropertiesThawsNullableBackedEnum(): void
    {
        $rows = [[
            'uid' => 1,
            'nullable_string_backed_enum' => 'Invalid',
            'nullable_integer_backed_enum' => 0,
        ]];

        /** @var Example[] $objects */
        $objects = $this->get(DataMapper::class)->map(Example::class, $rows);

        $object = $objects[0] ?? null;
        self::assertInstanceOf(Example::class, $object);

        self::assertNull($object->nullableStringBackedEnum);
        self::assertNull($object->nullableIntegerBackedEnum);
    }

    #[Test]
    public function thawPropertiesSetsPropertyValues(): void
    {
        $rows = [
            [
                'uid' => '1234',
                'first_property' => 'firstValue',
                'second_property' => 1234,
                'third_property' => 1.234,
                'fourth_property' => false,
                'uninitialized_string_property' => 'foo',
                'uninitialized_date_time_property' => 0,
                'uninitialized_mandatory_date_time_property' => 0,
                'initialized_date_time_property' => 0,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);

        $mappedObjectsArray = $dataMapper->map(Example::class, $rows);

        /** @var Example $object */
        $object = $mappedObjectsArray[0];
        self::assertEquals('firstValue', $object->getFirstProperty());
        self::assertEquals(1234, $object->getSecondProperty());
        self::assertEquals(1.234, $object->getThirdProperty());
        self::assertFalse($object->isFourthProperty());
        self::assertSame('foo', $object->getUninitializedStringProperty());
        self::assertNull($object->getUninitializedDateTimeProperty());
        $reflectionProperty = new \ReflectionProperty($object, 'uninitializedMandatoryDateTimeProperty');
        self::assertFalse($reflectionProperty->isInitialized($object));
        $reflectionProperty = new \ReflectionProperty($object, 'initializedDateTimeProperty');
        self::assertTrue($reflectionProperty->isInitialized($object));
    }

    #[Test]
    public function thawPropertiesThrowsExceptionOnUnknownPropertyType(): void
    {
        $rows = [
            [
                'uid' => '1234',
                'unknown_type' => 'What am I?',
            ],
        ];

        $dataMapper = $this->get(DataMapper::class);

        $this->expectException(UnknownPropertyTypeException::class);
        $dataMapper->map(Example::class, $rows);
    }

    #[Test]
    public function fetchRelatedEagerReturnsNullForEmptyRelationHasOne(): void
    {
        $rows = [
            [
                'uid' => 123,
                'blog' => '',
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(Post::class, $rows);

        self::assertNull($mappedObjectsArray[0]->getBlog());
    }

    #[Test]
    public function fetchRelatedEagerReturnsEmptyArrayForEmptyRelationNotHasOne(): void
    {
        $rows = [
            [
                'uid' => 123,
                'posts' => 0,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(Blog::class, $rows);

        self::assertCount(0, $mappedObjectsArray[0]->getPosts());
    }

    #[Test]
    public function mapObjectToClassPropertyReturnsExistingObjectWithoutCallingFetchRelated(): void
    {
        $blogRows = [
            [
                'uid' => 123,
                'posts' => 1,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $dataMapper->map(Blog::class, $blogRows);
        $postRows = [
            [
                'uid' => 234,
                'blog' => 123,
            ],
        ];

        $mappedObjectsArray = $dataMapper->map(Post::class, $postRows);

        self::assertSame(123, $mappedObjectsArray[0]->getBlog()->getUid());
    }

    /**
     * Data provider for date checks. Date will be stored based on UTC in
     * the database. That's why it's not possible to check for explicit date
     * strings but using the date('c') conversion instead, which considers the
     * current local timezone setting.
     */
    public static function mapDateTimeHandlesDifferentFieldEvaluationsDataProvider(): \Generator
    {
        yield 'nothing' => [null, null, null];
        yield 'timestamp' => [1, null, date('c', 1)];
        yield 'invalid date' => ['0000-00-00', 'date', null];
        yield 'valid date' => ['2013-01-01', 'date', date('c', strtotime('2013-01-01 00:00:00'))];
        yield 'invalid datetime' => ['0000-00-00 00:00:00', 'datetime', null];
        yield 'valid datetime' => ['2013-01-01 01:02:03', 'datetime', date('c', strtotime('2013-01-01 01:02:03'))];
        yield 'invalid time' => ['00:00:00', 'time', '1970-01-01T00:00:00+00:00'];
        yield 'valid time' => ['01:02:03', 'time', date('c', strtotime('1970-01-01 01:02:03'))];
        yield 'null datetime' => [null, 'datetime', null];
        yield 'null time' => [null, 'time', null];
    }

    #[DataProvider('mapDateTimeHandlesDifferentFieldEvaluationsDataProvider')]
    #[Test]
    public function mapDateTimeHandlesDifferentFieldEvaluations(
        string|int|null $value,
        ?string $storageFormat,
        ?string $expectedValue,
    ): void {
        $rows = [
            [
                'uid' => 123,
                'initialized_date_time_property' . ($storageFormat !== null ? '_' . $storageFormat : '') => $value,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(Example::class, $rows);

        $getter = 'getInitializedDateTimeProperty' . ($storageFormat !== null ? ucfirst($storageFormat) : '');
        self::assertSame($expectedValue, $mappedObjectsArray[0]->{$getter}()?->format('c'));

        // Flush DataMapFactory cache on each run.
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('extbase')->flush();
    }

    #[DataProvider('mapDateTimeHandlesDifferentFieldEvaluationsDataProvider')]
    #[Test]
    public function mapDateTimeHandlesDifferentFieldEvaluationsWithConstructorPromotion(
        string|int|null $value,
        ?string $storageFormat,
        ?string $expectedValue,
    ): void {
        $rows = [
            [
                'uid' => 123,
                'initialized_date_time_property' . ($storageFormat !== null ? '_' . $storageFormat : '') => $value,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(ConstructorPromotionExample::class, $rows);

        $getter = 'getInitializedDateTimeProperty' . ($storageFormat !== null ? ucfirst($storageFormat) : '');
        self::assertSame($expectedValue, $mappedObjectsArray[0]->{$getter}()?->format('c'));

        // Flush DataMapFactory cache on each run.
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('extbase')->flush();
    }

    public static function mapDateTimeHandlesDifferentFieldEvaluationsWithTimeZoneDataProvider(): array
    {
        return [
            'nothing' => [null, null, null],
            'timestamp' => [1, null, '@1'],
            'invalid date' => ['0000-00-00', 'date', null],
            'valid date' => ['2013-01-01', 'date', '2013-01-01T00:00:00'],
            'invalid datetime' => ['0000-00-00 00:00:00', 'datetime', null],
            'valid datetime' => ['2013-01-01 01:02:03', 'datetime', '2013-01-01T01:02:03'],
        ];
    }

    #[DataProvider('mapDateTimeHandlesDifferentFieldEvaluationsWithTimeZoneDataProvider')]
    #[Test]
    public function mapDateTimeHandlesDifferentFieldEvaluationsWithTimeZone(string|int|null $value, ?string $storageFormat, ?string $expectedValue): void
    {
        $originalTimeZone = date_default_timezone_get();
        date_default_timezone_set('America/Chicago');
        $usedTimeZone = date_default_timezone_get();

        $rows = [
            [
                'uid' => 123,
                'initialized_date_time_property' . ($storageFormat !== null ? '_' . $storageFormat : '') => $value,
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(Example::class, $rows);

        $getter = 'getInitializedDateTimeProperty' . ($storageFormat !== null ? ucfirst($storageFormat) : '');
        $expectedValue = $expectedValue !== null ? new \DateTime($expectedValue, new \DateTimeZone($usedTimeZone)) : $expectedValue;
        self::assertEquals($expectedValue, $mappedObjectsArray[0]->{$getter}());

        // Flush DataMapFactory cache on each run.
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('extbase')->flush();

        // Restore the systems current timezone
        date_default_timezone_set($originalTimeZone);
    }

    #[Test]
    public function mapDateTimeHandlesSubclassesOfDateTime(): void
    {
        $rows = [
            [
                'uid' => 123,
                'custom_date_time' => '2013-01-01 01:02:03',
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectsArray = $dataMapper->map(Example::class, $rows);

        self::assertInstanceOf(CustomDateTime::class, $mappedObjectsArray[0]->getCustomDateTime());
    }

    #[Test]
    public function getPlainValueReturnsCorrectDateTimeFormat(): void
    {
        $dataMapper = $this->get(DataMapper::class);
        $columnMapDateTime = new ColumnMap(
            columnName: 'column_name',
            type: TableColumnType::DATETIME,
            dateTimeStorageFormat: 'datetime',
        );
        $columnMapDate = new ColumnMap(
            columnName: 'column_name',
            type: TableColumnType::DATETIME,
            dateTimeStorageFormat: 'date',
        );
        $input = new \DateTime('2013-04-15 09:30:00');

        $plainValueDateTime = $dataMapper->getPlainValue($input, $columnMapDateTime);
        $plainValueDate = $dataMapper->getPlainValue($input, $columnMapDate);

        self::assertSame('2013-04-15 09:30:00', $plainValueDateTime);
        self::assertSame('2013-04-15', $plainValueDate);
    }

    public static function getPlainValueReturnsExpectedValuesDataProvider(): \Generator
    {
        yield 'datetime to timestamp' => [1365866253, new \DateTime('@1365866253')];
        yield 'boolean true to 1' => [1, true];
        yield 'boolean false to 0' => [0, false];
        yield 'NULL is handled as string' => ['NULL', null];
        yield 'string value is returned unchanged' => ['RANDOM string', 'RANDOM string'];
        yield 'array is flattened' => ['a,b,c', ['a', 'b', 'c']];
        yield 'deep array is flattened' => ['a,b,c', [['a', 'b'], 'c']];
        yield 'traversable domain object to identifier' => [1, new TraversableDomainObjectExample()];
        yield 'integer value is returned unchanged' => [1234, 1234];
        yield 'float is converted to string' => ['1234.56', 1234.56];
        yield 'string backed enum converted to string' => ['One', StringBackedEnum::ONE];
        yield 'int backed enum converted to int' => [1, IntegerBackedEnum::ONE];
    }

    #[DataProvider('getPlainValueReturnsExpectedValuesDataProvider')]
    #[Test]
    public function getPlainValueReturnsExpectedValues(
        string|int $expectedValue,
        mixed $input,
    ): void {
        $dataMapper = $this->get(DataMapper::class);

        $plainValue = $dataMapper->getPlainValue($input);

        self::assertSame($expectedValue, $plainValue);
    }

    #[Test]
    public function getPlainValueCallsGetRealInstanceOnInputIfInputIsInstanceOfLazyLoadingProxy(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DataMapperTestImport.csv');
        $dataMapper = $this->get(DataMapper::class);
        $rowsBlog = [
            [
                'uid' => 1234,
                'administrator' => 1,
            ],
        ];
        $mappedObjectArray = $dataMapper->map(Blog::class, $rowsBlog);

        $plainValue = $dataMapper->getPlainValue($mappedObjectArray[0]->getAdministrator());

        self::assertSame(1, $plainValue);
    }

    #[Test]
    public function fetchRelatedRespectsForeignDefaultSortByTCAConfiguration(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DataMapperTestImport.csv');
        $post = new Post();
        $this->reflectionService->setRawEntityPropertyValue($post, 'uid', 1);
        $subject = $this->get(DataMapper::class);
        $comments = $subject->fetchRelated($post, 'comments', '5', false)->toArray();
        self::assertSame(
            [5, 4, 3, 2, 1], // foreign_default_sortby is set to uid desc, see
            array_map(static fn(Comment $comment): int => $comment->getUid(), $comments)
        );
    }

    #[Test]
    public function createEmptyObjectThrowsInvalidClassExceptionIfClassNameDoesNotImplementDomainObjectInterface(): void
    {
        $this->expectException(InvalidClassException::class);
        $this->expectExceptionCode(1234386924);
        $subject = $this->get(DataMapper::class);
        // Reflection since the method is protected
        $subjectReflection = new \ReflectionObject($subject);
        $subjectReflection->getMethod('createEmptyObject')->invoke($subject, \stdClass::class);
    }

    #[Test]
    public function createEmptyObjectInstantiatesWithoutCallingTheConstructorButCallsInitializeObject(): void
    {
        $this->expectException(\RuntimeException::class);
        // 1680071491 is thrown, but not 1680071490!
        $this->expectExceptionCode(1680071491);
        $subject = $this->get(DataMapper::class);
        $subjectReflection = new \ReflectionObject($subject);
        $subjectReflection->getMethod('createEmptyObject')->invoke($subject, HydrationFixtureEntity::class);
    }

    #[Test]
    public function customRestrictionFieldsAreMapped(): void
    {
        $restrictedCommentRows = [
            [
                'uid' => 123,
                'content' => 'abc',
                'customhidden' => 1,
                'customstarttime' => 1449066092,
                'customendtime' => 1449067092,
                'customfegroup' => '-1',
            ],
        ];
        $dataMapper = $this->get(DataMapper::class);
        $mappedObjectArray = $dataMapper->map(RestrictedComment::class, $restrictedCommentRows);

        self::assertSame(123, $mappedObjectArray[0]->getUid());
        self::assertSame('abc', $mappedObjectArray[0]->getContent());
        self::assertTrue($mappedObjectArray[0]->getCustomhidden());
        self::assertSame('1449066092', $mappedObjectArray[0]->getCustomstarttime()->format('U'));
        self::assertSame('1449067092', $mappedObjectArray[0]->getCustomendtime()->format('U'));
        self::assertSame('-1', $mappedObjectArray[0]->getCustomfegroup());
    }

    #[Test]
    public function customRestrictionFieldsAreMappedFromPersistence(): void
    {
        $example = new RestrictedComment();
        $example->setPid(1);
        $example->setContent('abc');
        $example->setCustomhidden(true);
        $example->setCustomstarttime(new \DateTime('@1449066092'));
        $example->setCustomendtime(new \DateTime('@1449067092'));
        $example->setCustomfegroup('-1');

        $persistenceManager = $this->get(PersistenceManager::class);
        $persistenceManager->add($example);
        $persistenceManager->persistAll();
        $uid = $persistenceManager->getIdentifierByObject($example);
        $persistenceManager->clearState();

        $example = $persistenceManager->getObjectByIdentifier($uid, RestrictedComment::class);
        // Due to restrictions, default fetching shall NOT be successful!
        self::assertNull($example);

        // Do the same via specific repository access
        $retrievedComment = $this->get(RestrictedCommentRepository::class)->findByUid((int)$uid);
        // Due to restrictions, default fetching shall NOT be successful!
        self::assertNull($retrievedComment);

        self::assertCSVDataSet(__DIR__ . '/Fixtures/DataMapperCustomRestrictionFields.csv');
    }

    #[Test]
    public function capabilityFieldsAreMapped(): void
    {
        $time = time();
        $starttime = $time;
        $endtime = $time + 3600;
        $row = [
            'uid' => 1,
            'description' => 'description',
            'tstamp' => $time,
            'crdate' => $time,
            'deleted' => 0,
            'sorting' => 128,
            'hidden' => 0,
            'starttime' => $starttime,
            'endtime' => $endtime,
            'fe_group' => '-1',
            'editlock' => 1,
        ];

        $dataMapper = $this->get(DataMapper::class);
        /** @var SystemCapabilities[] $mappedObjectArray */
        $mappedObjectArray = $dataMapper->map(SystemCapabilities::class, [$row]);
        self::assertInstanceOf(SystemCapabilities::class, $mappedObjectArray[0]);
        self::assertEquals(1, $mappedObjectArray[0]->getUid());
        self::assertEquals('description', $mappedObjectArray[0]->description);
        self::assertEquals($time, $mappedObjectArray[0]->crdate->format('U'));
        self::assertEquals($time, $mappedObjectArray[0]->tstamp->format('U'));
        self::assertFalse($mappedObjectArray[0]->deleted);
        self::assertEquals(128, $mappedObjectArray[0]->sorting);
        self::assertFalse($mappedObjectArray[0]->hidden);
        self::assertEquals($starttime, $mappedObjectArray[0]->starttime->format('U'));
        self::assertEquals($endtime, $mappedObjectArray[0]->endtime->format('U'));
        self::assertEquals('-1', $mappedObjectArray[0]->feGroup);
        self::assertTrue($mappedObjectArray[0]->editlock);
    }

    #[Test]
    public function mapColumnsToPropertiesRegardlessIfSetterIsAvailableOrNot(): void
    {
        $commentRows = [
            [
                'uid' => 1,
                'pid' => 0,
                'post' => 1,
                'author' => 'TYPO3', // there is no setAuthor in the Comment class
                'email' => 'typo3@example.com',
                'content' => 'Comment 1', // there is no setContent in the Comment class
                'date' => '2023-01-05 00:00:00',
            ],
        ];

        $dataMapper = $this->get(DataMapper::class);

        /** @var Comment[] $comments */
        $comments = $dataMapper->map(Comment::class, $commentRows);

        self::assertSame('TYPO3', $comments[0]->getAuthor());
        self::assertSame('typo3@example.com', $comments[0]->getEmail());
        self::assertSame('Comment 1', $comments[0]->getContent());
    }

    /**
     * A lazy relation declared as \SplObjectStorage would silently resolve to a single empty object
     * of the related model. It is rejected when the record is mapped, not only when it is accessed.
     */
    #[Test]
    public function relationDeclaredAsSplObjectStorageIsRejected(): void
    {
        // Given: the row of a blog with two posts
        $row = ['uid' => 1, 'pid' => 0, 'posts' => 2];

        // Then: the exception names the property, its type and the type to use
        $this->expectException(UnsupportedRelationException::class);
        $this->expectExceptionCode(1798114257);
        $this->expectExceptionMessage(
            'Property "TYPO3Tests\BlogExample\Domain\Model\SplObjectStorageBlog::posts" is typed as \SplObjectStorage,'
            . ' which Extbase does not support for relations. Use \TYPO3\CMS\Extbase\Persistence\ObjectStorage instead.'
        );

        // When: the row is mapped to a model that declares the posts as \SplObjectStorage
        $this->get(DataMapper::class)->map(SplObjectStorageBlog::class, [$row]);
    }
}
