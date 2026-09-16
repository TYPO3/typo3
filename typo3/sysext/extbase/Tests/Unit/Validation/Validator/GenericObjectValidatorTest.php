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

namespace TYPO3\CMS\Extbase\Tests\Unit\Validation\Validator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Persistence\Generic\CleanStateTracker;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Validation\Validator\BooleanValidator;
use TYPO3\CMS\Extbase\Validation\Validator\GenericObjectValidator;
use TYPO3\CMS\Extbase\Validation\Validator\NotEmptyValidator;
use TYPO3\CMS\Extbase\Validation\Validator\ValidatorInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class GenericObjectValidatorTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function validatorShouldReturnErrorsIfTheValueIsNoObjectAndNotNull(): void
    {
        self::assertTrue(new GenericObjectValidator()->validate('foo')->hasErrors());
    }

    #[Test]
    public function validatorShouldReturnNoErrorsIfTheValueIsNull(): void
    {
        self::assertFalse(new GenericObjectValidator()->validate(null)->hasErrors());
    }

    public static function dataProviderForValidator(): array
    {
        $error1 = new Error('error1', 1);
        $error2 = new Error('error2', 2);
        $emptyResult1 = new Result();
        $emptyResult2 = new Result();
        $resultWithError1 = new Result();
        $resultWithError1->addError($error1);
        $resultWithError2 = new Result();
        $resultWithError2->addError($error2);
        $objectWithPrivateProperties = new class {
            protected $foo = 'foovalue';
            protected $bar = 'barvalue';

            public function getFoo(): string
            {
                return $this->foo;
            }

            public function getBar(): string
            {
                return $this->bar;
            }
        };

        return [
            // If no errors happened, this is shown
            [$objectWithPrivateProperties, $emptyResult1, $emptyResult2, []],
            // If errors on two properties happened, they are merged together.
            [$objectWithPrivateProperties, $resultWithError1, $resultWithError2, ['foo' => [$error1], 'bar' => [$error2]]],
        ];
    }

    /**
     * @param mixed $objectToBeValidated
     * @param mixed $validationResultForFoo
     * @param mixed $validationResultForBar
     * @param mixed $errors
     */
    #[DataProvider('dataProviderForValidator')]
    #[Test]
    public function validateChecksAllPropertiesForWhichAPropertyValidatorExists($objectToBeValidated, $validationResultForFoo, $validationResultForBar, $errors): void
    {
        $validator = new GenericObjectValidator();

        $validatorForFoo = $this->getMockBuilder(ValidatorInterface::class)
            ->onlyMethods(['validate', 'getOptions', 'setOptions', 'getRequest', 'setRequest'])
            ->getMock();
        $validatorForFoo->expects($this->once())->method('validate')->with('foovalue')->willReturn($validationResultForFoo);

        $validatorForBar = $this->getMockBuilder(ValidatorInterface::class)
            ->onlyMethods(['validate', 'getOptions', 'setOptions', 'getRequest', 'setRequest'])
            ->getMock();
        $validatorForBar->expects($this->once())->method('validate')->with('barvalue')->willReturn($validationResultForBar);

        $validator->addPropertyValidator('foo', $validatorForFoo);
        $validator->addPropertyValidator('bar', $validatorForBar);

        self::assertEquals($errors, $validator->validate($objectToBeValidated)->getFlattenedErrors());
    }

    #[Test]
    public function validateCanHandleRecursiveTargetsWithoutEndlessLooping(): void
    {
        $A = new class {
            public $b;
        };

        $B = new class {
            public $a;
        };

        $A->b = $B;
        $B->a = $A;

        $aValidator = new GenericObjectValidator();
        $bValidator = new GenericObjectValidator();

        $aValidator->addPropertyValidator('b', $bValidator);
        $bValidator->addPropertyValidator('a', $aValidator);

        self::assertFalse($aValidator->validate($A)->hasErrors());
    }

    #[Test]
    public function validateDetectsFailuresInRecursiveTargetsI(): void
    {
        $A = new class {
            public $b;
        };

        $B = new class {
            public $a;
            public $uuid = 0xF;
        };

        $A->b = $B;
        $B->a = $A;
        $aValidator = new GenericObjectValidator();
        $bValidator = new GenericObjectValidator();

        $aValidator->addPropertyValidator('b', $bValidator);
        $bValidator->addPropertyValidator('a', $aValidator);
        $error = new Error('error1', 123);
        $result = new Result();
        $result->addError($error);

        $mockUuidValidator = $this->getMockBuilder(ValidatorInterface::class)
            ->onlyMethods(['validate', 'getOptions', 'setOptions', 'getRequest', 'setRequest'])
            ->getMock();
        $mockUuidValidator->expects($this->atLeastOnce())->method('validate')->with(15)->willReturn($result);
        $bValidator->addPropertyValidator('uuid', $mockUuidValidator);

        self::assertSame(['b.uuid' => [$error]], $aValidator->validate($A)->getFlattenedErrors());
    }

    #[Test]
    public function validateDetectsFailuresInRecursiveTargetsII(): void
    {
        $A = new class {
            public $b;
            public $uuid = 0xF;
        };

        $B = new class {
            public $a;
            public $uuid = 0xF;
        };

        $A->b = $B;
        $B->a = $A;
        $aValidator = new GenericObjectValidator();
        $bValidator = new GenericObjectValidator();

        $aValidator->addPropertyValidator('b', $bValidator);
        $bValidator->addPropertyValidator('a', $aValidator);
        $error1 = new Error('error1', 123);
        $result1 = new Result();
        $result1->addError($error1);

        $mockUuidValidator = $this->getMockBuilder(ValidatorInterface::class)
            ->onlyMethods(['validate', 'getOptions', 'setOptions', 'getRequest', 'setRequest'])
            ->getMock();
        $mockUuidValidator->expects($this->atLeastOnce())->method('validate')->with(15)->willReturn($result1);
        $aValidator->addPropertyValidator('uuid', $mockUuidValidator);
        $bValidator->addPropertyValidator('uuid', $mockUuidValidator);

        self::assertSame(['b.uuid' => [$error1], 'uuid' => [$error1]], $aValidator->validate($A)->getFlattenedErrors());
    }

    #[Test]
    public function validateKeepsErrorsOfTheValidatedObjectWhenTheSameInstanceValidatesANestedObject(): void
    {
        $nested = new class {
            public $number = 'valid';
            public $child;
        };
        $subject = new class {
            public $number = 'invalid';
            public $child;
        };
        $subject->child = $nested;

        $error = new Error('error1', 123);
        $validator = new GenericObjectValidator();
        $validator->addPropertyValidator('number', $this->createNumberValidatorStub($error));
        // The very same instance validates the nested object, which is what
        // ValidatorResolver does for a self referencing type as well.
        $validator->addPropertyValidator('child', $validator);

        self::assertSame(['number' => [$error]], $validator->validate($subject)->getFlattenedErrors());
    }

    /**
     * The nested object refers back to the validated object, which is already
     * being validated, while the nested object has collected an error itself.
     */
    #[Test]
    public function validateReportsErrorsOfANestedObjectReferringBackToTheValidatedObject(): void
    {
        $subject = new class {
            public $number = 'valid';
            public $child;
        };
        $nested = new class {
            public $number = 'invalid';
            public $child;
        };
        $subject->child = $nested;
        $nested->child = $subject;

        $error = new Error('error1', 123);
        $validator = new GenericObjectValidator();
        $validator->addPropertyValidator('number', $this->createNumberValidatorStub($error));
        $validator->addPropertyValidator('child', $validator);

        self::assertSame(['child.number' => [$error]], $validator->validate($subject)->getFlattenedErrors());
    }

    private function createNumberValidatorStub(Error $error): ValidatorInterface
    {
        $validator = self::createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturnCallback(static function (mixed $value) use ($error): Result {
            $result = new Result();
            if ($value === 'invalid') {
                $result->addError($error);
            }
            return $result;
        });
        return $validator;
    }

    #[Test]
    public function validateDetectsFailuresInRecursiveTargetsIII(): void
    {
        // Create to test-entities. Use the same uuid to make the same validator trigger on both objects
        $A = new class {
            public $b;
            public $uuid = 0xF;
        };

        $B = new class {
            public $a;
            public $uuid = 0xF;
        };

        $A->b = $B;
        $B->a = $A;
        $aValidator = new GenericObjectValidator();
        $bValidator = new GenericObjectValidator();

        $error1 = new Error('error1', 123);
        $result1 = new Result();
        $result1->addError($error1);

        $mockValidatorUuidNot0xF = $this->getMockBuilder(ValidatorInterface::class)
            ->onlyMethods(['validate', 'getOptions', 'setOptions', 'getRequest', 'setRequest'])
            ->getMock();
        $mockValidatorUuidNot0xF
            ->expects($this->atLeastOnce())
            ->method('validate')->with(0xF)->willReturn($result1);

        $aValidator->addPropertyValidator('uuid', $mockValidatorUuidNot0xF);
        $bValidator->addPropertyValidator('uuid', $mockValidatorUuidNot0xF);
        $aValidator->addPropertyValidator('b', $bValidator);
        $bValidator->addPropertyValidator('a', $aValidator);

        // assert that the validation error is being reported for both objects
        self::assertSame(
            ['uuid' => [$error1], 'b.uuid' => [$error1], 'b.a.uuid' => [$error1]],
            $aValidator->validate($A)->getFlattenedErrors()
        );
    }

    #[Test]
    public function getPropertyValidatorsReturnsAllConfiguredValidators(): void
    {
        $validatorForFoo = self::createStub(ValidatorInterface::class);
        $validatorForBar = self::createStub(ValidatorInterface::class);

        $validator = new GenericObjectValidator();
        $validator->addPropertyValidator('foo', $validatorForFoo);
        $validator->addPropertyValidator('bar', $validatorForBar);

        $fooObjectStorage = new \SplObjectStorage();
        $fooObjectStorage->offsetSet($validatorForFoo);

        $barObjectStorage = new \SplObjectStorage();
        $barObjectStorage->offsetSet($validatorForBar);

        $expected = [
            'foo' => $fooObjectStorage,
            'bar' => $barObjectStorage,
        ];

        self::assertEquals($expected, $validator->getPropertyValidators());
    }

    #[Test]
    public function getPropertyValidatorsReturnsConfiguredValidatorsForGivenProperty(): void
    {
        $validatorForFoo = self::createStub(ValidatorInterface::class);
        $validatorForBar = self::createStub(ValidatorInterface::class);

        $validator = new GenericObjectValidator();
        $validator->addPropertyValidator('foo', $validatorForFoo);
        $validator->addPropertyValidator('bar', $validatorForBar);

        $fooObjectStorage = new \SplObjectStorage();
        $fooObjectStorage->offsetSet($validatorForFoo);

        self::assertEquals($fooObjectStorage, $validator->getPropertyValidators('foo'));
    }

    #[IgnoreDeprecations]
    #[Test]
    public function propertyReadByAnIsserIsValidatedOnALazilyLoadedObject(): void
    {
        $lazilyLoadedObject = new class extends AbstractEntity {
            protected bool $boolean = true;

            public function isBoolean(): bool
            {
                return $this->boolean;
            }
        };
        $validator = new GenericObjectValidator();
        $booleanValidator = new BooleanValidator();
        $booleanValidator->setOptions(['is' => true]);
        $validator->addPropertyValidator('boolean', $booleanValidator);

        self::assertFalse($validator->validate($this->createProxyFor($lazilyLoadedObject))->hasErrors());
    }

    #[IgnoreDeprecations]
    #[Test]
    public function propertyWithoutAnyAccessorIsValidatedOnALazilyLoadedObject(): void
    {
        $lazilyLoadedObject = new class extends AbstractEntity {
            protected ObjectStorage $_myStorage;

            public function __construct()
            {
                $this->_myStorage = new ObjectStorage();
                $this->_myStorage->attach(new \stdClass());
            }
        };
        $validator = new GenericObjectValidator();
        $validator->addPropertyValidator('_myStorage', new NotEmptyValidator());

        self::assertFalse($validator->validate($this->createProxyFor($lazilyLoadedObject))->hasErrors());
    }

    private function createProxyFor(AbstractEntity $lazilyLoadedObject): LazyLoadingProxy
    {
        $parentObject = new class extends AbstractEntity {
            protected AbstractEntity|LazyLoadingProxy|null $relation = null;
        };
        $reflectionService = new ReflectionService(new NullFrontend('extbase'), 'ClassSchemata');
        $container = new Container();
        $container->set(CleanStateTracker::class, new CleanStateTracker());
        $container->set(ReflectionService::class, $reflectionService);
        GeneralUtility::setContainer($container);
        $dataMapper = self::createStub(DataMapper::class);
        $dataMapper->method('mapResultToPropertyValue')->willReturn($lazilyLoadedObject);
        $proxy = new LazyLoadingProxy($parentObject, 'relation', 1, $dataMapper);
        $reflectionService->setRawEntityPropertyValue($parentObject, 'relation', $proxy);

        return $proxy;
    }
}
