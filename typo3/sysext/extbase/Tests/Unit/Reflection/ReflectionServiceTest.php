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

namespace TYPO3\CMS\Extbase\Tests\Unit\Reflection;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\SimpleFileBackend;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ClassSchema;
use TYPO3\CMS\Extbase\Reflection\Exception\UnknownClassException;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Tests\Unit\Reflection\Fixture\DummyClassWithAllTypesOfProperties;
use TYPO3\CMS\Extbase\Tests\Unit\Reflection\Fixture\DummyClassWithInvalidTypeHint;
use TYPO3\CMS\Extbase\Tests\Unit\Reflection\Fixture\ReflectionServiceReleasingFixture;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * @see test for reflection
 * @link second test for reflection
 * @link second test for reflection with second value
 */
final class ReflectionServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function getClassSchemaThrowsExceptionIfClassIsNotFound(): void
    {
        $this->expectException(UnknownClassException::class);
        $this->expectExceptionCode(1278450972);
        $this->expectExceptionMessageMatches('/^.*Reflection failed\.$/');
        $reflectionService = new ReflectionService(new NullFrontend('extbase'), 'ClassSchemata');
        $reflectionService->getClassSchema('Foo\Bar\Not\Existing');
    }

    #[Test]
    public function getClassSchemaThrowsExceptionIfTypeHintedClassWasNotFound(): void
    {
        $this->expectException(UnknownClassException::class);
        $this->expectExceptionCode(1278450972);
        $this->expectExceptionMessageMatches('/^.*Reflection failed\.$/');
        $reflectionService = new ReflectionService(new NullFrontend('extbase'), 'ClassSchemata');
        $reflectionService->getClassSchema(DummyClassWithInvalidTypeHint::class);
    }

    #[Test]
    public function reflectionServiceCanBeSerializedAndUnserialized(): void
    {
        $class = new class {};

        $reflectionService = new ReflectionService(new NullFrontend('extbase'), 'ClassSchemata');
        $serialized = serialize($reflectionService);
        unset($reflectionService);

        $reflectionService = unserialize($serialized, ['allowed_classes' => [ReflectionService::class]]);

        self::assertInstanceOf(ReflectionService::class, $reflectionService);
        self::assertInstanceOf(ClassSchema::class, $reflectionService->getClassSchema($class));
    }

    #[Test]
    public function reflectionServiceCanBeSerializedAndUnserializedWithCacheManager(): void
    {
        $class = new class {};

        $reflectionService = new ReflectionService(new NullFrontend('extbase'), 'ClassSchemata');
        $serialized = serialize($reflectionService);
        unset($reflectionService);

        $reflectionService = unserialize($serialized, ['allowed_classes' => [ReflectionService::class]]);

        self::assertInstanceOf(ReflectionService::class, $reflectionService);
        self::assertInstanceOf(ClassSchema::class, $reflectionService->getClassSchema($class));
    }

    /**
     * @deprecated This needs a look in v14, it can be *probably* removed along with the fixture file?!
     */
    #[Test]
    public function reflectionServiceIsResetDuringWakeUp(): void
    {
        $insecureString = file_get_contents(__DIR__ . '/Fixture/InsecureSerializedReflectionService.txt');
        // Note: We need to use the silence operator here for `unserialize()`, otherwise PHP8.3 would emit a warning
        //       because of unneeded bytes in the content which needs to be unserialized.
        $reflectionService = @unserialize($insecureString, ['allowed_classes' => [ReflectionService::class]]);

        $reflectionClass = new \ReflectionClass($reflectionService);
        $classSchemaProperty = $reflectionClass->getProperty('classSchemata');

        self::assertSame([], $classSchemaProperty->getValue($reflectionService));
    }

    /**
     * The schema is written through a serializing cache (HMAC, SimpleFileBackend)
     * as soon as it is built. A second ReflectionService on the same cache returns
     * an equal but not identical schema, and the cache entry exists before the
     * second service asks, so the schema was read and not rebuilt.
     */
    #[Test]
    public function getClassSchemaPersistsBuiltClassSchemaImmediately(): void
    {
        // Given: a serializing cache and a ReflectionService that built a schema
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-encryption-key';
        $cacheDirectory = Environment::getVarPath() . '/tests/' . $this->getUniqueId('extbase-class-schemata-');
        $backend = new SimpleFileBackend('Testing');
        $backend->setCacheDirectory($cacheDirectory);
        $cache = new VariableFrontend('extbase', $backend);
        $this->testFilesToDelete[] = $cacheDirectory;
        $firstReflectionService = new ReflectionService($cache, 'ClassSchemata');
        $builtClassSchema = $firstReflectionService->getClassSchema(DummyClassWithAllTypesOfProperties::class);
        $cacheEntryIdentifier = 'ClassSchemata_' . hash('xxh128', DummyClassWithAllTypesOfProperties::class);
        self::assertTrue($cache->has($cacheEntryIdentifier));

        // When: another ReflectionService on the same cache asks for the schema
        $secondReflectionService = new ReflectionService($cache, 'ClassSchemata');
        $readClassSchema = $secondReflectionService->getClassSchema(DummyClassWithAllTypesOfProperties::class);

        // Then: the schema read from the entry equals the built one without being the same instance
        self::assertNotSame($builtClassSchema, $readClassSchema);
        self::assertEquals($builtClassSchema, $readClassSchema);
    }

    /**
     * ReflectionService must not write to the cache when it is destroyed. Its last
     * reference is dropped while an outer serialize() call is running. A cache write
     * from a destructor would share the back reference numbering of that call, which
     * corrupts stored entries (with a valid HMAC) that hold back references.
     * The cache holds only the entry written when the schema was built.
     */
    #[Test]
    public function destroyingReflectionServiceDoesNotWriteToCache(): void
    {
        // Given: a ReflectionService with a built schema, referenced only by an object
        // that releases it while the outer serialize() call processes it
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-encryption-key';
        $cacheDirectory = Environment::getVarPath() . '/tests/' . $this->getUniqueId('extbase-class-schemata-');
        $backend = new SimpleFileBackend('Testing');
        $backend->setCacheDirectory($cacheDirectory);
        $cache = new VariableFrontend('extbase', $backend);
        $this->testFilesToDelete[] = $cacheDirectory;
        $reflectionService = new ReflectionService($cache, 'ClassSchemata');
        $builtClassSchema = $reflectionService->getClassSchema(DummyClassWithAllTypesOfProperties::class);
        $releasing = new ReflectionServiceReleasingFixture($reflectionService);
        unset($reflectionService);

        // When: the ReflectionService is destroyed in the middle of serialize()
        serialize([$releasing]);

        // Then: only the entry written when building exists, and a new ReflectionService reads an equal schema from it
        self::assertSame(
            ['ClassSchemata_' . hash('xxh128', DummyClassWithAllTypesOfProperties::class)],
            array_values((array)GeneralUtility::getFilesInDir($cacheDirectory . '/cache/data/extbase'))
        );
        $readClassSchema = (new ReflectionService($cache, 'ClassSchemata'))->getClassSchema(DummyClassWithAllTypesOfProperties::class);
        self::assertNotSame($builtClassSchema, $readClassSchema);
        self::assertEquals($builtClassSchema, $readClassSchema);
    }
}
