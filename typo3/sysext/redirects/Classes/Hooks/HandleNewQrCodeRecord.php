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

namespace TYPO3\CMS\Redirects\Hooks;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Initially set values for sys_redirects of type "qrcode"
 *
 * @internal
 */
#[Autoconfigure(public: true)]
final class HandleNewQrCodeRecord
{
    public function processDatamap_preProcessFieldArray(&$incomingFieldArray, $table, $id, DataHandler $dataHandler): void
    {
        if ($table !== 'sys_redirect') {
            return;
        }

        if (isset($incomingFieldArray['redirect_type'])
            && $incomingFieldArray['redirect_type'] === 'qrcode'
            && !isset($incomingFieldArray['source_path'])
            && !MathUtility::canBeInterpretedAsInteger($id)
        ) {
            $incomingFieldArray['source_path'] = StringUtility::getUniqueId('/_redirect/');
        }
    }

    /**
     * Fixed values are set here, as DataHandler removes values of fields the user has no
     * permission for before this hook is called.
     */
    public function processDatamap_postProcessFieldArray(
        string $status,
        string $table,
        int|string $id,
        array &$fieldArray,
        DataHandler $dataHandler
    ): void {
        if ($table !== 'sys_redirect' || $status !== 'new' || ($fieldArray['redirect_type'] ?? '') !== 'qrcode') {
            return;
        }

        if (!isset($dataHandler->datamap[$table][$id]['keep_query_parameters'])
            || !$dataHandler->BE_USER->check('non_exclude_fields', 'sys_redirect:keep_query_parameters')
        ) {
            $fieldArray['keep_query_parameters'] = 1;
        }
        $fieldArray['protected'] = 1;
        $fieldArray['is_regexp'] = 0;
        $fieldArray['disabled'] = 0;
    }
}
