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

namespace TYPO3\CMS\Backend\Tests\Functional\ElementBrowser\Fixtures;

use TYPO3\CMS\Backend\Utility\BackendUtility;

final class RecordsFilter
{
    public function filter(array $parameters): array
    {
        return array_values(array_filter(
            $parameters['values'],
            static function (string $value) use ($parameters): bool {
                $uid = (int)substr($value, strrpos($value, '_') + 1);
                $record = BackendUtility::getRecord('tt_content', $uid, 'header');
                return ($record['header'] ?? '') !== $parameters['excludedHeader'];
            }
        ));
    }
}
