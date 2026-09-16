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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Tests\Unit\Validation\Validator\Fixture\AbstractValidatorClass;
use TYPO3\CMS\Extbase\Tests\Unit\Validation\Validator\Fixture\CallbackValidator;
use TYPO3\CMS\Extbase\Validation\Exception\InvalidValidationOptionsException;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AbstractValidatorTest extends UnitTestCase
{
    #[Test]
    public function validatorAcceptsSupportedOptions(): void
    {
        $inputOptions = [
            'requiredOption' => 666,
            'demoOption' => 42,
        ];
        $expectedOptions = $inputOptions;
        $validator = new AbstractValidatorClass();
        $validator->setOptions($inputOptions);
        self::assertSame($expectedOptions, $validator->getOptions());
    }

    #[Test]
    public function validatorHasDefaultOptions(): void
    {
        $inputOptions = ['requiredOption' => 666];
        $expectedOptions = [
            'requiredOption' => 666,
            'demoOption' => PHP_INT_MAX,
        ];
        $validator = new AbstractValidatorClass();
        $validator->setOptions($inputOptions);
        self::assertSame($expectedOptions, $validator->getOptions());
    }

    #[Test]
    public function validatorThrowsExceptionOnNotSupportedOptions(): void
    {
        $inputOptions = ['invalidoption' => 42];
        $this->expectException(InvalidValidationOptionsException::class);
        $this->expectExceptionCode(1379981890);
        $validator = new AbstractValidatorClass();
        $validator->setOptions($inputOptions);
    }

    #[Test]
    public function validatorThrowsExceptionOnMissingRequiredOptions(): void
    {
        $inputOptions = [];
        $this->expectException(InvalidValidationOptionsException::class);
        $this->expectExceptionCode(1379981891);
        $validator = new AbstractValidatorClass();
        $validator->setOptions($inputOptions);
    }

    #[Test]
    public function validateKeepsResultOfLatestCallBetweenCalls(): void
    {
        $validator = new CallbackValidator(static function (): void {});

        $validator->validate('first');
        $second = $validator->validate('second');

        self::assertSame($second, $validator->currentResult());
    }

    #[Test]
    public function validateDoesNotKeepResultOfAbortedCall(): void
    {
        $calls = 0;
        $validator = new CallbackValidator(static function () use (&$calls): void {
            if ($calls++ === 0) {
                throw new \RuntimeException('aborted', 1762198113);
            }
        });

        try {
            $validator->validate('first');
        } catch (\RuntimeException) {
        }
        $second = $validator->validate('second');

        self::assertSame($second, $validator->currentResult());
    }
}
