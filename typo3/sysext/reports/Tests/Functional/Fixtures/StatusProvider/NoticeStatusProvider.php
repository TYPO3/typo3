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

namespace TYPO3\CMS\Reports\Tests\Functional\Fixtures\StatusProvider;

use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Shares the group label with WarningStatusProvider
 */
final readonly class NoticeStatusProvider implements StatusProviderInterface
{
    public function getStatus(): array
    {
        return [
            'fixtureNotice' => new Status('Fixture notice', 'notice', '', ContextualFeedbackSeverity::NOTICE),
        ];
    }

    public function getLabel(): string
    {
        return 'fixture';
    }
}
