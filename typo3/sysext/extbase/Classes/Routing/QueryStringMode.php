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

namespace TYPO3\CMS\Extbase\Routing;

/**
 * Defines which of the current request's GET parameters are added to a built frontend URI.
 *
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
enum QueryStringMode
{
    /**
     * Only GET parameters that are mapped through page routing are added.
     */
    case Trusted;

    /**
     * GET parameters that are not mapped through page routing are added as well.
     */
    case Untrusted;
}
