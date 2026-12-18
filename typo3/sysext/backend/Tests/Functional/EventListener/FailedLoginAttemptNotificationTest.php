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

namespace TYPO3\CMS\Backend\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\EventListener\FailedLoginAttemptNotification;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Event\LoginAttemptFailedEvent;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\SysLog\Action\Login as SystemLogLoginAction;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FailedLoginAttemptNotificationTest extends FunctionalTestCase
{
    protected array $configurationToUseInTestInstance = [
        'BE' => [
            'warning_email_addr' => 'warning@example.test',
        ],
        'MAIL' => [
            'transport' => 'null',
        ],
    ];

    public static function notificationIsSentDataProvider(): array
    {
        return [
            'default threshold not exceeded' => [
                [],
                [10, 20, 30],
                false,
            ],
            'default threshold exceeded within default period' => [
                [],
                [10, 20, 30, 40],
                true,
            ],
            'failures older than default period are ignored' => [
                [],
                [10, 20, 30, 7200],
                false,
            ],
            'lowered threshold is exceeded' => [
                ['warning_max_attempts' => 1],
                [10, 20],
                true,
            ],
            'raised threshold is not exceeded' => [
                ['warning_max_attempts' => 10],
                [10, 20, 30, 40, 50],
                false,
            ],
            'threshold of zero notifies on every failure' => [
                ['warning_max_attempts' => 0],
                [10],
                true,
            ],
            'failures outside shortened period are ignored' => [
                ['warning_period' => '1 minute'],
                [10, 20, 30, 120],
                false,
            ],
            'failures within extended period are counted' => [
                ['warning_period' => '1 day'],
                [10, 3600, 7200, 43200],
                true,
            ],
            'empty period counts failures of any age' => [
                ['warning_period' => ''],
                [10, 86400, 864000, 8640000],
                true,
            ],
            'invalid period falls back to one hour' => [
                ['warning_period' => 'not an interval'],
                [10, 20, 30, 7200],
                false,
            ],
        ];
    }

    #[DataProvider('notificationIsSentDataProvider')]
    #[Test]
    public function notificationIsSent(array $configuration, array $failureAgesInSeconds, bool $expected): void
    {
        foreach ($configuration as $key => $value) {
            $GLOBALS['TYPO3_CONF_VARS']['BE'][$key] = $value;
        }
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_log');
        foreach ($failureAgesInSeconds as $age) {
            $connection->insert('sys_log', [
                'type' => SystemLogType::LOGIN,
                'action' => SystemLogLoginAction::ATTEMPT,
                'tstamp' => $GLOBALS['EXEC_TIME'] - $age,
                'details' => 'Login-attempt from ###IP###, username \'%s\' not found!',
                'log_data' => '["foo"]',
                'IP' => '127.0.0.1',
            ]);
        }
        $request = new ServerRequest('https://example.test/typo3/login', 'POST', null, [], ['HTTP_HOST' => 'example.test', 'HTTPS' => 'on'])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $subject = new FailedLoginAttemptNotification(
            $this->get(TemplatedEmailFactory::class),
            $this->get(MailerInterface::class),
            $this->get(ConnectionPool::class),
        );
        $subject(new LoginAttemptFailedEvent(new BackendUserAuthentication(), $request, []));

        $notificationCount = $connection->count('*', 'sys_log', [
            'type' => SystemLogType::LOGIN,
            'action' => SystemLogLoginAction::SEND_FAILURE_WARNING_EMAIL,
        ]);
        self::assertSame($expected ? 1 : 0, $notificationCount);
    }
}
