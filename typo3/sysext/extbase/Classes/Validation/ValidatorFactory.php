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

namespace TYPO3\CMS\Extbase\Validation;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\Validator\ContainerConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Builds the Symfony validator, resolving constraint validators from the container.
 * Constraint validators are tagged with "extbase.constraint_validator" through autoconfiguration.
 *
 * @internal
 */
final readonly class ValidatorFactory
{
    public function __construct(
        #[AutowireLocator('extbase.constraint_validator')]
        private ContainerInterface $constraintValidators,
    ) {}

    public function create(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ContainerConstraintValidatorFactory($this->constraintValidators))
            ->getValidator();
    }
}
