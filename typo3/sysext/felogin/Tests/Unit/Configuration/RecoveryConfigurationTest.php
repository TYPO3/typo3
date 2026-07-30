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

namespace TYPO3\CMS\FrontendLogin\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\FrontendLogin\Configuration\IncompleteConfigurationException;
use TYPO3\CMS\FrontendLogin\Configuration\RecoveryConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[BackupGlobals(true)]
final class RecoveryConfigurationTest extends UnitTestCase
{
    private MockObject&ConfigurationManager $configurationManager;

    private array $settings = [
        'email_from' => 'example@example.com',
        'email_fromName' => 'TYPO3 Installation',
        'email' => [
            'layoutRootPaths' => [20 => '/some/path/to/a/layout/folder/'],
            'templateRootPaths' => [20 => '/some/path/to/a/template/folder/'],
            'partialRootPaths' => [20 => '/some/path/to/a/partial/folder/'],
            'templateName' => 'someTemplateFileName',
        ],
        'forgotLinkHashValidTime' => 1,
        'replyTo' => '',
    ];

    private RecoveryConfiguration $subject;

    protected function setUp(): void
    {
        $this->configurationManager = $this->getMockBuilder(ConfigurationManager::class)->disableOriginalConstructor()->getMock();

        parent::setUp();
    }

    private function setupSubject(?Context $context = null): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'bar';

        $context ??= new Context();

        $this->configurationManager->expects($this->atLeastOnce())->method('getConfiguration')->with(ConfigurationManager::CONFIGURATION_TYPE_SETTINGS)
            ->willReturn($this->settings);

        $this->subject = new RecoveryConfiguration(
            $context,
            $this->configurationManager,
            new Random(),
            new HashService()
        );
    }

    #[Test]
    public function getSenderShouldReturnAddressWithFallbackFromMailSettings(): void
    {
        $this->settings['email_from'] = null;
        $this->settings['email_fromName'] = null;
        $this->setupSubject();

        $sender = $this->subject->getSender([
            'defaultMailFromAddress' => 'no-reply@example.com',
            'defaultMailFromName' => 'Example Inc.',
        ]);

        self::assertSame('no-reply@example.com', $sender->getAddress());
        self::assertSame('Example Inc.', $sender->getName());
    }

    #[Test]
    public function getSenderShouldReturnAddressWithConfigFromTypoScript(): void
    {
        $this->setupSubject();

        $sender = $this->subject->getSender([
            'defaultMailFromAddress' => 'no-reply@example.com',
            'defaultMailFromName' => 'Example Inc.',
        ]);

        self::assertSame(
            $this->settings['email_from'],
            $sender->getAddress()
        );
        self::assertSame(
            $this->settings['email_fromName'],
            $sender->getName()
        );
    }

    #[Test]
    public function getSenderThrowsExceptionWithoutAnyFromAddress(): void
    {
        $this->settings['email_from'] = null;
        $this->setupSubject();

        $this->expectException(IncompleteConfigurationException::class);
        $this->expectExceptionCode(1573825624);
        $this->subject->getSender(['defaultMailFromName' => 'Example Inc.']);
    }

    #[Test]
    public function getSenderThrowsExceptionWithoutAnyFromName(): void
    {
        $this->settings['email_fromName'] = null;
        $this->setupSubject();

        $this->expectException(IncompleteConfigurationException::class);
        $this->expectExceptionCode(1573825625);
        $this->subject->getSender(['defaultMailFromAddress' => 'no-reply@example.com']);
    }

    #[Test]
    public function getEmailTemplateNameThrowsExceptionIfTemplateNameIsEmpty(): void
    {
        $this->settings['email']['templateName'] = '';
        $this->expectException(IncompleteConfigurationException::class);
        $this->expectExceptionCode(1584998393);
        $this->setupSubject();
    }

    #[Test]
    public function getLifeTimeTimestampShouldReturnTimestamp(): void
    {
        $timestamp = time();
        $expected = $timestamp + 3600 * $this->settings['forgotLinkHashValidTime'];

        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
        $this->setupSubject($context);

        $actual = $this->subject->getLifeTimeTimestamp();

        self::assertSame($expected, $actual);
    }

    #[Test]
    public function getLifeTimeTimestampReturnsTimestampForMisingForgotLinkHashValidTime(): void
    {
        $timestamp = time();
        $expected = $timestamp + 3600 * 12;

        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
        unset($this->settings['forgotLinkHashValidTime']);
        $this->setupSubject($context);

        $actual = $this->subject->getLifeTimeTimestamp();

        self::assertSame($expected, $actual);
    }

    #[Test]
    public function getForgotHashShouldReturnHashWithLifeTimeTimestamp(): void
    {
        $timestamp = time();
        $expectedTimestamp = $timestamp + 3600 * $this->settings['forgotLinkHashValidTime'];

        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
        $this->setupSubject($context);

        self::assertStringStartsWith((string)$expectedTimestamp, $this->subject->getForgotHash());
    }

    #[Test]
    public function getReplyToShouldReturnNullIfNoneAreSet(): void
    {
        $this->setupSubject();

        self::assertNull($this->subject->getReplyTo([]));
    }

    #[Test]
    public function getMailTemplateNameWillReturnTemplateNameConfiguredInTypoScript(): void
    {
        $this->setupSubject();
        self::assertSame($this->settings['email']['templateName'], $this->subject->getMailTemplateName());
    }

    #[Test]
    public function getReplyToReturnsAddressOfMailSettings(): void
    {
        $this->setupSubject();

        $replyTo = $this->subject->getReplyTo(['defaultMailReplyToAddress' => 'typo3@example.com']);

        self::assertSame('typo3@example.com', $replyTo->getAddress());
        self::assertSame('', $replyTo->getName());
    }

    #[Test]
    public function getReplyToReturnsAddressWithNameOfMailSettings(): void
    {
        $this->setupSubject();

        $replyTo = $this->subject->getReplyTo([
            'defaultMailReplyToAddress' => 'typo3@example.com',
            'defaultMailReplyToName' => 'TYPO3',
        ]);

        self::assertSame('typo3@example.com', $replyTo->getAddress());
        self::assertSame('TYPO3', $replyTo->getName());
    }
}
