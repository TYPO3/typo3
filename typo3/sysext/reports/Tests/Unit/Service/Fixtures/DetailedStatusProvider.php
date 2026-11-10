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

namespace TYPO3\CMS\Reports\Tests\Unit\Service\Fixtures;

use TYPO3\CMS\Reports\ExtendedStatusProviderInterface;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

final readonly class DetailedStatusProvider implements StatusProviderInterface, ExtendedStatusProviderInterface
{
    /**
     * @param Status[] $detailedStatuses
     */
    public function __construct(
        private string $label,
        private array $detailedStatuses,
    ) {}

    public function getStatus(): array
    {
        return [new Status('Short status', 'Short value')];
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getDetailedStatus(): array
    {
        return $this->detailedStatuses;
    }
}
