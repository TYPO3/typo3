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

namespace TYPO3\CMS\Form\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\Driver\DriverInterface;
use TYPO3\CMS\Core\Resource\FolderInterface;
use TYPO3\CMS\Core\Resource\ResourceStorageInterface;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Form\Domain\Finishers\FinisherVariableProvider;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime\FormSession;
use TYPO3\CMS\Form\Service\PlaceholderPropertyPathResolver;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PlaceholderPropertyPathResolverTest extends UnitTestCase
{
    #[Test]
    public function resolveReturnsValuesOfArrayAccessAndArrays(): void
    {
        $finisherVariableProvider = new FinisherVariableProvider();
        $finisherVariableProvider->add('SaveToDatabase', 'insertedUids', [3 => 42]);
        $subject = new PlaceholderPropertyPathResolver();
        self::assertSame(42, $subject->resolve($finisherVariableProvider, 'SaveToDatabase.insertedUids.3'));
        self::assertNull($subject->resolve($finisherVariableProvider, 'SaveToDatabase.insertedUids.4'));
    }

    #[Test]
    public function resolveReturnsValuesOfGettersAndPublicProperties(): void
    {
        $object = new class {
            public string $title = 'public property';

            public function getFirstName(): string
            {
                return 'get';
            }

            public function isActive(): bool
            {
                return true;
            }

            public function hasChildren(): bool
            {
                return true;
            }

            public function canEdit(): bool
            {
                return true;
            }

            public function getChild(): object
            {
                return new class {
                    public function getName(): string
                    {
                        return 'child';
                    }
                };
            }
        };
        $subject = new PlaceholderPropertyPathResolver();
        self::assertSame('public property', $subject->resolve($object, 'title'));
        self::assertSame('get', $subject->resolve($object, 'firstName'));
        self::assertSame('get', $subject->resolve($object, 'first_name'));
        self::assertTrue($subject->resolve($object, 'active'));
        self::assertTrue($subject->resolve($object, 'children'));
        self::assertTrue($subject->resolve($object, 'edit'));
        self::assertSame('child', $subject->resolve($object, 'child.name'));
    }

    #[Test]
    public function resolveDoesNotCallMethodsNamedLikeTheProperty(): void
    {
        $object = new class {
            public int $calls = 0;

            public function delete(): bool
            {
                $this->calls++;
                return true;
            }

            public function name(): string
            {
                $this->calls++;
                return 'method';
            }

            public function getName(): string
            {
                return 'getter';
            }
        };
        $subject = new PlaceholderPropertyPathResolver();
        self::assertNull($subject->resolve($object, 'delete'));
        self::assertNull($subject->resolve($object, 'name'));
        self::assertSame(0, $object->calls);
    }

    #[Test]
    public function resolveDoesNotReadNonPublicMembers(): void
    {
        $object = new class {
            private string $secret = 'private property';
            protected string $internal = 'protected property';

            protected function getHidden(): string
            {
                return 'protected getter';
            }

            public function __get(string $name): mixed
            {
                return $this->$name;
            }
        };
        $subject = new PlaceholderPropertyPathResolver();
        self::assertNull($subject->resolve($object, 'secret'));
        self::assertNull($subject->resolve($object, 'internal'));
        self::assertNull($subject->resolve($object, 'hidden'));
    }

    public static function nonResolvableObjectsDataProvider(): array
    {
        return [
            'request' => [ServerRequestInterface::class],
            'response' => [ResponseInterface::class],
            'form session' => [FormSession::class],
            'site' => [SiteInterface::class],
            'storage' => [ResourceStorageInterface::class],
            'folder' => [FolderInterface::class],
            'driver' => [DriverInterface::class],
        ];
    }

    #[DataProvider('nonResolvableObjectsDataProvider')]
    #[Test]
    public function resolveDoesNotReturnNonResolvableObjects(string $className): void
    {
        $object = new class (self::createStub($className)) {
            public function __construct(private readonly object $value) {}

            public function getValue(): object
            {
                return $this->value;
            }
        };
        self::assertNull((new PlaceholderPropertyPathResolver())->resolve($object, 'value'));
    }

    #[Test]
    public function resolveDoesNotTraverseNonResolvableObjects(): void
    {
        $object = new class {
            public function getRequest(): ServerRequestInterface
            {
                return new ServerRequest(serverParams: ['SECRET' => 's3cr3t']);
            }
        };
        self::assertNull((new PlaceholderPropertyPathResolver())->resolve($object, 'request.serverParams.SECRET'));
    }

    public static function propertyPathSyntaxDataProvider(): array
    {
        return [
            'brackets' => ['upload[delete]'],
            'brackets on a later segment' => ['upload.child[delete]'],
            'nested brackets' => ['upload[request][serverParams][SECRET]'],
            'null safe operator' => ['upload.delete?'],
            'null safe operator on the root' => ['delete?'],
            'escaped dot' => ['upload\\.delete'],
        ];
    }

    #[DataProvider('propertyPathSyntaxDataProvider')]
    #[Test]
    public function resolveDoesNotResolvePropertyPathSyntax(string $propertyPath): void
    {
        $formValue = new class {
            public int $calls = 0;

            public function delete(): bool
            {
                $this->calls++;
                return true;
            }

            public function getChild(): self
            {
                return $this;
            }

            public function getRequest(): ServerRequestInterface
            {
                return new ServerRequest(serverParams: ['SECRET' => 's3cr3t']);
            }
        };
        $subject = new class ($formValue) implements \ArrayAccess {
            public int $calls = 0;

            public function __construct(private readonly object $formValue) {}

            public function delete(): bool
            {
                $this->calls++;
                return true;
            }

            public function offsetExists(mixed $offset): bool
            {
                return $offset === 'upload';
            }

            public function offsetGet(mixed $offset): mixed
            {
                return $offset === 'upload' ? $this->formValue : null;
            }

            public function offsetSet(mixed $offset, mixed $value): void {}

            public function offsetUnset(mixed $offset): void {}
        };

        self::assertNull((new PlaceholderPropertyPathResolver())->resolve($subject, $propertyPath));
        self::assertSame(0, $subject->calls);
        self::assertSame(0, $formValue->calls);
    }
}
