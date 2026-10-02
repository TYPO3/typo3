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

namespace TYPO3\CMS\Extbase\Tests\Functional\Validation;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\Driver\DriverInterface;
use TYPO3\CMS\Core\Resource\File as CoreFile;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\Folder as CoreFolder;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Extbase\Domain\Model\File;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\Folder;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Validation\Validator\CollectionValidator;
use TYPO3\CMS\Extbase\Validation\Validator\ConjunctionValidator;
use TYPO3\CMS\Extbase\Validation\Validator\ConstraintDecoratingValidator;
use TYPO3\CMS\Extbase\Validation\Validator\GenericObjectValidator;
use TYPO3\CMS\Extbase\Validation\Validator\NotEmptyValidator;
use TYPO3\CMS\Extbase\Validation\Validator\StringLengthValidator;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestValidators\Domain\Model\AnotherModel;
use TYPO3Tests\TestValidators\Domain\Model\MixedSymfonyModel;
use TYPO3Tests\TestValidators\Domain\Model\Model;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithCoreFileCollectionProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithIgnoredValidationAndValidateProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithIgnoredValidationProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithTransientAndIgnoredValidationProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithTransientCollectionProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithTransientProperty;
use TYPO3Tests\TestValidators\Domain\Model\ModelWithTransientSingletonProperty;
use TYPO3Tests\TestValidators\Domain\Model\SymfonyModel;
use TYPO3Tests\TestValidators\Validation\Validator\CustomValidator;

#[AllowMockObjectsWithoutExpectations]
final class ValidatorResolverTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/test_validators',
    ];

    #[Test]
    public function createValidatorSetsOptionsAndDependenciesAreInjected(): void
    {
        $subject = $this->get(ValidatorResolver::class);
        $options = ['foo' => 'bar'];
        $validator = $subject->createValidator(CustomValidator::class, $options);
        self::assertInstanceOf(CustomValidator::class, $validator);
        self::assertSame($options, $validator->getOptions());

        // Test that iconFactory is injected (will throw exception if not injected)
        self::assertNotEmpty($validator->iconFactory->getIcon('actions-brand-typo3'));
    }

    #[Test]
    public function buildBaseValidatorConjunctionAddsValidatorsDefinedByAttributesInTheClassToTheReturnedConjunction(): void
    {
        $subject = $this->getAccessibleMock(
            ValidatorResolver::class,
            null,
            [$this->get(ReflectionService::class)]
        );

        $subject->getBaseValidatorConjunction(Model::class);

        $baseValidatorConjunctions = $subject->_get('baseValidatorConjunctions');
        self::assertIsArray($baseValidatorConjunctions);
        self::assertCount(2, $baseValidatorConjunctions);
        self::assertArrayHasKey(Model::class, $baseValidatorConjunctions);
        self::assertArrayHasKey(AnotherModel::class, $baseValidatorConjunctions);

        $conjunctionValidator = $baseValidatorConjunctions[Model::class];
        self::assertInstanceOf(ConjunctionValidator::class, $conjunctionValidator);

        $baseValidators = $conjunctionValidator->getValidators();
        $baseValidators->rewind();
        self::assertTrue($baseValidators->valid());

        $validator = $baseValidators->current();
        self::assertInstanceOf(GenericObjectValidator::class, $validator);

        $propertyValidators = $validator->getPropertyValidators();
        self::assertCount(4, $propertyValidators);
        self::assertArrayHasKey('foo', $propertyValidators);
        self::assertArrayHasKey('bar', $propertyValidators);
        self::assertArrayHasKey('baz', $propertyValidators);
        self::assertArrayHasKey('qux', $propertyValidators);

        $fooPropertyValidators = $propertyValidators['foo'];
        self::assertCount(3, $fooPropertyValidators);

        $fooPropertyValidators->rewind();
        $propertyValidator = $fooPropertyValidators->current();
        self::assertInstanceOf(StringLengthValidator::class, $propertyValidator);
        self::assertSame(
            [
                'minimum' => 1,
                'maximum' => PHP_INT_MAX,
                'betweenMessage' => null,
                'lessMessage' => null,
                'exceedMessage' => null,
            ],
            $propertyValidator->getOptions()
        );

        $fooPropertyValidators->next();
        $propertyValidator = $fooPropertyValidators->current();
        self::assertInstanceOf(StringLengthValidator::class, $propertyValidator);
        self::assertSame(
            [
                'minimum' => 0,
                'maximum' => 10,
                'betweenMessage' => null,
                'lessMessage' => null,
                'exceedMessage' => null,
            ],
            $propertyValidator->getOptions()
        );

        $fooPropertyValidators->next();
        $propertyValidator = $fooPropertyValidators->current();
        self::assertInstanceOf(NotEmptyValidator::class, $propertyValidator);

        $barPropertyValidators = $propertyValidators['bar'];
        self::assertCount(1, $barPropertyValidators);

        $barPropertyValidators->rewind();
        $propertyValidator = $barPropertyValidators->current();
        self::assertInstanceOf(CustomValidator::class, $propertyValidator);

        $bazPropertyValidators = $propertyValidators['baz'];
        self::assertCount(1, $bazPropertyValidators);

        $bazPropertyValidators->rewind();
        $propertyValidator = $bazPropertyValidators->current();
        self::assertInstanceOf(CollectionValidator::class, $propertyValidator);

        $quxPropertyValidators = $propertyValidators['qux'];
        self::assertCount(1, $quxPropertyValidators);

        $quxPropertyValidators->rewind();
        $propertyValidator = $quxPropertyValidators->current();
        self::assertInstanceOf(ConjunctionValidator::class, $propertyValidator);
        self::assertSame(
            $baseValidatorConjunctions[AnotherModel::class],
            $propertyValidator
        );
    }

    #[Test]
    public function SymfonyValidatorsCanBeApplied(): void
    {
        $subject = $this->getAccessibleMock(
            ValidatorResolver::class,
            null,
            [$this->get(ReflectionService::class)]
        );

        $subject->getBaseValidatorConjunction(SymfonyModel::class);

        $baseValidatorConjunctions = $subject->_get('baseValidatorConjunctions');
        self::assertIsArray($baseValidatorConjunctions);
        self::assertCount(1, $baseValidatorConjunctions);
        self::assertArrayHasKey(SymfonyModel::class, $baseValidatorConjunctions);

        $conjunctionValidator = $baseValidatorConjunctions[SymfonyModel::class];
        self::assertInstanceOf(ConjunctionValidator::class, $conjunctionValidator);

        $baseValidators = $conjunctionValidator->getValidators();
        $baseValidators->rewind();

        $validator = $baseValidators->current();
        self::assertInstanceOf(GenericObjectValidator::class, $validator);

        $propertyValidators = $validator->getPropertyValidators();
        self::assertCount(1, $propertyValidators);
        self::assertArrayHasKey('foo', $propertyValidators);

        $fooPropertyValidators = $propertyValidators['foo'];
        self::assertCount(1, $fooPropertyValidators);

        $fooPropertyValidators->rewind();
        $propertyValidator = $fooPropertyValidators->current();
        self::assertInstanceOf(ConstraintDecoratingValidator::class, $propertyValidator);
        self::assertSame(
            [],
            $propertyValidator->getOptions()
        );
    }

    #[Test]
    public function SymfonyValidatorsCanBeValidated(): void
    {
        $subject = $this->getAccessibleMock(
            ValidatorResolver::class,
            null,
            [$this->get(ReflectionService::class)]
        );

        $subject->getBaseValidatorConjunction(SymfonyModel::class);
        $baseValidatorConjunctions = $subject->_get('baseValidatorConjunctions');
        $conjunctionValidator = $baseValidatorConjunctions[SymfonyModel::class];
        $baseValidators = $conjunctionValidator->getValidators();
        $baseValidators->rewind();
        $validator = $baseValidators->current();
        $propertyValidators = $validator->getPropertyValidators();
        $fooPropertyValidators = $propertyValidators['foo'];
        $fooPropertyValidators->rewind();
        $propertyValidator = $fooPropertyValidators->current();

        $expectation = new Result();
        $expectation->addError(new Error('Your foo must be at least %2$s characters long', 286244044, ['""', 1, 0]));
        $this->assertErrorObjectsAreSame([$expectation], [$propertyValidator->validate('')]);

        $expectation = new Result();
        $this->assertErrorObjectsAreSame([$expectation], [$propertyValidator->validate('success')]);

        $expectation = new Result();
        $expectation->addError(new Error('Your foo cannot be longer than %2$s characters', 1497521431, ['"failure because too long"', 10, 24]));
        $this->assertErrorObjectsAreSame([$expectation], [$propertyValidator->validate('failure because too long')]);
    }

    public static function SymfonyAndExtbaseValidatorsDataProvider(): \Generator
    {
        yield 'property validates properly' => [
            'input' => 'is valid',
            'expectedErrorResults' => [
                new Result(),
                new Result(),
                new Result(),
            ],
        ];

        $errorResult = new Result();
        $errorResult->addError(new \TYPO3\CMS\Extbase\Validation\Error('The length of the given string exceeded 10 characters.', 1238108069, [10]));
        yield 'property does not validate, is too long (Extbase validator fail)' => [
            'input' => 'is invalid because it is too long',
            'expectedErrorResults' => [
                new Result(),
                new Result(),
                $errorResult,
            ],
        ];

        $errorResult = new Result();
        $errorResult->addError(new Error('Your foo must be at least %2$s characters long', 286244044, ['"i"', 2, 1]));
        yield 'property does not validate, is too short (Symfony validator fail)' => [
            'input' => 'i',
            'expectedErrorResults' => [
                $errorResult,
                new Result(),
                new Result(),
            ],
        ];
    }

    #[DataProvider('SymfonyAndExtbaseValidatorsDataProvider')]
    #[Test]
    public function SymfonyValidatorsCanBeMixedWithExtbaseValidators(string $input, array $expectedErrorResults): void
    {
        $subject = $this->getAccessibleMock(
            ValidatorResolver::class,
            null,
            [$this->get(ReflectionService::class)]
        );

        $subject->getBaseValidatorConjunction(MixedSymfonyModel::class);
        $baseValidatorConjunctions = $subject->_get('baseValidatorConjunctions');
        $conjunctionValidator = $baseValidatorConjunctions[MixedSymfonyModel::class];
        $baseValidators = $conjunctionValidator->getValidators();
        $baseValidators->rewind();
        $validator = $baseValidators->current();
        $propertyValidators = $validator->getPropertyValidators();
        $fooPropertyValidators = $propertyValidators['foo'];
        self::assertCount(3, $fooPropertyValidators);

        $results = [];
        foreach ($fooPropertyValidators as $fooPropertyValidator) {
            $results[] = $fooPropertyValidator->validate($input);
        }
        $this->assertErrorObjectsAreSame($expectedErrorResults, $results);
    }

    /**
     * A model-typed #[Transient] property without accessors is still skipped, but the
     * missing #[IgnoreValidation] is reported as deprecated.
     */
    #[Test]
    #[IgnoreDeprecations]
    public function transientPropertiesWithoutGetterAreSkippedDuringValidation(): void
    {
        $this->expectUserDeprecationMessageMatches('/ModelWithTransientProperty::\$transientRelation.*#\[IgnoreValidation\]/');

        $subject = $this->getAccessibleMock(
            ValidatorResolver::class,
            null,
            [$this->get(ReflectionService::class)]
        );

        // This should not throw an exception for the transient property without a getter
        $subject->getBaseValidatorConjunction(ModelWithTransientProperty::class);

        $baseValidatorConjunctions = $subject->_get('baseValidatorConjunctions');
        self::assertIsArray($baseValidatorConjunctions);
        self::assertArrayHasKey(ModelWithTransientProperty::class, $baseValidatorConjunctions);

        $conjunctionValidator = $baseValidatorConjunctions[ModelWithTransientProperty::class];
        self::assertInstanceOf(ConjunctionValidator::class, $conjunctionValidator);

        // There should be no validators added since there are no #[Validate] attributes
        // and the transient property should be skipped
        $baseValidators = $conjunctionValidator->getValidators();
        self::assertCount(0, $baseValidators);

        // Also verify that validation can be executed without throwing an exception
        $model = new ModelWithTransientProperty();
        $model->setTitle('test');
        $result = $conjunctionValidator->validate($model);
        self::assertFalse($result->hasErrors());
    }

    /**
     * A model-typed property without accessors that is marked with #[IgnoreValidation] gets
     * no validator and does not make the resolver throw.
     */
    #[Test]
    public function propertyWithIgnoreValidationGetsNoAutoGeneratedValidator(): void
    {
        // Given: a model with a validated string property and an ignored model-typed property without accessors
        $subject = $this->get(ValidatorResolver::class);

        // When: the base validator conjunction of the model is built
        $conjunction = $subject->getBaseValidatorConjunction(ModelWithIgnoredValidationProperty::class);

        // Then: only the validated string property has a validator
        $validatorClassNamesByProperty = [];
        foreach ($conjunction->getValidators() as $objectValidator) {
            self::assertInstanceOf(GenericObjectValidator::class, $objectValidator);
            foreach ($objectValidator->getPropertyValidators() as $propertyName => $propertyValidators) {
                foreach ($propertyValidators as $propertyValidator) {
                    $validatorClassNamesByProperty[$propertyName][] = $propertyValidator::class;
                }
            }
        }
        self::assertSame(['title' => [NotEmptyValidator::class]], $validatorClassNamesByProperty);
    }

    /**
     * #[IgnoreValidation] on a property also suppresses validators declared via #[Validate].
     */
    #[Test]
    public function propertyWithIgnoreValidationGetsNoExplicitValidator(): void
    {
        // Given: a model with two string properties, both with #[Validate], one also with #[IgnoreValidation]
        $subject = $this->get(ValidatorResolver::class);

        // When: the base validator conjunction of the model is built
        $conjunction = $subject->getBaseValidatorConjunction(ModelWithIgnoredValidationAndValidateProperty::class);

        // Then: only the property without #[IgnoreValidation] has a validator
        $validatorClassNamesByProperty = [];
        foreach ($conjunction->getValidators() as $objectValidator) {
            self::assertInstanceOf(GenericObjectValidator::class, $objectValidator);
            foreach ($objectValidator->getPropertyValidators() as $propertyName => $propertyValidators) {
                foreach ($propertyValidators as $propertyValidator) {
                    $validatorClassNamesByProperty[$propertyName][] = $propertyValidator::class;
                }
            }
        }
        self::assertSame(['title' => [NotEmptyValidator::class]], $validatorClassNamesByProperty);
    }

    /**
     * A property with both #[Transient] and #[IgnoreValidation] is skipped without a deprecation.
     */
    #[Test]
    public function transientPropertyWithIgnoreValidationIsSkippedWithoutDeprecation(): void
    {
        // Given: a model with a validated string property and a transient, ignored model-typed property without accessors
        $subject = $this->get(ValidatorResolver::class);

        // When: the base validator conjunction of the model is built
        $conjunction = $subject->getBaseValidatorConjunction(ModelWithTransientAndIgnoredValidationProperty::class);

        // Then: only the string property has a validator and no deprecation was triggered
        $validatorClassNamesByProperty = [];
        foreach ($conjunction->getValidators() as $objectValidator) {
            self::assertInstanceOf(GenericObjectValidator::class, $objectValidator);
            foreach ($objectValidator->getPropertyValidators() as $propertyName => $propertyValidators) {
                foreach ($propertyValidators as $propertyValidator) {
                    $validatorClassNamesByProperty[$propertyName][] = $propertyValidator::class;
                }
            }
        }
        self::assertSame(['title' => [NotEmptyValidator::class]], $validatorClassNamesByProperty);
    }

    /**
     * A #[Transient] property typed as a singleton class never gets an auto-generated validator,
     * so #[Transient] changes nothing and no deprecation is triggered.
     */
    #[Test]
    public function transientSingletonPropertyTriggersNoDeprecation(): void
    {
        // Given: a model with a validated string property and a transient property typed as a singleton class
        $subject = $this->get(ValidatorResolver::class);

        // When: the base validator conjunction of the model is built
        $conjunction = $subject->getBaseValidatorConjunction(ModelWithTransientSingletonProperty::class);

        // Then: only the string property has a validator and no deprecation was triggered
        $validatorClassNamesByProperty = [];
        foreach ($conjunction->getValidators() as $objectValidator) {
            self::assertInstanceOf(GenericObjectValidator::class, $objectValidator);
            foreach ($objectValidator->getPropertyValidators() as $propertyName => $propertyValidators) {
                foreach ($propertyValidators as $propertyValidator) {
                    $validatorClassNamesByProperty[$propertyName][] = $propertyValidator::class;
                }
            }
        }
        self::assertSame(['title' => [NotEmptyValidator::class]], $validatorClassNamesByProperty);
    }

    /**
     * A #[Transient] collection property would get a collection validator without the
     * attribute, so the skip is reported as deprecated.
     */
    #[Test]
    #[IgnoreDeprecations]
    public function transientCollectionPropertyIsSkippedWithDeprecation(): void
    {
        $this->expectUserDeprecationMessageMatches('/ModelWithTransientCollectionProperty::\$transientCollection.*#\[IgnoreValidation\]/');

        // Given: a model with a validated string property and a transient collection property of models
        $subject = $this->get(ValidatorResolver::class);

        // When: the base validator conjunction of the model is built
        $conjunction = $subject->getBaseValidatorConjunction(ModelWithTransientCollectionProperty::class);

        // Then: only the string property has a validator and the deprecation was triggered
        $validatorClassNamesByProperty = [];
        foreach ($conjunction->getValidators() as $objectValidator) {
            self::assertInstanceOf(GenericObjectValidator::class, $objectValidator);
            foreach ($objectValidator->getPropertyValidators() as $propertyName => $propertyValidators) {
                foreach ($propertyValidators as $propertyValidator) {
                    $validatorClassNamesByProperty[$propertyName][] = $propertyValidator::class;
                }
            }
        }
        self::assertSame(['title' => [NotEmptyValidator::class]], $validatorClassNamesByProperty);
    }

    public static function resourceClassesDataProvider(): \Generator
    {
        yield 'Extbase file reference' => [FileReference::class];
        yield 'Extbase file' => [File::class];
        yield 'Extbase folder' => [Folder::class];
        yield 'core file reference' => [CoreFileReference::class];
        yield 'core file' => [CoreFile::class];
        yield 'core folder' => [CoreFolder::class];
    }

    #[DataProvider('resourceClassesDataProvider')]
    #[Test]
    public function resourceClassesGetNoBaseValidators(string $className): void
    {
        $subject = $this->get(ValidatorResolver::class);

        $conjunction = $subject->getBaseValidatorConjunction($className);

        self::assertCount(0, $conjunction);
    }

    #[Test]
    public function validatingAFileModelWithAnOriginalResourceSucceeds(): void
    {
        $fileModel = new File();
        $fileModel->setOriginalResource($this->createCoreFile());
        $subject = $this->get(ValidatorResolver::class);

        $result = $subject->getBaseValidatorConjunction(File::class)->validate($fileModel);

        self::assertFalse($result->hasErrors());
    }

    #[Test]
    public function validatingACollectionOfCoreFilesSucceeds(): void
    {
        $model = new ModelWithCoreFileCollectionProperty();
        $model->addFile($this->createCoreFile());
        $subject = $this->get(ValidatorResolver::class);

        $result = $subject->getBaseValidatorConjunction(ModelWithCoreFileCollectionProperty::class)->validate($model);

        self::assertFalse($result->hasErrors());
    }

    #[Test]
    public function modelWithOnlyACollectionOfCoreFilesHasNoBaseValidators(): void
    {
        $subject = $this->get(ValidatorResolver::class);

        self::assertCount(0, $subject->getBaseValidatorConjunction(ModelWithCoreFileCollectionProperty::class));
    }

    private function createCoreFile(): CoreFile
    {
        $storage = new ResourceStorage(self::createStub(DriverInterface::class), ['identifier' => 1]);
        return new CoreFile(['identifier' => '/file.txt', 'name' => 'file.txt'], $storage);
    }

    private function assertErrorObjectsAreSame(array $expectedErrorResults, array $results): void
    {
        self::assertCount(count($expectedErrorResults), $results);
        /** @var Result $expectedErrorResult */
        foreach ($expectedErrorResults as $resultIndex => $expectedErrorResult) {
            self::assertSame($expectedErrorResult->hasErrors(), $results[$resultIndex]->hasErrors());
            if (!$expectedErrorResult->hasErrors()) {
                continue;
            }

            $resultErrors = $results[$resultIndex]->getErrors();
            $expectedErrors = $expectedErrorResult->getErrors();
            self::assertCount(count($expectedErrors), $resultErrors);
            foreach ($expectedErrors as $errorIndex => $error) {
                $msgExpected = sprintf($error->getMessage(), ...$error->getArguments());
                $msgActual = sprintf($resultErrors[$errorIndex]->getMessage(), ...$resultErrors[$errorIndex]->getArguments());
                self::assertSame($msgExpected, $msgActual);
            }
        }
    }
}
