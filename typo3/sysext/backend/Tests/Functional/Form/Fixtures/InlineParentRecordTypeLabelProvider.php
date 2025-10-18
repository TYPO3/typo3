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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures;

use TYPO3\CMS\Backend\Form\FormDataProviderInterface;

/**
 * Exposes "inlineParentRecordType" of an inline child in the label of its "title" field,
 * so tests can assert the value in rendered output.
 */
final class InlineParentRecordTypeLabelProvider implements FormDataProviderInterface
{
    public function addData(array $result): array
    {
        if (($result['isInlineChild'] ?? false) && isset($result['processedTca']['columns']['title'])) {
            $result['processedTca']['columns']['title']['label'] = 'Parent record type: ' . $result['inlineParentRecordType'];
        }
        return $result;
    }
}
