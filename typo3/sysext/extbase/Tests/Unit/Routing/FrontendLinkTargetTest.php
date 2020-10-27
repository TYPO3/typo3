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

namespace TYPO3\CMS\Extbase\Tests\Unit\Routing;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\Routing\FrontendLinkTarget;

final class FrontendLinkTargetTest extends TestCase
{
    #[Test]
    public function constructorSetsPageId(): void
    {
        $pageId = 1;

        $linkTarget = new FrontendLinkTarget($pageId);
        self::assertSame($pageId, $linkTarget->getPageId());
    }

    #[Test]
    public function defaultValues(): void
    {
        $linkTarget = new FrontendLinkTarget(1);
        self::assertSame(0, $linkTarget->getPageType());
        self::assertNull($linkTarget->getLanguage());
        self::assertSame([], $linkTarget->getArguments());
        self::assertNull($linkTarget->getFragment());
        self::assertNull($linkTarget->getScheme());
        self::assertSame('', $linkTarget->getFormat());
    }

    #[Test]
    public function withPageId(): void
    {
        $expected = 2;

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withPageId($expected)->getPageId()
        );
    }

    #[Test]
    public function withPageType(): void
    {
        $expected = 1;

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withPageType($expected)->getPageType()
        );
    }

    #[Test]
    public function withLanguage(): void
    {
        $expected = 1;

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withLanguage($expected)->getLanguage()
        );
    }

    #[Test]
    public function withoutLanguage(): void
    {
        self::assertNull(
            new FrontendLinkTarget(1)
                ->withLanguage(1)
                ->withoutLanguage()
                ->getLanguage()
        );
    }

    #[Test]
    public function withAddedArgument(): void
    {
        self::assertSame(
            ['foo'],
            new FrontendLinkTarget(1)
                ->withAddedArgument('0', 'foo')
                ->getArguments()
        );
    }

    #[Test]
    public function withAddedArgumentDoesNotMutateObject(): void
    {
        $linkTarget = new FrontendLinkTarget(1);
        $clone = $linkTarget->withAddedArgument('foo', 'bar');

        self::assertNotSame($linkTarget, $clone);
        self::assertSame([], $linkTarget->getArguments());
        self::assertSame(['foo' => 'bar'], $clone->getArguments());
    }

    #[Test]
    public function withArgumentAddedCannotOverrideExistingArgument(): void
    {
        $this->expectExceptionCode(1604143203);
        $this->expectExceptionMessage('Argument foo is already set and cannot be overridden. Use withArgument() instead');

        (void)new FrontendLinkTarget(1)
            ->withAddedArgument('foo', 'bar')
            ->withAddedArgument('foo', 'qux');
    }

    #[Test]
    public function withArgumentClonesObject(): void
    {
        $linkTarget = new FrontendLinkTarget(1);
        self::assertNotSame($linkTarget, $linkTarget->withArgument('foo', 'bar'));
    }

    #[Test]
    public function withoutArguments(): void
    {
        self::assertSame(
            [],
            new FrontendLinkTarget(1)
                ->withAddedArgument('0', 'foo')
                ->withoutArguments()
                ->getArguments()
        );
    }

    #[Test]
    public function withFragment(): void
    {
        $expected = 'foo';

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withFragment($expected)->getFragment()
        );
    }

    #[Test]
    public function withFragmentThrowsInvalidArgumentException(): void
    {
        $this->expectExceptionCode(1603811949);

        (void)new FrontendLinkTarget(1)->withFragment('');
    }

    #[Test]
    public function withoutFragment(): void
    {
        self::assertNull(
            new FrontendLinkTarget(1)
                ->withFragment('foo')
                ->withoutFragment()
                ->getFragment()
        );
    }

    #[Test]
    public function withScheme(): void
    {
        $expected = 'https';

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withScheme($expected)->getScheme()
        );
    }

    #[Test]
    public function withFormat(): void
    {
        $expected = 'txt';

        self::assertSame(
            $expected,
            new FrontendLinkTarget(1)->withFormat($expected)->getFormat()
        );
    }

    #[Test]
    public function withoutFormat(): void
    {
        self::assertSame(
            '',
            new FrontendLinkTarget(1)
                ->withFormat('txt')
                ->withoutFormat()
                ->getFormat()
        );
    }
}
