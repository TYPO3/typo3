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

namespace TYPO3\CMS\FrontendLogin\Configuration;

use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * @internal this is a concrete TYPO3 implementation and solely used for EXT:felogin and not part of TYPO3's Core API.
 */
class RecoveryConfiguration
{
    protected readonly string $forgotHash;
    protected readonly array $settings;
    protected string $mailTemplateName = '';
    protected ?int $timestamp = null;

    public function __construct(
        protected readonly Context $context,
        ConfigurationManagerInterface $configurationManager,
        Random $random,
        HashService $hashService
    ) {
        $this->settings = $configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_SETTINGS);
        $this->forgotHash = $this->getLifeTimeTimestamp() . '|' . $this->generateHash($random, $hashService);
        $this->resolveFromTypoScript();
    }

    /**
     * Returns the forgot hash.
     */
    public function getForgotHash(): string
    {
        return $this->forgotHash;
    }

    /**
     * Returns email template name configured in TypoScript
     */
    public function getMailTemplateName(): string
    {
        return $this->mailTemplateName;
    }

    /**
     * Returns TTL timestamp of the forgot hash
     */
    public function getLifeTimeTimestamp(): int
    {
        if ($this->timestamp === null) {
            $lifetimeInHours = (int)($this->settings['forgotLinkHashValidTime'] ?? 0) ?: 12;
            $currentTimestamp = $this->context->getPropertyFromAspect('date', 'timestamp');
            $this->timestamp = $currentTimestamp + 3600 * $lifetimeInHours;
        }

        return $this->timestamp;
    }

    /**
     * Returns the reply-to address of the given mail settings, or null if they define none.
     *
     * @param array $mailSettings the global MAIL configuration or the settings of a mail profile
     */
    public function getReplyTo(array $mailSettings): ?Address
    {
        $address = (string)($mailSettings['defaultMailReplyToAddress'] ?? '');
        if ($address === '') {
            return null;
        }
        return new Address($address, (string)($mailSettings['defaultMailReplyToName'] ?? ''));
    }

    /**
     * Returns the sender configured in TypoScript, or the default sender of the given mail settings.
     *
     * @param array $mailSettings the global MAIL configuration or the settings of a mail profile
     */
    public function getSender(array $mailSettings): Address
    {
        $fromAddress = ($this->settings['email_from'] ?? null) ?: ($mailSettings['defaultMailFromAddress'] ?? '');
        if (empty($fromAddress)) {
            throw new IncompleteConfigurationException(
                'Either "defaultMailFromAddress" of the mail configuration or extension key "plugin.tx_felogin_login.settings.email_from" cannot be empty!',
                1573825624
            );
        }
        $fromName = ($this->settings['email_fromName'] ?? null) ?: ($mailSettings['defaultMailFromName'] ?? '');
        if (empty($fromName)) {
            throw new IncompleteConfigurationException(
                'Either "defaultMailFromName" of the mail configuration or extension key "plugin.tx_felogin_login.settings.email_fromName" cannot be empty!',
                1573825625
            );
        }
        return new Address($fromAddress, $fromName);
    }

    protected function generateHash(Random $random, HashService $hashService): string
    {
        $randomString = $random->generateRandomHexString(16);

        return $hashService->hmac($randomString, self::class, HashAlgo::SHA3_256);
    }

    protected function resolveFromTypoScript(): void
    {
        $this->mailTemplateName = (string)($this->settings['email']['templateName'] ?? '');
        if (empty($this->mailTemplateName)) {
            throw new IncompleteConfigurationException(
                'Key "plugin.tx_felogin_login.settings.email.templateName" cannot be empty! Ensure that TypoScript is properly included.',
                1584998393
            );
        }
    }
}
