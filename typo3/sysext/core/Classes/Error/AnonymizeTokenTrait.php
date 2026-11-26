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

namespace TYPO3\CMS\Core\Error;

/**
 * @internal only to be used by the error and exception handlers of TYPO3 Core
 */
trait AnonymizeTokenTrait
{
    /**
     * Replaces the generated token with a generic equivalent
     */
    protected function anonymizeToken(string $requestedUrl): string
    {
        $pattern = '/(?:(?<=[tT]oken=)|(?<=[tT]oken%3D))(?:[0-9a-fA-F]{64}|[0-9a-fA-F]{40})/';
        return preg_replace($pattern, '--AnonymizedToken--', $requestedUrl);
    }
}
