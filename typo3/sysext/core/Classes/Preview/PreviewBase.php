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

namespace TYPO3\CMS\Core\Preview;

use Psr\Http\Message\UriInterface;

/**
 * This class holds a base of a site language and the identifier of its site.
 *
 * @internal
 */
final readonly class PreviewBase
{
    public function __construct(
        public string $siteIdentifier,
        public UriInterface $base,
    ) {}
}
