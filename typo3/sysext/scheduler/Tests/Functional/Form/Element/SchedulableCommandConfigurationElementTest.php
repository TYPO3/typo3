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

namespace TYPO3\CMS\Scheduler\Tests\Functional\Form\Element;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Scheduler\Domain\Repository\SchedulerTaskRepository;
use TYPO3\CMS\Scheduler\Execution;
use TYPO3\CMS\Scheduler\Form\Element\SchedulableCommandConfigurationElement;
use TYPO3\CMS\Scheduler\Service\TaskService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SchedulableCommandConfigurationElementTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'scheduler',
        'impexp',
    ];

    #[Test]
    public function cliPreviewEncodesArgumentValues(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $repository = $this->get(SchedulerTaskRepository::class);
        $task = $this->get(TaskService::class)->createNewTask('impexp:import');
        $task->setExecution(Execution::createSingleExecution(1234567890));
        $task->setTaskParameters(['arguments' => ['file' => 'a<b>', 'pid' => '1']]);
        $repository->add($task);

        $element = $this->get(SchedulableCommandConfigurationElement::class);
        $element->setData([
            'tableName' => 'tx_scheduler_task',
            'fieldName' => 'parameters',
            'command' => 'edit',
            'databaseRow' => [
                'uid' => $task->getTaskUid(),
                'tasktype' => ['impexp:import'],
            ],
            'processedTca' => [
                'columns' => [
                    'parameters' => [
                        'config' => ['type' => 'json'],
                    ],
                ],
            ],
            'parameterArray' => [
                'itemFormElName' => 'data[tx_scheduler_task][' . $task->getTaskUid() . '][parameters]',
                'itemFormElValue' => [],
                'fieldConf' => [
                    'label' => 'parameters',
                    'config' => ['type' => 'json'],
                ],
            ],
            'request' => (new ServerRequest('http://localhost/typo3/', 'GET'))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withAttribute('route', new Route('/test', [])),
        ]);

        $html = $element->render()['html'];

        self::assertStringContainsString('impexp:import &#039;a&lt;b&gt;&#039; 1', $html);
        self::assertStringNotContainsString('a<b>', $html);
    }
}
