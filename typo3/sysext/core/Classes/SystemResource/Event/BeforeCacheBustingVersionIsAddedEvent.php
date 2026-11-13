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

namespace TYPO3\CMS\Core\SystemResource\Event;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\SystemResource\Type\PublicPackageFile;

/**
 * Dispatched before the cache busting version is added to the URI of a public extension
 * resource. The version is the modification time of the file by default and can be replaced.
 *
 * An empty version omits cache busting for the resource.
 */
final class BeforeCacheBustingVersionIsAddedEvent
{
    public function __construct(
        public readonly PublicPackageFile $resource,
        private string $version,
        public readonly ?ServerRequestInterface $request,
    ) {}

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): void
    {
        $this->version = $version;
    }
}
