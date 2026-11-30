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

namespace TYPO3Tests\TestValidators\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use TYPO3Tests\TestValidators\Validation\ForbiddenWordList;

/**
 * Fixture constraint validator with a constructor dependency.
 */
final class ForbiddenWordValidator extends ConstraintValidator
{
    public function __construct(private readonly ForbiddenWordList $forbiddenWordList) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        assert($constraint instanceof ForbiddenWord);

        foreach ($this->forbiddenWordList->getWords() as $word) {
            if (str_contains((string)$value, $word)) {
                $this->context->buildViolation($constraint->message)
                    ->setParameter('{{ word }}', $word)
                    ->addViolation();
            }
        }
    }
}
