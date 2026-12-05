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

namespace TYPO3Tests\TestSoftreferenceLinktype\Linktype;

use TYPO3\CMS\Linkvalidator\LinkAnalyzer;
use TYPO3\CMS\Linkvalidator\Linktype\AbstractLinktype;

final class ShopLinktype extends AbstractLinktype
{
    protected string $identifier = 'shop';

    public function checkLink(string $url, array $softRefEntry, LinkAnalyzer $reference): bool
    {
        $this->setErrorParams(['errorType' => 'productNotFound', 'product' => $url]);
        return false;
    }

    public function getErrorMessage(array $errorParams): string
    {
        return 'Product ' . ($errorParams['product'] ?? '') . ' not found';
    }
}
