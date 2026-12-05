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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReference;
use TYPO3\CMS\Core\DataHandling\SoftReference\SoftReferenceSubstitution;
use TYPO3\CMS\Core\DataHandling\SoftReference\TokenizedContent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TokenizedContentTest extends UnitTestCase
{
    private function createSubject(): TokenizedContent
    {
        return new TokenizedContent(
            '<a href="t3://page?uid={softref:abc}#{softref:def}">Page</a> <a href="{softref:ghi}">Shop</a> {softref:jkl}',
            [
                'abc:1' => new SoftReference('t3://page?uid=42#13', SoftReferenceSubstitution::forRecord('abc', '42', 'pages', 42)),
                'def:1' => new SoftReference('Anchor Content Element: 13', SoftReferenceSubstitution::forRecord('def', '13', 'tt_content', 13)),
                3 => ['matchString' => 't3://shop?uid=7', 'subst' => ['type' => 'shop', 'tokenID' => 'ghi', 'tokenValue' => 't3://shop?uid=7']],
                5 => new SoftReference('EXT:core/Resources/Public/Icons/Extension.svg'),
                7 => ['matchString' => 'foo@example.org', 'subst' => ['type' => 'string', 'tokenID' => 'jkl', 'tokenValue' => 'foo@example.org']],
            ]
        );
    }

    #[Test]
    public function substituteReplacesTokensByTheirTokenValue(): void
    {
        self::assertSame(
            '<a href="t3://page?uid=42#13">Page</a> <a href="t3://shop?uid=7">Shop</a> foo@example.org',
            $this->createSubject()->substitute()
        );
    }

    #[Test]
    public function substituteReplacesTokensByGivenValues(): void
    {
        self::assertSame(
            '<a href="t3://page?uid=2#13">Page</a> <a href="t3://shop?uid=7">Shop</a> ',
            $this->createSubject()->substitute(['abc' => '2', 'jkl' => ''])
        );
    }

    #[Test]
    public function containsTokensDetectsRemainingTokens(): void
    {
        self::assertTrue(TokenizedContent::containsTokens('foo {softref:abc} bar'));
        self::assertFalse(TokenizedContent::containsTokens($this->createSubject()->substitute()));
    }
}
