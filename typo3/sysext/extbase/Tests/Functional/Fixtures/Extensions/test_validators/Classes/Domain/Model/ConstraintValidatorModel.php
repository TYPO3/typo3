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

namespace TYPO3Tests\TestValidators\Domain\Model;

use Symfony\Component\Validator\Constraints as Assert;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3Tests\TestValidators\Validation\Constraint\ExcludedWord;
use TYPO3Tests\TestValidators\Validation\Constraint\ForbiddenWord;

/**
 * Fixture model using constraints that are resolved through the container.
 */
class ConstraintValidatorModel extends AbstractEntity
{
    #[ForbiddenWord]
    public string $title = '';

    #[Assert\Expression('value !== "forbidden"', message: 'The value must not be "forbidden".')]
    public string $subtitle = '';

    #[ExcludedWord]
    public string $note = '';

    #[Assert\NotBlank(message: 'The value must not be blank.')]
    public string $required = 'filled';
}
