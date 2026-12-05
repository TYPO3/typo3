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

namespace TYPO3\CMS\Core\Tests\Unit\DataHandling\SoftReference;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceParserResult;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SoftReferenceParserResultTest extends UnitTestCase
{
    public static function getSoftReferencesCreatesObjectsFromMatchedElementsDataProvider(): \Generator
    {
        yield 'record' => [
            ['matchString' => 't3://page?uid=42', 'subst' => ['type' => 'db', 'recordRef' => 'pages:42', 'tokenID' => 'abc', 'tokenValue' => '42']],
            new SoftReference('t3://page?uid=42', SoftReferenceSubstitution::forRecord('abc', '42', 'pages', 42)),
        ];
        yield 'value' => [
            ['matchString' => 'foo@example.org', 'subst' => ['type' => 'string', 'tokenID' => 'abc', 'tokenValue' => 'foo@example.org']],
            new SoftReference('foo@example.org', SoftReferenceSubstitution::forValue('abc', 'foo@example.org')),
        ];
        yield 'value with title and description' => [
            ['matchString' => 'foo', 'subst' => ['type' => 'string', 'tokenID' => 'abc', 'tokenValue' => 'foo', 'title' => 'A title', 'description' => 'A description']],
            new SoftReference('foo', SoftReferenceSubstitution::forValue('abc', 'foo', '', 'A title', 'A description')),
        ];
        yield 'external is a value' => [
            ['matchString' => 'https://example.org', 'subst' => ['type' => 'external', 'tokenID' => 'abc', 'tokenValue' => 'https://example.org']],
            new SoftReference('https://example.org', SoftReferenceSubstitution::forValue('abc', 'https://example.org')),
        ];
        yield 'unknown substitution type' => [
            ['matchString' => 'foo', 'subst' => ['type' => 'file', 'tokenID' => 'abc', 'tokenValue' => 'foo']],
            new SoftReference('foo'),
        ];
        yield 'record without uid' => [
            ['matchString' => 'foo', 'subst' => ['type' => 'db', 'recordRef' => 'pages', 'tokenID' => 'abc', 'tokenValue' => 'foo']],
            new SoftReference('foo'),
        ];
        yield 'match without substitution' => [
            ['matchString' => 'EXT:core/Resources/Public/Icons/Extension.svg'],
            new SoftReference('EXT:core/Resources/Public/Icons/Extension.svg'),
        ];
        yield 'error' => [
            ['matchString' => 'foo', 'error' => 'Couldn\'t decide typolink mode.'],
            new SoftReference('foo', null, 'Couldn\'t decide typolink mode.'),
        ];
    }

    #[IgnoreDeprecations]
    #[DataProvider('getSoftReferencesCreatesObjectsFromMatchedElementsDataProvider')]
    #[Test]
    public function getSoftReferencesCreatesObjectsFromMatchedElements(array $element, SoftReference $expected): void
    {
        $subject = SoftReferenceParserResult::create('{softref:abc}', ['abc:0' => $element]);
        self::assertEquals(['abc:0' => $expected], $subject->getSoftReferences());
    }

    #[Test]
    public function fromSoftReferencesProvidesMatchedElements(): void
    {
        $subject = SoftReferenceParserResult::fromSoftReferences(
            '{softref:abc}#{softref:def}',
            [
                'abc:0' => new SoftReference('t3://page?uid=42#13', SoftReferenceSubstitution::forRecord('abc', '42', 'pages', 42)),
                'def:0' => new SoftReference('Anchor Content Element: 13', SoftReferenceSubstitution::forRecord('def', '13', 'tt_content', 13)),
                'ghi:1' => new SoftReference('foo', SoftReferenceSubstitution::forValue('ghi', 'foo', '', 'A title')),
                'jkl:2' => new SoftReference('bar', null, 'An error'),
            ]
        );
        self::assertTrue($subject->hasMatched());
        self::assertSame('{softref:abc}#{softref:def}', $subject->getContent());
        self::assertSame(
            [
                'abc:0' => ['matchString' => 't3://page?uid=42#13', 'subst' => ['type' => 'db', 'recordRef' => 'pages:42', 'tokenID' => 'abc', 'tokenValue' => '42']],
                'def:0' => ['matchString' => 'Anchor Content Element: 13', 'subst' => ['type' => 'db', 'recordRef' => 'tt_content:13', 'tokenID' => 'def', 'tokenValue' => '13']],
                'ghi:1' => ['matchString' => 'foo', 'subst' => ['type' => 'string', 'tokenID' => 'ghi', 'tokenValue' => 'foo', 'title' => 'A title']],
                'jkl:2' => ['matchString' => 'bar', 'error' => 'An error'],
            ],
            $subject->toArray()
        );
    }

    #[Test]
    public function fromSoftReferencesWithoutSoftReferencesHasNoMatches(): void
    {
        $subject = SoftReferenceParserResult::fromSoftReferences('foo', []);
        self::assertFalse($subject->hasMatched());
        self::assertFalse($subject->hasContent());
        self::assertSame([], $subject->getSoftReferences());
    }
}
