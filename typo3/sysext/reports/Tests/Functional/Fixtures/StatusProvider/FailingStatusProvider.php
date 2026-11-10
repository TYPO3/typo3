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

use TYPO3\CMS\Reports\StatusProviderInterface;

final readonly class FailingStatusProvider implements StatusProviderInterface
{
    public function getStatus(): array
    {
        throw new \RuntimeException('Fixture <failure>', 1794345766);
    }

    public function getLabel(): string
    {
        return 'failing';
    }
}
