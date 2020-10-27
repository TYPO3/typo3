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
use TYPO3\CMS\Extbase\Routing\BackendLinkTarget;

final class BackendLinkTargetTest extends TestCase
{
    #[Test]
    public function constructorSetsPageId(): void
    {
        $route = 'main';

        $linkTarget = new BackendLinkTarget($route);
        self::assertSame($route, $linkTarget->getRoute());
    }

    #[Test]
    public function defaultValues(): void
    {
        $linkTarget = new BackendLinkTarget('main');
        self::assertNull($linkTarget->getPageId());
        self::assertSame([], $linkTarget->getArguments());
        self::assertNull($linkTarget->getFragment());
    }

    #[Test]
    public function withPageId(): void
    {
        $expected = 2;

        self::assertSame(
            $expected,
            new BackendLinkTarget('main')->withPageId($expected)->getPageId()
        );
    }

    #[Test]
    public function withoutPageId(): void
    {
        self::assertNull(
            new BackendLinkTarget('main')->withPageId(1)->withoutPageId()->getPageId()
        );
    }

    #[Test]
    public function withAddedArgument(): void
    {
        self::assertSame(
            ['foo'],
            new BackendLinkTarget('main')
                ->withAddedArgument('0', 'foo')
                ->getArguments()
        );
    }

    #[Test]
    public function argumentRouteCantBeSet(): void
    {
        $this->expectExceptionCode(1604143231);
        $this->expectExceptionMessage('Argument route must not be set');

        (void)new BackendLinkTarget('main')->withArgument('route', 1);
    }

    /**
     * The "id" is a plain argument, so null removes the "id" of the current request and an array is passed on.
     */
    #[Test]
    public function argumentIdCanBeSet(): void
    {
        self::assertSame(
            ['id' => null],
            new BackendLinkTarget('main')->withPageId(1)->withArgument('id', null)->getArguments()
        );
    }

    #[Test]
    public function withAddedArgumentDoesNotMutateObject(): void
    {
        $linkTarget = new BackendLinkTarget('main');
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

        (void)new BackendLinkTarget('main')
            ->withAddedArgument('foo', 'bar')
            ->withAddedArgument('foo', 'qux')
        ;
    }

    #[Test]
    public function withArgumentClonesObject(): void
    {
        $linkTarget = new BackendLinkTarget('main');
        self::assertNotSame($linkTarget, $linkTarget->withArgument('foo', 'bar'));
    }

    #[Test]
    public function withoutArguments(): void
    {
        self::assertSame(
            [],
            new BackendLinkTarget('main')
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
            new BackendLinkTarget('main')->withFragment($expected)->getFragment()
        );
    }

    #[Test]
    public function withFragmentThrowsInvalidArgumentException(): void
    {
        $this->expectExceptionCode(1603811949);

        (void)new BackendLinkTarget('main')->withFragment('');
    }

    #[Test]
    public function withoutFragment(): void
    {
        self::assertNull(
            new BackendLinkTarget('main')
                ->withFragment('foo')
                ->withoutFragment()
                ->getFragment()
        );
    }
}
