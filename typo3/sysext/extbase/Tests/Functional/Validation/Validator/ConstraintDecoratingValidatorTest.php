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

namespace TYPO3\CMS\Extbase\Tests\Functional\Validation\Validator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Validator\Constraints\Blank;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Validation\Validator\ConstraintDecoratingValidator;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConstraintDecoratingValidatorTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/test_validators',
    ];

    protected bool $initializeDatabase = false;

    private ConstraintDecoratingValidator $subject;

    public function setUp(): void
    {
        parent::setUp();

        $this->subject = new ConstraintDecoratingValidator(
            new Blank(message: 'The value {{ value }} is not blank.'),
        );
    }

    #[Test]
    public function validateReturnsEmptyResultIfConstraintWasNotViolated(): void
    {
        self::assertEquals(
            new Result(),
            $this->subject->validate(''),
        );
    }

    /**
     * @return \Generator<string, array{string, string, list<string>}>
     */
    public static function validateReturnsResultWithConstraintViolationsAsErrorsDataProvider(): \Generator
    {
        yield 'message without placeholders' => [
            'The value does not match the expected pattern.',
            'The value does not match the expected pattern.',
            [],
        ];
        yield 'message with named placeholders' => [
            'The value {{ value }} does not match the expected pattern {{ pattern }}.',
            'The value "foo" does not match the expected pattern /^[A-Z]+$/.',
            [],
        ];
        yield 'message with short sprintf placeholders' => [
            'The value %s does not match the expected pattern %s.',
            'The value %s does not match the expected pattern %s.',
            [],
        ];
        yield 'message with long sprintf placeholders' => [
            'The value %1$s does not match the expected pattern %2$s.',
            'The value %1$s does not match the expected pattern %2$s.',
            [],
        ];
        yield 'message with LLL: syntax' => [
            'LLL:EXT:test_validators/Resources/Private/Language/locallang.xlf:validator.regex.message',
            'The value "foo" does not match the expected pattern /^[A-Z]+$/.',
            ['"foo"', '/^[A-Z]+$/'],
        ];
        yield 'message with translation domain syntax' => [
            'test_validators.messages:validator.regex.message',
            'The value "foo" does not match the expected pattern /^[A-Z]+$/.',
            ['"foo"', '/^[A-Z]+$/'],
        ];
    }

    #[DataProvider('validateReturnsResultWithConstraintViolationsAsErrorsDataProvider')]
    #[Test]
    public function validateReturnsResultWithConstraintViolationsAsErrors(string $message, string $expectedError, array $expectedArguments): void
    {
        $subject = new ConstraintDecoratingValidator(new Regex('/^[A-Z]+$/', $message));

        $expected = new Result();
        $expected->addError(new Error($expectedError, 3851940642, $expectedArguments));

        self::assertEquals($expected, $subject->validate('foo'));
    }

    /**
     * The singular plural form of a Symfony message is chosen and its placeholders are replaced.
     */
    #[Test]
    public function validateUsesSingularPluralFormOfConstraintMessage(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(new Length(max: 1));

        // When
        $result = $subject->validate('ab');

        // Then
        self::assertSame(
            'This value is too long. It should have 1 character or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * The plural form of a Symfony message is chosen and its placeholders are replaced.
     */
    #[Test]
    public function validateUsesPluralFormOfConstraintMessage(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(new Length(max: 10));

        // When
        $result = $subject->validate('abcdefghijk');

        // Then
        self::assertSame(
            'This value is too long. It should have 10 characters or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * Rendering an error yields the same text as its message for pluralized Symfony messages.
     */
    #[Test]
    public function validateRendersPluralFormOfConstraintMessage(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(new Length(max: 10));

        // When
        $result = $subject->validate('abcdefghijk');

        // Then
        self::assertSame(
            'This value is too long. It should have 10 characters or less.',
            $result->getErrors()[0]->render(),
        );
    }

    /**
     * Placeholders of a Symfony message without plural forms are replaced with the constraint values.
     */
    #[Test]
    public function validateReplacesPlaceholdersOfConstraintMessageWithoutPlural(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(new Range(min: 1, max: 5));

        // When
        $result = $subject->validate(7);

        // Then
        self::assertSame(
            'This value should be between 1 and 5.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * A literal percent sign in a custom message is neither dropped nor interpreted as a format specifier.
     */
    #[Test]
    public function validateKeepsLiteralPercentSignInConstraintMessage(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(
            new Regex('/^[A-Z]+$/', 'Only 100% uppercase letters are allowed.'),
        );

        // When
        $result = $subject->validate('foo');

        // Then
        self::assertSame('Only 100% uppercase letters are allowed.', $result->getErrors()[0]->getMessage());
        self::assertSame('Only 100% uppercase letters are allowed.', $result->getErrors()[0]->render());
    }

    /**
     * A percent sign inside an inserted value is neither dropped nor interpreted as a format specifier.
     */
    #[Test]
    public function validateKeepsPercentSignInInsertedValue(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(
            new Regex('/^[A-Z]+$/', 'The value {{ value }} is invalid.'),
        );

        // When
        $result = $subject->validate('a% b');

        // Then
        self::assertSame('The value "a% b" is invalid.', $result->getErrors()[0]->getMessage());
        self::assertSame('The value "a% b" is invalid.', $result->getErrors()[0]->render());
    }

    /**
     * A literal pipe character in a custom message without plural forms is not treated as a plural separator.
     */
    #[Test]
    public function validateKeepsPipeCharacterInConstraintMessage(): void
    {
        // Given
        $subject = new ConstraintDecoratingValidator(
            new Regex('/^[A-Z]+$/', 'Use A|B only.'),
        );

        // When
        $result = $subject->validate('foo');

        // Then
        self::assertSame('Use A|B only.', $result->getErrors()[0]->getMessage());
        self::assertSame('Use A|B only.', $result->getErrors()[0]->render());
    }

    /**
     * The message of a Symfony constraint stays English regardless of the language of the current request.
     */
    #[Test]
    public function validateDoesNotTranslateConstraintMessageByRequestLanguage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/de'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 10));

        // When
        try {
            $result = $subject->validate('abcdefghijk');
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'This value is too long. It should have 10 characters or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }
}
