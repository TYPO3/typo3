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

namespace TYPO3\CMS\Extbase\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Notice;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Error\Warning;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ResultTest extends UnitTestCase
{
    private Result $result;

    protected function setUp(): void
    {
        parent::setUp();
        $this->result = new Result();
    }

    public static function dataTypes(): array
    {
        return [
            ['Error', 'Errors'],
            ['Warning', 'Warnings'],
            ['Notice', 'Notices'],
        ];
    }

    private function createMessage(string $type): Error|Warning|Notice
    {
        $className = 'TYPO3\\CMS\\Extbase\\Error\\' . $type;
        return new $className('Dummy Message', 1767807832);
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function addedMessagesShouldBeRetrievableAgain(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->{$addMethodName}($message);
        $getterMethodName = 'get' . $dataTypeInPlural;
        self::assertEquals([$message], $this->result->{$getterMethodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function getMessageShouldNotBeRecursive(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->forProperty('foo')->{$addMethodName}($message);
        $getterMethodName = 'get' . $dataTypeInPlural;
        self::assertEquals([], $this->result->{$getterMethodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function getFirstMessageShouldReturnFirstMessage(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message1 = $this->createMessage($dataTypeInSingular);
        $message2 = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->{$addMethodName}($message1);
        $this->result->{$addMethodName}($message2);
        $getterMethodName = 'getFirst' . $dataTypeInSingular;
        self::assertSame($message1, $this->result->{$getterMethodName}());
    }

    #[Test]
    public function forPropertyShouldReturnSubResult(): void
    {
        $container2 = $this->result->forProperty('foo.bar');
        self::assertSame($container2, $this->result->forProperty('foo')->forProperty('bar'));
    }

    #[Test]
    public function forPropertyWithEmptyStringShouldReturnSelf(): void
    {
        $container2 = $this->result->forProperty('');
        self::assertSame($container2, $this->result);
    }

    #[Test]
    public function forPropertyWithNullShouldReturnSelf(): void
    {
        $container2 = $this->result->forProperty(null);
        self::assertSame($container2, $this->result);
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function hasMessagesShouldReturnTrueIfTopLevelObjectHasMessages(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->{$addMethodName}($message);
        $methodName = 'has' . $dataTypeInPlural;
        self::assertTrue($this->result->{$methodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function hasMessagesShouldReturnTrueIfSubObjectHasErrors(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $addMethodName = 'add' . $dataTypeInSingular;
        $methodName = 'has' . $dataTypeInPlural;
        $message = $this->createMessage($dataTypeInSingular);
        $this->result->forProperty('foo.bar')->{$addMethodName}($message);
        self::assertTrue($this->result->{$methodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function hasMessagesShouldReturnFalseIfSubObjectHasNoErrors(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $methodName = 'has' . $dataTypeInPlural;
        $this->result->forProperty('foo.baz');
        $this->result->forProperty('foo.bar');
        self::assertFalse($this->result->{$methodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function getFlattenedMessagesShouldReturnAllSubMessages(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message1 = $this->createMessage($dataTypeInSingular);
        $message2 = $this->createMessage($dataTypeInSingular);
        $message3 = $this->createMessage($dataTypeInSingular);
        $message4 = $this->createMessage($dataTypeInSingular);
        $message5 = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->forProperty('foo.bar')->{$addMethodName}($message1);
        $this->result->forProperty('foo.baz')->{$addMethodName}($message2);
        $this->result->forProperty('foo')->{$addMethodName}($message3);
        $this->result->{$addMethodName}($message4);
        $this->result->{$addMethodName}($message5);
        $getMethodName = 'getFlattened' . $dataTypeInPlural;
        $expected = [
            '' => [$message4, $message5],
            'foo' => [$message3],
            'foo.bar' => [$message1],
            'foo.baz' => [$message2],
        ];
        self::assertEquals($expected, $this->result->{$getMethodName}());
    }

    #[DataProvider('dataTypes')]
    #[Test]
    #[IgnoreDeprecations]
    public function getFlattenedMessagesShouldNotContainEmptyResults(string $dataTypeInSingular, string $dataTypeInPlural): void
    {
        $message1 = $this->createMessage($dataTypeInSingular);
        $message2 = $this->createMessage($dataTypeInSingular);
        $addMethodName = 'add' . $dataTypeInSingular;
        $this->result->forProperty('foo.bar')->{$addMethodName}($message1);
        $this->result->forProperty('foo.baz')->{$addMethodName}($message2);
        $getMethodName = 'getFlattened' . $dataTypeInPlural;
        $expected = [
            'foo.bar' => [$message1],
            'foo.baz' => [$message2],
        ];
        self::assertEquals($expected, $this->result->{$getMethodName}());
    }

    #[Test]
    #[IgnoreDeprecations]
    public function mergeShouldMergeTwoResults(): void
    {
        $notice1 = $this->createMessage('Notice');
        $notice2 = $this->createMessage('Notice');
        $notice3 = $this->createMessage('Notice');
        $warning1 = $this->createMessage('Warning');
        $warning2 = $this->createMessage('Warning');
        $warning3 = $this->createMessage('Warning');
        $error1 = $this->createMessage('Error');
        $error2 = $this->createMessage('Error');
        $error3 = $this->createMessage('Error');
        $otherResult = new Result();
        $otherResult->addNotice($notice1);
        $otherResult->forProperty('foo.bar')->addNotice($notice2);
        $this->result->forProperty('foo')->addNotice($notice3);
        $otherResult->addWarning($warning1);
        $this->result->addWarning($warning2);
        $this->result->addWarning($warning3);
        $otherResult->forProperty('foo')->addError($error1);
        $otherResult->forProperty('foo')->addError($error2);
        $otherResult->addError($error3);
        $this->result->merge($otherResult);
        self::assertSame([$notice1], $this->result->getNotices(), 'Notices are not merged correctly without recursion');
        self::assertSame([$notice3], $this->result->forProperty('foo')->getNotices(), 'Original sub-notices are overridden.');
        self::assertSame([$notice2], $this->result->forProperty('foo')->forProperty('bar')->getNotices(), 'Sub-notices are not copied.');
        self::assertSame([$warning2, $warning3, $warning1], $this->result->getWarnings());
        self::assertSame([$error3], $this->result->getErrors());
        self::assertSame([$error1, $error2], $this->result->forProperty('foo')->getErrors());
    }

    #[Test]
    #[IgnoreDeprecations]
    public function getFirstReturnsFalseOnEmptyResult(): void
    {
        $subject = new Result();
        self::assertFalse($subject->getFirstError());
        self::assertFalse($subject->getFirstNotice());
        self::assertFalse($subject->getFirstWarning());
    }

    /**
     * Adding a warning is deprecated and reports the method name.
     */
    #[IgnoreDeprecations]
    #[Test]
    public function addWarningTriggersDeprecation(): void
    {
        // Given a result
        $result = new Result();

        // Then the deprecations of the class and of the method are reported
        $this->expectUserDeprecationMessage(
            'Class TYPO3\\CMS\\Extbase\\Error\\Warning is deprecated since TYPO3 v15.0 and will be removed in TYPO3 v16.0.'
            . ' TYPO3 Core never evaluates warnings or notices of a Result. Give feedback that'
            . ' must not fail validation directly, for example as a FlashMessage.'
        );
        $this->expectUserDeprecationMessage(
            'Method TYPO3\\CMS\\Extbase\\Error\\Result::addWarning() is deprecated since TYPO3 v15.0 and will be removed in TYPO3 v16.0.'
        );

        // When a warning is created and added
        $result->addWarning(new Warning('Warning', 1));
    }

    /**
     * Instantiating a notice is deprecated and reports the class name.
     */
    #[IgnoreDeprecations]
    #[Test]
    public function instantiatingNoticeTriggersDeprecation(): void
    {
        // Then the deprecation of the class is reported
        $this->expectUserDeprecationMessage(
            'Class TYPO3\\CMS\\Extbase\\Error\\Notice is deprecated since TYPO3 v15.0 and will be removed in TYPO3 v16.0.'
            . ' TYPO3 Core never evaluates warnings or notices of a Result. Give feedback that'
            . ' must not fail validation directly, for example as a FlashMessage.'
        );

        // When a notice is created
        new Notice('Notice', 1);
    }

    /**
     * Merging, flattening, checking and clearing results with errors only runs
     * without triggering the deprecations of the warning and notice API, which
     * proves that these Core code paths do not use it anymore.
     */
    #[Test]
    public function mergeFlattenAndClearWithErrorsDoNotTriggerWarningOrNoticeDeprecations(): void
    {
        // Given a result with errors on the root and on nested properties
        $result = new Result();
        $result->addError(new Error('Root error', 1));
        $result->forProperty('foo.bar')->addError(new Error('Nested error', 2));

        // And a second result with errors
        $otherResult = new Result();
        $otherResult->addError(new Error('Other root error', 3));
        $otherResult->forProperty('foo.bar')->addError(new Error('Other nested error', 4));
        $otherResult->forProperty('baz')->addError(new Error('Other baz error', 5));

        // When the results are merged and inspected
        $result->merge($otherResult);
        $hasMessages = $result->hasMessages();
        $flattened = [];
        foreach ($result->getFlattenedErrors() as $path => $errors) {
            foreach ($errors as $error) {
                $flattened[$path][] = $error->render();
            }
        }

        // Then all errors are available
        self::assertTrue($hasMessages);
        self::assertSame(
            [
                '' => ['Root error', 'Other root error'],
                'foo.bar' => ['Nested error', 'Other nested error'],
                'baz' => ['Other baz error'],
            ],
            $flattened
        );

        // When the result is cleared
        $result->clear();

        // Then no messages remain
        self::assertFalse($result->hasMessages());
    }
}
