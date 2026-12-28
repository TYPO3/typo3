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

namespace TYPO3\CMS\Core\Tests\Functional\Messenger;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\TestMessageHandler\Clock\CurrentTimeMessage;
use TYPO3Tests\TestMessageHandler\Clock\CurrentTimeMessageHandler;

final class WorkerClockTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_message_handler',
    ];

    private int $workerStart;
    private int $workerStartMinute;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentTimeMessageHandler::$times = [];
        CurrentTimeMessageHandler::$accessTimes = [];
        // The process was started an hour ago.
        $this->workerStart = time() - 3600;
        $this->workerStartMinute = $this->workerStart - $this->workerStart % 60;
        $GLOBALS['EXEC_TIME'] = $this->workerStart;
        $GLOBALS['SIM_EXEC_TIME'] = $this->workerStart;
        $GLOBALS['ACCESS_TIME'] = $this->workerStartMinute;
        $GLOBALS['SIM_ACCESS_TIME'] = $this->workerStartMinute;
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $this->workerStart)));
    }

    private function consume(object $message): void
    {
        $transport = new InMemoryTransport();
        $transport->send(new Envelope($message));
        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addSubscriber(new StopWorkerOnMessageLimitListener(1));
        $worker = new Worker(['test' => $transport], $this->get(MessageBusInterface::class), $eventDispatcher);
        $worker->run();
    }

    #[Test]
    public function handlerSeesTheTimeItsMessageIsHandledAt(): void
    {
        $before = time();
        $this->consume(new CurrentTimeMessage());

        self::assertCount(1, CurrentTimeMessageHandler::$times);
        foreach (CurrentTimeMessageHandler::$times[0] as $timestamp) {
            self::assertGreaterThanOrEqual($before, $timestamp);
        }
        // All of them describe the same moment.
        self::assertCount(1, array_unique(CurrentTimeMessageHandler::$times[0]));
        // The access times have a precision of one minute.
        $now = CurrentTimeMessageHandler::$times[0]['EXEC_TIME'];
        self::assertSame(
            ['ACCESS_TIME' => $now - $now % 60, 'SIM_ACCESS_TIME' => $now - $now % 60],
            CurrentTimeMessageHandler::$accessTimes[0]
        );
    }

    #[Test]
    public function timeOfTheProcessIsRestoredAfterTheMessage(): void
    {
        $this->consume(new CurrentTimeMessage());

        self::assertSame($this->workerStart, $GLOBALS['EXEC_TIME']);
        self::assertSame($this->workerStart, $GLOBALS['SIM_EXEC_TIME']);
        self::assertSame($this->workerStartMinute, $GLOBALS['ACCESS_TIME']);
        self::assertSame($this->workerStartMinute, $GLOBALS['SIM_ACCESS_TIME']);
        self::assertSame($this->workerStart, $this->get(Context::class)->getPropertyFromAspect('date', 'timestamp'));
    }

    #[Test]
    public function synchronousDispatchKeepsTheTimeOfTheProcess(): void
    {
        $this->get(MessageBusInterface::class)->dispatch(new CurrentTimeMessage());

        self::assertSame([$this->workerStart], array_values(array_unique(CurrentTimeMessageHandler::$times[0])));
        self::assertSame([$this->workerStartMinute], array_values(array_unique(CurrentTimeMessageHandler::$accessTimes[0])));
    }
}
