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

namespace TYPO3\CMS\Reports\Tests\Functional\Task;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\CMS\Reports\Service\StatusService;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;
use TYPO3\CMS\Reports\Task\SystemStatusUpdateTask;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SystemStatusUpdateTaskTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['scheduler', 'reports'];

    #[Test]
    public function executeReportsStatusOfProviderWithoutDetailedStatusAsPlainText(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        /** @var Container $container */
        $container = $this->get('service_container');
        $statusProvider = new class implements StatusProviderInterface {
            public function getStatus(): array
            {
                return [
                    new Status(
                        'TYPO3',
                        '14.3.0',
                        '<p>Update to <strong>14.3.1</strong> &amp; read <a href="https://typo3.org/">the notes</a>.</p><ul><li>First</li><li>Second</li></ul>',
                        ContextualFeedbackSeverity::WARNING
                    ),
                ];
            }

            public function getLabel(): string
            {
                return 'typo3';
            }
        };
        $container->set(
            StatusService::class,
            new StatusService(new StatusRegistry([$statusProvider]), $this->get(Registry::class))
        );
        $sentEmail = null;
        $mailerMock = $this->createMock(MailerInterface::class);
        $mailerMock->expects($this->once())->method('send')->willReturnCallback(
            static function (FluidEmail $email) use (&$sentEmail): void {
                $sentEmail = $email;
            }
        );
        $container->set(MailerInterface::class, $mailerMock);

        $subject = new SystemStatusUpdateTask();
        $subject->setTaskParameters(['notificationEmail' => 'admin@example.com']);
        $subject->execute();

        self::assertInstanceOf(FluidEmail::class, $sentEmail);
        $textBody = (string)$sentEmail->getTextBody();
        self::assertStringContainsString('[WARNING]TYPO3', $textBody);
        self::assertStringContainsString('Update to 14.3.1 & read the notes.', $textBody);
        self::assertStringContainsString("- First\r\n- Second", $textBody);
        self::assertStringNotContainsString('<', $textBody);
        self::assertSame(
            ContextualFeedbackSeverity::WARNING->value,
            $this->get(Registry::class)->get('tx_reports', 'status.highestSeverity')
        );
    }
}
