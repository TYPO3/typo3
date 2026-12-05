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

namespace TYPO3\CMS\Core\DataHandling\SoftReference;

/**
 * What the value substituted by a soft reference token points to.
 * The backed values are those of the "type" key of the array representation.
 */
enum SoftReferenceTargetType: string
{
    /**
     * A database record, which is added to the reference index as relation
     */
    case Record = 'db';

    /**
     * Any other value, such as a URL, an email address or a phone number,
     * which is added to the reference index as "_STRING" row
     */
    case Value = 'string';
}
