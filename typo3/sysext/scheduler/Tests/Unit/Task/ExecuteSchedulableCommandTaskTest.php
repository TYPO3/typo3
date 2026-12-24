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

namespace TYPO3\CMS\Scheduler\Tests\Unit\Task;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\ExecuteSchedulableCommandTask;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ExecuteSchedulableCommandTaskTest extends UnitTestCase
{
    #[Test]
    public function additionalInformationListsArgumentsInDefinitionOrder(): void
    {
        $command = new Command('test:order');
        $command->addArgument('file', InputArgument::REQUIRED);
        $command->addArgument('pid', InputArgument::REQUIRED);
        $commandRegistry = self::createStub(CommandRegistry::class);
        $commandRegistry->method('get')->willReturn($command);
        GeneralUtility::addInstance(CommandRegistry::class, $commandRegistry);
        GeneralUtility::addInstance(CommandRegistry::class, $commandRegistry);

        $subject = new ExecuteSchedulableCommandTask();
        $subject->setTaskType('test:order');
        // MySQL sorts JSON object keys by length first, so "pid" is returned before "file"
        $subject->setTaskParameters(['arguments' => ['pid' => '1', 'file' => 'export']]);

        self::assertSame('test:order export 1', $subject->getAdditionalInformation());
    }
}
