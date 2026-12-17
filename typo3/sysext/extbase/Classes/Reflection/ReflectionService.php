<?php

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

namespace TYPO3\CMS\Extbase\Reflection;

use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Extbase\Reflection\Exception\UnknownClassException;

/**
 * Reflection service for acquiring reflection based information.
 * Originally based on the TYPO3.Flow reflection service.
 */
class ReflectionService implements SingletonInterface
{
    private string $cacheIdentifier;

    /**
     * @var FrontendInterface
     */
    protected $dataCache;

    /**
     * Set as soon as new Reflection information was created. Not evaluated
     * anymore, class schemata are persisted when built. Kept for backwards
     * compatibility.
     *
     * @var bool
     */
    protected $dataCacheNeedsUpdate = false;

    /**
     * Local cache for Class schemata
     *
     * @var array
     */
    protected $classSchemata = [];

    public function __construct(FrontendInterface $cache, string $cacheIdentifier)
    {
        $this->dataCache = $cache;
        $this->cacheIdentifier = $cacheIdentifier;
    }

    public function __destruct()
    {
        // Intentionally empty, kept for subclasses calling parent::__destruct().
        // Class schemata are persisted in buildClassSchema().
    }

    /**
     * Returns the class schema for the given class
     *
     * @param mixed $classNameOrObject The class name or an object
     * @throws \TYPO3\CMS\Extbase\Reflection\Exception\UnknownClassException
     */
    public function getClassSchema($classNameOrObject): ClassSchema
    {
        $className = is_object($classNameOrObject) ? get_class($classNameOrObject) : $classNameOrObject;
        if (isset($this->classSchemata[$className])) {
            return $this->classSchemata[$className];
        }
        $classSchema = $this->dataCache->get($this->getClassSchemaCacheIdentifier($className));
        if ($classSchema instanceof ClassSchema) {
            return $this->classSchemata[$className] = $classSchema;
        }
        return $this->buildClassSchema($className);
    }

    /**
     * Builds class schemata from classes annotated as entities or value objects
     *
     * @param string $className
     * @throws Exception\UnknownClassException
     * @return ClassSchema The class schema
     */
    protected function buildClassSchema($className): ClassSchema
    {
        try {
            $classSchema = new ClassSchema($className);
        } catch (\ReflectionException $e) {
            throw new UnknownClassException($e->getMessage() . '. Reflection failed.', 1278450972, $e);
        }
        $this->classSchemata[$className] = $classSchema;
        $this->dataCacheNeedsUpdate = true;
        // Persisted right away, never from __destruct(): the garbage collector may run a
        // destructor in the middle of another serialize() call, which then shares its
        // back reference table with the cache write and corrupts both strings.
        $this->dataCache->set($this->getClassSchemaCacheIdentifier($className), $classSchema);
        return $classSchema;
    }

    private function getClassSchemaCacheIdentifier(string $className): string
    {
        return $this->cacheIdentifier . '_' . hash('xxh128', $className);
    }

    /**
     * @internal
     */
    public function __sleep(): array
    {
        return [];
    }

    /**
     * @internal
     */
    public function __wakeup(): void
    {
        $this->dataCache = new NullFrontend('extbase');
        $this->dataCacheNeedsUpdate = false;
        $this->cacheIdentifier = '';
        $this->classSchemata = [];
    }
}
