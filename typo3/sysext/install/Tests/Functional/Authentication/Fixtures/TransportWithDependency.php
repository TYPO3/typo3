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

namespace TYPO3\CMS\Install\Tests\Functional\Authentication\Fixtures;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

final class TransportWithDependency extends AbstractTransport
{
    public function __construct(EventDispatcherInterface $dispatcher)
    {
        parent::__construct($dispatcher);
    }

    protected function doSend(SentMessage $message): void {}

    public function __toString(): string
    {
        return 'transport-with-dependency';
    }
}
