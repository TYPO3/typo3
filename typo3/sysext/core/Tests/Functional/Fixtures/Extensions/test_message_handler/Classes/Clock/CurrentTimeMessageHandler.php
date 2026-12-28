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

namespace TYPO3Tests\TestMessageHandler\Clock;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use TYPO3\CMS\Core\Context\Context;

#[AsMessageHandler]
final class CurrentTimeMessageHandler
{
    /** @var list<array{EXEC_TIME: int, SIM_EXEC_TIME: int, dateAspect: int}> */
    public static array $times = [];

    /** @var list<array{ACCESS_TIME: int, SIM_ACCESS_TIME: int}> */
    public static array $accessTimes = [];

    public function __construct(private readonly Context $context) {}

    public function __invoke(CurrentTimeMessage $message): void
    {
        self::$times[] = [
            'EXEC_TIME' => $GLOBALS['EXEC_TIME'],
            'SIM_EXEC_TIME' => $GLOBALS['SIM_EXEC_TIME'],
            'dateAspect' => $this->context->getPropertyFromAspect('date', 'timestamp'),
        ];
        self::$accessTimes[] = [
            'ACCESS_TIME' => $GLOBALS['ACCESS_TIME'],
            'SIM_ACCESS_TIME' => $GLOBALS['SIM_ACCESS_TIME'],
        ];
    }
}
