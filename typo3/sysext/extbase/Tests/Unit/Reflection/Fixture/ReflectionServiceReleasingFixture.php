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

namespace TYPO3\CMS\Extbase\Tests\Unit\Reflection\Fixture;

use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Fixture holding the only reference to a ReflectionService, which it hands
 * over to the array returned from __serialize(). The array is freed once
 * serialize() has processed it, so the ReflectionService is destroyed while
 * the outer serialize() call is still running.
 */
final class ReflectionServiceReleasingFixture
{
    public function __construct(private ?ReflectionService $reflectionService) {}

    public function __serialize(): array
    {
        $reflectionService = $this->reflectionService;
        $this->reflectionService = null;
        return ['reflectionService' => $reflectionService];
    }
}
