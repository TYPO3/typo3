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

namespace TYPO3\CMS\Form\Service;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Resource\Driver\DriverInterface;
use TYPO3\CMS\Core\Resource\FolderInterface;
use TYPO3\CMS\Core\Resource\ResourceStorageInterface;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime\FormSession;

/**
 * Resolves the property path of a finisher option placeholder, for example "{email}" or
 * "{SaveToDatabase.insertedUids.0}".
 *
 * The path is resolved segment by segment. A property of an object must be readable by a getter (get, is, has, can),
 * a public property or array access, so ObjectAccess never calls any other method. Objects listed in
 * NON_RESOLVABLE_OBJECTS are neither returned nor traversed.
 *
 * @internal
 */
final readonly class PlaceholderPropertyPathResolver
{
    private const NON_RESOLVABLE_OBJECTS = [
        ServerRequestInterface::class,
        ResponseInterface::class,
        FormSession::class,
        SiteInterface::class,
        ResourceStorageInterface::class,
        FolderInterface::class,
        DriverInterface::class,
    ];

    public function resolve(object $subject, string $propertyPath): mixed
    {
        foreach (explode('.', $propertyPath) as $propertyName) {
            if (!is_array($subject) && !is_object($subject)) {
                return null;
            }
            if (is_object($subject) && !$this->isResolvableProperty($subject, $propertyName)) {
                return null;
            }
            $subject = ObjectAccess::getPropertyPath($subject, $propertyName);
            if ($subject === null) {
                return null;
            }
        }
        return is_object($subject) && $this->isNonResolvableObject($subject) ? null : $subject;
    }

    private function isResolvableProperty(object $subject, string $propertyName): bool
    {
        if ($this->isNonResolvableObject($subject)) {
            return false;
        }
        // ObjectAccess parses "[...]", "?" and "\\" as further path segments
        if (preg_match('/[\[\]?\\\\]/', $propertyName)) {
            return false;
        }
        $camelizedName = str_replace(' ', '', ucwords(str_replace('_', ' ', $propertyName)));
        // ObjectAccess falls back to a method named like the property
        if (method_exists($subject, lcfirst($camelizedName))) {
            return false;
        }
        foreach (['get', 'is', 'has', 'can'] as $prefix) {
            $methodName = $prefix . $camelizedName;
            if (method_exists($subject, $methodName) && is_callable([$subject, $methodName])) {
                return true;
            }
        }
        if (array_key_exists($propertyName, get_object_vars($subject))) {
            return true;
        }
        // ObjectAccess falls back to __get() before using array access
        return $subject instanceof \ArrayAccess && !method_exists($subject, '__get');
    }

    private function isNonResolvableObject(object $subject): bool
    {
        foreach (self::NON_RESOLVABLE_OBJECTS as $className) {
            if ($subject instanceof $className) {
                return true;
            }
        }
        return false;
    }
}
