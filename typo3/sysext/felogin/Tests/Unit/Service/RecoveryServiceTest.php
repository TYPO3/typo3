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

namespace TYPO3\CMS\FrontendLogin\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerFactory;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailProfileResolver;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\CMS\FrontendLogin\Configuration\RecoveryConfiguration;
use TYPO3\CMS\FrontendLogin\Domain\Repository\FrontendUserRepository;
use TYPO3\CMS\FrontendLogin\Service\RecoveryService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[AllowMockObjectsWithoutExpectations]
final class RecoveryServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private MockObject&FrontendUserRepository $userRepository;
    private Stub&RecoveryConfiguration $recoveryConfiguration;
    private Stub&TemplatedEmailFactory $templatedEmailFactory;
    private RequestInterface $extbaseRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->userRepository = $this->createMock(FrontendUserRepository::class);
        $this->recoveryConfiguration = self::createStub(RecoveryConfiguration::class);
        $this->templatedEmailFactory = self::createStub(TemplatedEmailFactory::class);

        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $normalizedParams = NormalizedParams::createFromRequest($request);
        $request = $request->withAttribute('normalizedParams', $normalizedParams)->withAttribute('extbase', new ExtbaseRequestParameters());
        $this->extbaseRequest = new Request($request);
    }

    public static function configurationDataProvider(): \Generator
    {
        yield 'minimal configuration' => [
            'uid'                 => 1,
            'recoveryConfiguration' => [
                'lifeTimeTimestamp' => 1234567899,
                'forgotHash'        => '0123456789|some hash',
                'sender'            => new Address('typo3@typo3.typo3', 'TYPO3 Installation'),
                'mailTemplateName'  => 'MailTemplateName',
                'replyTo'           => null,
            ],
            'userInformation'       => [
                'uid'         => 1,
                'email'       => 'max@mustermann.de',
                'first_name'  => '',
                'middle_name' => '',
                'last_name'   => '',
                'username'    => 'm.mustermann',
            ],
            'receiver'              => new Address('max@mustermann.de', 'm.mustermann'),
            'settings'              => ['dateFormat' => 'Y-m-d H:i'],
        ];
        yield 'minimal configuration add replyTo Address' => [
            'uid'                 => 1,
            'recoveryConfiguration' => [
                'lifeTimeTimestamp' => 1234567899,
                'forgotHash'        => '0123456789|some hash',
                'sender'            => new Address('typo3@typo3.typo3', 'TYPO3 Installation'),
                'mailTemplateName'  => 'MailTemplateName',
                'replyTo'           => new Address('reply_to@typo3.typo3', 'reply to TYPO3 Installation'),
            ],
            'userInformation'       => [
                'uid'         => 1,
                'email'       => 'max@mustermann.de',
                'first_name'  => '',
                'middle_name' => '',
                'last_name'   => '',
                'username'    => 'm.mustermann',
            ],
            'receiver'              => new Address('max@mustermann.de', 'm.mustermann'),
            'settings'              => ['dateFormat' => 'Y-m-d H:i'],
        ];
        yield 'html mail provided' => [
            'uid'                 => 1,
            'recoveryConfiguration' => [
                'lifeTimeTimestamp' => 123456789,
                'forgotHash'        => '0123456789|some hash',
                'sender'            => new Address('typo3@typo3.typo3', 'TYPO3 Installation'),
                'mailTemplateName'  => 'MailTemplateName',
                'replyTo'           => null,
            ],
            'userInformation'       => [
                'uid'         => 1,
                'email'       => 'max@mustermann.de',
                'first_name'  => '',
                'middle_name' => '',
                'last_name'   => '',
                'username'    => 'm.mustermann',
            ],
            'receiver'              => new Address('max@mustermann.de', 'm.mustermann'),
            'settings'              => ['dateFormat' => 'Y-m-d H:i'],
        ];
        yield 'complex display name instead of username' => [
            'uid'                 => 1,
            'recoveryConfiguration' => [
                'lifeTimeTimestamp' => 123456789,
                'forgotHash'        => '0123456789|some hash',
                'sender'            => new Address('typo3@typo3.typo3', 'TYPO3 Installation'),
                'mailTemplateName'  => 'MailTemplateName',
                'replyTo'           => null,
            ],
            'userInformation'       => [
                'uid'         => 1,
                'email'       => 'max@mustermann.de',
                'first_name'  => 'Max',
                'middle_name' => 'Maximus',
                'last_name'   => 'Mustermann',
                'username'    => 'm.mustermann',
            ],
            'receiver'              => new Address('max@mustermann.de', 'Max Maximus Mustermann (m.mustermann)'),
            'settings'              => ['dateFormat' => 'Y-m-d H:i'],
        ];
        yield 'custom dateFormat and no middle name' => [
            'uid'                 => 1,
            'recoveryConfiguration' => [
                'lifeTimeTimestamp' => 987654321,
                'forgotHash'        => '0123456789|some hash',
                'sender'            => new Address('typo3@typo3.typo3', 'TYPO3 Installation'),
                'mailTemplateName'  => 'MailTemplateName',
                'replyTo'           => null,
            ],
            'userInformation'       => [
                'uid'         => 1,
                'email'       => 'max@mustermann.de',
                'first_name'  => 'Max',
                'middle_name' => '',
                'last_name'   => 'Mustermann',
                'username'    => 'm.mustermann',
            ],
            'receiver'              => new Address('max@mustermann.de', 'Max Mustermann (m.mustermann)'),
            'settings'              => ['dateFormat' => 'Y-m-d'],
        ];
    }

    #[DataProvider('configurationDataProvider')]
    #[Test]
    public function sendRecoveryEmailShouldGenerateMailFromConfiguration(
        int $uid,
        array $recoveryConfiguration,
        array $userInformation,
        Address $receiver,
        array $settings
    ): void {
        $this->mockRecoveryConfigurationAndUserRepository(
            $uid,
            $recoveryConfiguration,
            $userInformation
        );

        $expectedViewVariables = [
            'receiverName' => $receiver->getName(),
            'userData'     => $userInformation,
            'url'          => 'some uri',
            'validUntil'   => date($settings['dateFormat'], $recoveryConfiguration['lifeTimeTimestamp']),
        ];

        $configurationManager = $this->getMockBuilder(ConfigurationManager::class)->disableOriginalConstructor()
            ->getMock();
        $configurationManager->expects($this->atMost(PHP_INT_MAX))->method('getConfiguration')->with(ConfigurationManager::CONFIGURATION_TYPE_SETTINGS)
            ->willReturn($settings);

        $uriBuilder = $this->getMockBuilder(UriBuilder::class)->disableOriginalConstructor()->getMock();
        $uriBuilder->expects($this->once())->method('reset')->willReturn($uriBuilder);
        $uriBuilder->expects($this->once())->method('setRequest')->with($this->extbaseRequest)->willReturn($uriBuilder);
        $uriBuilder->expects($this->once())->method('setCreateAbsoluteUri')->with(true)->willReturn($uriBuilder);
        $uriBuilder->expects($this->once())->method('uriFor')->with(
            'showChangePassword',
            ['hash' => $recoveryConfiguration['forgotHash']],
            'PasswordRecovery',
            'felogin',
            'Login'
        )->willReturn('some uri');

        $fluidEmailMock = $this->setupFluidEmailMock($receiver, $expectedViewVariables, $recoveryConfiguration);

        $mailer = $this->getMockBuilder(MailerInterface::class)->disableOriginalConstructor()->getMock();
        $mailer->expects($this->once())->method('send')->with($fluidEmailMock);
        $mailerFactory = self::createStub(MailerFactory::class);
        $mailerFactory->method('getMailer')->willReturn($mailer);

        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();
        $subject = $this->getMockBuilder(RecoveryService::class)
            ->onlyMethods(['getEmailSubject'])
            ->setConstructorArgs(
                [
                    $mailerFactory,
                    new MailProfileResolver(new NullLogger()),
                    $this->templatedEmailFactory,
                    $eventDispatcherMock,
                    $configurationManager,
                    $this->recoveryConfiguration,
                    $uriBuilder,
                    $this->userRepository,
                ]
            )->getMock();
        $subject->method('getEmailSubject')->willReturn('translation');

        $subject->sendRecoveryEmail($this->extbaseRequest, $userInformation, $recoveryConfiguration['forgotHash']);
    }

    #[Test]
    #[BackupGlobals(true)]
    public function sendRecoveryEmailUsesSenderAndMailerOfMailProfileOfSite(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'bar';
        $GLOBALS['TYPO3_CONF_VARS']['MAIL'] = [
            'transport' => 'null',
            'defaultMailFromAddress' => 'global@example.com',
            'defaultMailFromName' => 'Global',
            'profiles' => [
                'site-a' => [
                    'defaultMailFromAddress' => 'site-a@example.com',
                    'defaultMailFromName' => 'Site A',
                    'defaultMailReplyToAddress' => 'reply@site-a.example.com',
                ],
            ],
        ];
        $site = new Site('site-a', 1, [
            'base' => 'https://example.com/',
            'settings' => ['email' => ['mailProfile' => 'site-a']],
        ]);
        $request = $this->extbaseRequest->withAttribute('site', $site);

        $configurationManager = self::createStub(ConfigurationManager::class);
        $configurationManager->method('getConfiguration')->willReturn(['email' => ['templateName' => 'PasswordRecovery']]);
        $uriBuilder = self::createStub(UriBuilder::class);
        $uriBuilder->method('reset')->willReturnSelf();
        $uriBuilder->method('setRequest')->willReturnSelf();
        $uriBuilder->method('setCreateAbsoluteUri')->willReturnSelf();
        $uriBuilder->method('uriFor')->willReturn('some uri');

        $sender = null;
        $replyTo = null;
        $email = self::createStub(FluidEmail::class);
        $email->method('subject')->willReturnSelf();
        $email->method('to')->willReturnSelf();
        $email->method('assignMultiple')->willReturnSelf();
        $email->method('setTemplate')->willReturnSelf();
        $email->method('from')->willReturnCallback(static function (Address $address) use (&$sender, $email): FluidEmail {
            $sender = $address;
            return $email;
        });
        $email->method('addReplyTo')->willReturnCallback(static function (Address $address) use (&$replyTo, $email): FluidEmail {
            $replyTo = $address;
            return $email;
        });
        $this->templatedEmailFactory->method('createWithOverrides')->willReturn($email);

        $siteMailer = $this->createMock(MailerInterface::class);
        $siteMailer->expects($this->once())->method('send')->with($email);
        $mailerFactory = self::createStub(MailerFactory::class);
        $mailerFactory->method('getMailer')->willReturnCallback(
            static fn(?string $profileName): MailerInterface => $profileName === 'site-a' ? $siteMailer : self::createStub(MailerInterface::class)
        );

        $subject = $this->getMockBuilder(RecoveryService::class)
            ->onlyMethods(['getEmailSubject'])
            ->setConstructorArgs([
                $mailerFactory,
                new MailProfileResolver(new NullLogger()),
                $this->templatedEmailFactory,
                self::createStub(EventDispatcherInterface::class),
                $configurationManager,
                new RecoveryConfiguration(new Context(), $configurationManager, new Random(), new HashService()),
                $uriBuilder,
            ])->getMock();
        $subject->method('getEmailSubject')->willReturn('translation');

        $subject->sendRecoveryEmail($request, ['email' => 'max@example.com', 'first_name' => '', 'middle_name' => '', 'last_name' => '', 'username' => 'max'], 'hash');

        self::assertSame('site-a@example.com', $sender->getAddress());
        self::assertSame('Site A', $sender->getName());
        self::assertSame('reply@site-a.example.com', $replyTo->getAddress());
    }

    private function mockRecoveryConfigurationAndUserRepository(
        int $uid,
        array $recoveryConfiguration,
        array $userInformation
    ): void {
        $this->recoveryConfiguration->method('getForgotHash')->willReturn($recoveryConfiguration['forgotHash']);
        $this->recoveryConfiguration->method('getLifeTimeTimestamp')->willReturn($recoveryConfiguration['lifeTimeTimestamp']);
        $this->recoveryConfiguration->method('getSender')->willReturn($recoveryConfiguration['sender']);
        $this->recoveryConfiguration->method('getMailTemplateName')->willReturn($recoveryConfiguration['mailTemplateName']);
        $this->recoveryConfiguration->method('getReplyTo')->willReturn($recoveryConfiguration['replyTo']);

        $this->userRepository->expects($this->atMost(PHP_INT_MAX))->method('findUserByUsernameOrEmailOnPages')->with($uid, [])->willReturn($userInformation);
    }

    private function setupFluidEmailMock(
        Address $receiver,
        array $expectedViewVariables,
        array $recoveryConfiguration
    ): MockObject&FluidEmail {
        $fluidEmailMock = $this->getMockBuilder(FluidEmail::class)->disableOriginalConstructor()->getMock();
        $this->templatedEmailFactory->method('createWithOverrides')->willReturn($fluidEmailMock);
        $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('subject')->with('translation')->willReturn($fluidEmailMock);
        $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('from')->with($recoveryConfiguration['sender'])->willReturn($fluidEmailMock);
        $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('to')->with($receiver)->willReturn($fluidEmailMock);
        $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('assignMultiple')->with($expectedViewVariables)->willReturn($fluidEmailMock);
        $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('setTemplate')->with($recoveryConfiguration['mailTemplateName'])
            ->willReturn($fluidEmailMock);

        if (!empty($recoveryConfiguration['replyTo'])) {
            $fluidEmailMock->expects($this->atMost(PHP_INT_MAX))->method('addReplyTo')->with($recoveryConfiguration['replyTo'])->willReturn($fluidEmailMock);
        }

        return $fluidEmailMock;
    }
}
