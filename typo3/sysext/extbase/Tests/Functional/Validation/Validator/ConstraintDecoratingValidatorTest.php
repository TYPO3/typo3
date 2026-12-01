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
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\EqualTo;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Validation\ConstraintViolationTranslator;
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
     * The message of a Symfony constraint is translated into the language of the current frontend request.
     */
    #[Test]
    public function validateTranslatesConstraintMessageByRequestLanguage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/x'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        try {
            $result = $subject->validate(str_repeat('a', 81));
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'Diese Zeichenkette ist zu lang. Sie sollte höchstens 80 Zeichen haben.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * The singular plural form of a Symfony message is chosen and translated into the request language.
     */
    #[Test]
    public function validateTranslatesSingularConstraintMessageByRequestLanguage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/x'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 1));

        // When
        try {
            $result = $subject->validate('ab');
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'Diese Zeichenkette ist zu lang. Sie sollte höchstens 1 Zeichen haben.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * The message of a Count constraint is translated into the request language, with the limit replaced.
     */
    #[Test]
    public function validateTranslatesCountConstraintMessageByRequestLanguage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/x'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Count(max: 1));

        // When
        try {
            $result = $subject->validate(['a', 'b']);
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'Diese Sammlung sollte 1 oder weniger Elemente beinhalten.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * The message of a Symfony constraint stays English for an English frontend request.
     */
    #[Test]
    public function validateKeepsEnglishConstraintMessageForEnglishRequest(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'en-US', new Uri('/x'), ['typo3Language' => 'default']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        try {
            $result = $subject->validate(str_repeat('a', 81));
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'This value is too long. It should have 80 characters or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * A regional locale without its own Symfony catalog falls back to the catalog of its language.
     */
    #[Test]
    public function validateFallsBackToLanguageCatalogForRegionalLocale(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-AT', new Uri('/x'), ['typo3Language' => 'de_AT']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        try {
            $result = $subject->validate(str_repeat('a', 81));
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'Diese Zeichenkette ist zu lang. Sie sollte höchstens 80 Zeichen haben.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * A locale known to TYPO3 but without a Symfony validator catalog (Korean) falls back to English.
     */
    #[Test]
    public function validateFallsBackToEnglishIfLocaleHasNoSymfonyCatalog(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'ko-KR', new Uri('/x'), ['typo3Language' => 'ko']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        try {
            $result = $subject->validate(str_repeat('a', 81));
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'This value is too long. It should have 80 characters or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * A label reference decides the message, not the Symfony catalog, even for a German request. The fixture has no German file, so the English fixture text is expected.
     */
    #[Test]
    public function validateLabelReferenceWinsOverRequestLanguage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/x'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Regex('/^[A-Z]+$/', 'test_validators.messages:validator.regex.message'));

        // When
        try {
            $result = $subject->validate('foo');
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame(
            'The value "foo" does not match the expected pattern /^[A-Z]+$/.',
            $result->getErrors()[0]->getMessage(),
        );
        self::assertSame(['"foo"', '/^[A-Z]+$/'], $result->getErrors()[0]->getArguments());
    }

    /**
     * Without a request and a backend user the message of a Symfony constraint is English.
     */
    #[Test]
    public function validateKeepsEnglishConstraintMessageWithoutRequest(): void
    {
        // Given
        unset($GLOBALS['TYPO3_REQUEST']);
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        $result = $subject->validate(str_repeat('a', 81));

        // Then
        self::assertSame(
            'This value is too long. It should have 80 characters or less.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * Without a request the message of a Symfony constraint is translated into the language of the backend user.
     */
    #[Test]
    public function validateTranslatesConstraintMessageByBackendUserLanguageWithoutRequest(): void
    {
        // Given
        unset($GLOBALS['TYPO3_REQUEST']);
        $backendUser = new BackendUserAuthentication();
        $backendUser->user = ['lang' => 'de'];
        $GLOBALS['BE_USER'] = $backendUser;
        $subject = new ConstraintDecoratingValidator(new Length(max: 80));

        // When
        try {
            $result = $subject->validate(str_repeat('a', 81));
        } finally {
            unset($GLOBALS['BE_USER']);
        }

        // Then
        self::assertSame(
            'Diese Zeichenkette ist zu lang. Sie sollte höchstens 80 Zeichen haben.',
            $result->getErrors()[0]->getMessage(),
        );
    }

    /**
     * A percent sign in a value inserted into the translated message is neither dropped nor interpreted as a format specifier.
     */
    #[Test]
    public function validateKeepsPercentSignInInsertedValueForTranslatedConstraintMessage(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/de'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new EqualTo(value: '100%'));

        // When
        try {
            $result = $subject->validate('abc');
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame('Dieser Wert sollte gleich "100%" sein.', $result->getErrors()[0]->getMessage());
        self::assertSame('Dieser Wert sollte gleich "100%" sein.', $result->getErrors()[0]->render());
        self::assertSame([], $result->getErrors()[0]->getArguments());
    }

    /**
     * A custom message of a constraint is not translated for a German request, but its placeholders are replaced.
     */
    #[Test]
    public function validateKeepsCustomConstraintMessageUntranslatedForGermanRequest(): void
    {
        // Given
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest()
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('language', new SiteLanguage(1, 'de-DE', new Uri('/de'), ['typo3Language' => 'de']));
        $subject = new ConstraintDecoratingValidator(new Length(max: 3, maxMessage: 'Too long, max {{ limit }}.'));

        // When
        try {
            $result = $subject->validate('abcd');
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }

        // Then
        self::assertSame('Too long, max 3.', $result->getErrors()[0]->getMessage());
    }

    /**
     * The translator of constraint violations is shared, so every validator works with the same instance.
     */
    #[Test]
    public function constraintViolationTranslatorIsSharedInstance(): void
    {
        // Given
        $class = ConstraintViolationTranslator::class;

        // When
        $first = GeneralUtility::makeInstance($class);
        $second = GeneralUtility::makeInstance($class);

        // Then
        self::assertSame($first, $second);
    }
}
