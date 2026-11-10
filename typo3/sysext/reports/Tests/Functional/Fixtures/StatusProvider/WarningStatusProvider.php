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

use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

final readonly class WarningStatusProvider implements StatusProviderInterface
{
    public function __construct(
        private PageRenderer $pageRenderer,
    ) {}

    public function getStatus(): array
    {
        $this->pageRenderer->loadJavaScriptModule('@typo3/backend/notification.js');
        return [
            'fixtureOk' => new Status('Fixture OK', 'ok', '', ContextualFeedbackSeverity::OK),
            'fixtureWarning' => new Status('Fixture warning', 'warning', '', ContextualFeedbackSeverity::WARNING),
        ];
    }

    public function getLabel(): string
    {
        return 'fixture';
    }
}
