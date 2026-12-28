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

namespace TYPO3\CMS\Core\Messenger\Middleware;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Domain\DateTimeFactory;

/**
 * Lets a worker handle each message with the current time.
 *
 * TYPO3 determines the execution time once per process. This fits a request,
 * but a worker handles messages for hours. Without an update, every handler
 * would create records with the start time of the worker and would not see
 * records whose start or end time has been reached since then.
 *
 * The previous time is restored afterwards. A worker can run as a scheduler
 * task, and the scheduler relies on a constant time to select the due tasks.
 *
 * @internal not part of TYPO3 Core API
 */
final readonly class RefreshClockMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Context $context,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->last(ConsumedByWorkerStamp::class) === null) {
            return $stack->next()->handle($envelope, $stack);
        }

        $executionTime = $GLOBALS['EXEC_TIME'];
        $simulatedExecutionTime = $GLOBALS['SIM_EXEC_TIME'];
        $accessTime = $GLOBALS['ACCESS_TIME'];
        $simulatedAccessTime = $GLOBALS['SIM_ACCESS_TIME'];
        $dateAspect = $this->context->getAspect('date');
        try {
            $now = time();
            $GLOBALS['EXEC_TIME'] = $now;
            $GLOBALS['SIM_EXEC_TIME'] = $now;
            $GLOBALS['ACCESS_TIME'] = $now - $now % 60;
            $GLOBALS['SIM_ACCESS_TIME'] = $now - $now % 60;
            $this->context->setAspect('date', new DateTimeAspect(DateTimeFactory::createFromTimestamp($now)));
            return $stack->next()->handle($envelope, $stack);
        } finally {
            $GLOBALS['EXEC_TIME'] = $executionTime;
            $GLOBALS['SIM_EXEC_TIME'] = $simulatedExecutionTime;
            $GLOBALS['ACCESS_TIME'] = $accessTime;
            $GLOBALS['SIM_ACCESS_TIME'] = $simulatedAccessTime;
            $this->context->setAspect('date', $dateAspect);
        }
    }
}
