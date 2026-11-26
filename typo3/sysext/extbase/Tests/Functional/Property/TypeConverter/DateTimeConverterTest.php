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

namespace TYPO3\CMS\Extbase\Tests\Functional\Property\TypeConverter;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Property\Exception;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\DateTimeConverter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DateTimeConverterTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    #[Test]
    public function convertFromReturnsAnErrorWhenConvertingIntegersToDateTime(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);
        $dateTime = $propertyMapper->convert(0, \DateTime::class);

        self::assertNull($dateTime);
        $messages = $propertyMapper->getMessages();
        self::assertTrue($messages->hasErrors());
        self::assertSame(
            'The date "%s" was not recognized (for format "%s").',
            $messages->getFirstError()->getMessage()
        );
    }

    #[Test]
    public function convertFromReturnsNullIfSourceIsAnEmptyString(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert('', \DateTime::class);

        self::assertNull($dateTime);
        self::assertFalse($propertyMapper->getMessages()->hasErrors());
    }

    #[Test]
    public function convertDefaultDateFormatString(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert('2019-12-07T19:07:02+00:00', \DateTime::class);

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame(1575745622, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertCustomDateFormatString(): void
    {
        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            // \DateTimeInterface::RFC7231 is deprecated since PHP8.5 and direct format is used
            // to avoid deprecation errors during testing - and ignore deprecation should be
            // kept to silence expected own deprecations only.
            'D, d M Y H:i:s \G\M\T',
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            'Sat, 07 Dec 2019 19:15:45 GMT',
            \DateTime::class,
            $propertyMapperConfiguration
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame(1575746145, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertThrowsInvalidPropertyMappingConfigurationExceptionIfDateFormatIsNotAString(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionCode(1297759968);
        $this->expectExceptionMessageIs('Exception while property mapping at property path "": CONFIGURATION_DATE_FORMAT must be of type string, "array" given');

        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            []
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $propertyMapper->convert(
            'Sat, 07 Dec 2019 19:15:45 GMT',
            \DateTime::class,
            $propertyMapperConfiguration
        );
    }

    #[Test]
    public function convertWithArraySourceWithStringDate(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'date' => '2019-12-07T19:07:02+00:00',
            ],
            \DateTime::class
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame(1575745622, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertWithArraySourceWithIntegerDate(): void
    {
        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            'U'
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'date' => 1575745622,
            ],
            \DateTime::class,
            $propertyMapperConfiguration
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame(1575745622, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertWithArraySourceWithDayMonthAndYearSet(): void
    {
        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            'Y-m-d'
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'day' => '12',
                'month' => '12',
                'year' => '2019',
            ],
            \DateTime::class,
            $propertyMapperConfiguration
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame('2019-12-12', $dateTime->format('Y-m-d'));
    }

    #[Test]
    public function convertWithArraySourceWithDayMonthYearAndDateFormatSet(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'day' => '12',
                'month' => '12',
                'year' => '2019',
                'dateFormat' => 'Y-m-d',
            ],
            \DateTime::class
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame('2019-12-12', $dateTime->format('Y-m-d'));
    }

    #[Test]
    public function convertWithArraySourceWithDayMonthYearHourMinuteAndSecondSet(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'day' => '12',
                'month' => '12',
                'year' => '2019',
                'hour' => '15',
                'minute' => '5',
                'second' => '54',
                'dateFormat' => 'Y-m-d',
            ],
            \DateTime::class
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame('2019-12-12 15:05:54', $dateTime->format('Y-m-d H:i:s'));
        self::assertSame(1576163154, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertWithArraySourceWithDayMonthYearAndTimeZoneSetWithDateThatIncludesTimezone(): void
    {
        // Hint:
        // The timezone parameter and the current timezone are ignored when the time parameter
        // either contains a UNIX timestamp (e.g. 946684800) or specifies a timezone (e.g. 2010-01-28T15:00:00+02:00).

        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'date' => '2019-12-07T19:07:02+00:00',
                'timezone' => 'Pacific/Midway',
            ],
            \DateTime::class
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame('2019-12-07T19:07:02+00:00', $dateTime->format(\DateTimeInterface::W3C));
        self::assertSame(1575745622, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertWithArraySourceWithDayMonthYearAndTimeZoneSet(): void
    {
        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            'Y-m-d H:i:s'
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'date' => '2019-12-07 19:07:02',
                'timezone' => 'Pacific/Midway',
            ],
            \DateTime::class,
            $propertyMapperConfiguration
        );

        self::assertInstanceOf(\DateTime::class, $dateTime);
        self::assertSame('2019-12-07T19:07:02-11:00', $dateTime->format(\DateTimeInterface::W3C));
        self::assertSame(1575785222, $dateTime->getTimestamp());
    }

    #[Test]
    public function convertFromReturnsErrorIfSourceIsAnArrayAndEitherDayMonthOrYearAreLowerThanOne(): void
    {
        $propertyMapper = $this->get(PropertyMapper::class);

        $dateTime = $propertyMapper->convert(
            [
                'day' => '0',
                'month' => '1',
                'year' => '1',
            ],
            \DateTime::class
        );

        self::assertNull($dateTime);
        $messages = $propertyMapper->getMessages();
        self::assertTrue($messages->hasErrors());
        self::assertSame(
            'Could not convert the given date parts into a DateTime object because one or more parts were 0.',
            $messages->getFirstError()->getMessage()
        );
    }

    #[Test]
    public function convertFromThrowsTypeConverterExceptionIfSourceIsAnInvalidArraySource(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionCode(1297759968);
        $this->expectExceptionMessageIs('Exception while property mapping at property path "": Could not convert the given source into a DateTime object because it was not an array with a valid date as a string');

        $this->get(PropertyMapper::class)->convert([], \DateTime::class);
    }

    #[Test]
    public function convertFromThrowsTypeConverterExceptionIfGivenDateTimeZoneIsInvalid(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionCode(1297759968);
        $this->expectExceptionMessageIs('Exception while property mapping at property path "": The specified timezone "foo" is invalid.');

        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            'Y-m-d H:i:s'
        );

        $propertyMapper = $this->get(PropertyMapper::class);

        $propertyMapper->convert(
            [
                'date' => '2019-12-07 19:07:02',
                'timezone' => 'foo',
            ],
            \DateTime::class,
            $propertyMapperConfiguration
        );
    }

    /**
     * The same converter serves \DateTimeImmutable as target type.
     */
    #[Test]
    public function convertDefaultDateFormatStringToDateTimeImmutable(): void
    {
        // Given a W3C formatted string
        $propertyMapper = $this->get(PropertyMapper::class);

        // When it is converted to \DateTimeImmutable
        $dateTime = $propertyMapper->convert('2019-12-07T19:07:02+00:00', \DateTimeImmutable::class);

        // Then an immutable date with the same value is returned
        self::assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        self::assertSame('2019-12-07T19:07:02+00:00', $dateTime->format(\DateTimeInterface::W3C));
    }

    /**
     * Invalid input to \DateTimeImmutable produces the same error message as for \DateTime.
     */
    #[Test]
    public function convertFromReturnsAnErrorWhenConvertingIntegersToDateTimeImmutable(): void
    {
        // Given an integer which is not a valid date for the default format
        $propertyMapper = $this->get(PropertyMapper::class);

        // When it is converted to \DateTimeImmutable
        $dateTime = $propertyMapper->convert(0, \DateTimeImmutable::class);

        // Then nothing is returned and the "not recognized" error is recorded
        self::assertNull($dateTime);
        self::assertSame(
            'The date "%s" was not recognized (for format "%s").',
            $propertyMapper->getMessages()->getFirstError()->getMessage()
        );
    }

    /**
     * A \DateTimeImmutable property of a submitted object is mapped from a string.
     */
    #[Test]
    public function convertMapsDateTimeImmutablePropertyOfObject(): void
    {
        // Given an entity with a \DateTimeImmutable property
        $model = new class extends AbstractEntity {
            protected ?\DateTimeImmutable $date = null;

            public function getDate(): ?\DateTimeImmutable
            {
                return $this->date;
            }

            public function setDate(\DateTimeImmutable $date): void
            {
                $this->date = $date;
            }
        };

        // When it is mapped from an array containing a date string
        $object = $this->get(PropertyMapper::class)->convert(
            ['date' => '2019-12-07T19:07:02+00:00'],
            get_class($model)
        );

        // Then the property holds the converted \DateTimeImmutable
        self::assertInstanceOf(get_class($model), $object);
        self::assertInstanceOf(\DateTimeImmutable::class, $object->getDate());
        self::assertSame('2019-12-07T19:07:02+00:00', $object->getDate()->format(\DateTimeInterface::W3C));
    }

    /**
     * An integer timestamp maps to \DateTimeImmutable when the format 'U' is configured.
     */
    #[Test]
    public function convertMapsIntegerTimestampToDateTimeImmutableWithConfiguredFormat(): void
    {
        // Given a timestamp and a configured timestamp format 'U'
        $propertyMapperConfiguration = new PropertyMappingConfiguration();
        $propertyMapperConfiguration->setTypeConverterOption(
            DateTimeConverter::class,
            DateTimeConverter::CONFIGURATION_DATE_FORMAT,
            'U'
        );
        $propertyMapper = $this->get(PropertyMapper::class);

        // When it is converted to \DateTimeImmutable
        $date = $propertyMapper->convert(1308174051, \DateTimeImmutable::class, $propertyMapperConfiguration);

        // Then an immutable date with the matching value in UTC is returned
        self::assertInstanceOf(\DateTimeImmutable::class, $date);
        self::assertSame('2011-06-15T21:40:51+00:00', $date->format(\DateTimeInterface::W3C));
    }
}
