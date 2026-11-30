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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestValidators\Domain\Model\ConstraintValidatorModel;

final class ConstraintValidatorServiceTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/test_validators',
    ];

    /**
     * A constraint validator registered as a service receives its constructor dependencies and uses them to report a violation for a forbidden value.
     */
    #[Test]
    public function constraintValidatorWithConstructorDependencyReportsViolationForForbiddenValue(): void
    {
        // Given a model whose constraint validator receives a service through its constructor
        $model = new ConstraintValidatorModel();
        $model->title = 'a secret title';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the word list of the injected service was used to build the message
        $errors = $result->forProperty('title')->getErrors();
        self::assertCount(1, $errors);
        self::assertSame('The word secret is forbidden.', $errors[0]->render());
    }

    /**
     * A constraint validator with constructor dependencies reports no violation for a value that is not forbidden.
     */
    #[Test]
    public function constraintValidatorWithConstructorDependencyAcceptsAllowedValue(): void
    {
        // Given a model with a value that is not on the word list of the injected service
        $model = new ConstraintValidatorModel();
        $model->title = 'a harmless title';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the property has no errors
        self::assertFalse($result->forProperty('title')->hasErrors());
    }

    /**
     * The Symfony Expression constraint finds its validator service and reports its message for a value that violates the expression.
     */
    #[Test]
    public function expressionConstraintReportsItsMessageForInvalidValue(): void
    {
        // Given a model with a value that violates the Expression constraint
        $model = new ConstraintValidatorModel();
        $model->subtitle = 'forbidden';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the message of the Expression constraint is reported
        $errors = $result->forProperty('subtitle')->getErrors();
        self::assertCount(1, $errors);
        self::assertSame('The value must not be "forbidden".', $errors[0]->render());
    }

    /**
     * The Symfony Expression constraint reports no violation for a value that satisfies the expression.
     */
    #[Test]
    public function expressionConstraintAcceptsValidValue(): void
    {
        // Given a model with a value that satisfies the Expression constraint
        $model = new ConstraintValidatorModel();
        $model->subtitle = 'allowed';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the property has no errors
        self::assertFalse($result->forProperty('subtitle')->hasErrors());
    }

    /**
     * A constraint validator excluded from the container is still instantiated without arguments and reports its violation.
     */
    #[Test]
    public function constraintValidatorExcludedFromContainerIsInstantiatedWithoutArguments(): void
    {
        // Given a model whose constraint validator is excluded from the container and has no constructor arguments
        $model = new ConstraintValidatorModel();
        $model->note = 'excluded';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the validator was instantiated and reports its message
        $errors = $result->forProperty('note')->getErrors();
        self::assertCount(1, $errors);
        self::assertSame('The value must not be "excluded".', $errors[0]->render());
    }

    /**
     * A Symfony constraint whose validator is not a service is still validated by instantiating the validator on demand.
     */
    #[Test]
    public function builtInConstraintWithoutServiceStillValidates(): void
    {
        // Given a model with a Symfony constraint whose validator is not registered as a service
        $model = new ConstraintValidatorModel();
        $model->required = '';
        $subject = $this->get(ValidatorResolver::class)->getBaseValidatorConjunction(ConstraintValidatorModel::class);

        // When the model is validated
        $result = $subject->validate($model);

        // Then the validator is instantiated on demand and reports the message
        $errors = $result->forProperty('required')->getErrors();
        self::assertCount(1, $errors);
        self::assertSame('The value must not be blank.', $errors[0]->render());
    }
}
