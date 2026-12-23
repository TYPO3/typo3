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

namespace TYPO3\CMS\Install\Tests\Functional\Authentication;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\ClassLoadingInformation;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Install\Authentication\AuthenticationService;
use TYPO3\CMS\Install\Service\SessionService;
use TYPO3\CMS\Install\Tests\Functional\Authentication\Fixtures\TransportWithDependency;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AuthenticationServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['install'];

    protected bool $initializeDatabase = false;

    public static function loginSucceedsWithUnusableMailTransportDataProvider(): \Generator
    {
        $transports = [
            'incomplete configuration' => ['transport' => 'smtp', 'transport_smtp_server' => ''],
            'class does not exist' => ['transport' => 'Vendor\\Missing\\Transport'],
            'class needs dependencies' => ['transport' => TransportWithDependency::class],
        ];
        foreach ($transports as $name => $mailSettings) {
            yield $name . ', without notification' => [$mailSettings, ''];
            yield $name . ', with notification' => [$mailSettings, 'admin@example.com'];
        }
    }

    /**
     * The install tool is where a broken mail configuration gets repaired, so it must not prevent the login.
     */
    #[DataProvider('loginSucceedsWithUnusableMailTransportDataProvider')]
    #[Test]
    public function loginSucceedsWithUnusableMailTransport(array $mailSettings, string $warningEmailAddress): void
    {
        $currentContainer = GeneralUtility::getContainer();
        $currentSingletons = GeneralUtility::getSingletonInstances();
        $currentConfiguration = $GLOBALS['TYPO3_CONF_VARS'];
        $outputBufferLevel = ob_get_level();
        $request = new ServerRequest('https://example.com/typo3/install.php', 'POST');
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        try {
            $failsafeContainer = Bootstrap::init(ClassLoadingInformation::getClassLoader(), true);
            GeneralUtility::purgeInstances();
            GeneralUtility::setContainer($failsafeContainer);
            $GLOBALS['TYPO3_CONF_VARS']['MAIL'] = array_replace($GLOBALS['TYPO3_CONF_VARS']['MAIL'], $mailSettings);
            $GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr'] = $warningEmailAddress;
            $GLOBALS['TYPO3_CONF_VARS']['BE']['installToolPassword'] = (new PasswordHashFactory())
                ->getDefaultHashInstance('BE')
                ->getHashedPassword('password');
            $session = $this->createMock(SessionService::class);
            $session->expects($this->once())->method('setAuthorized');

            $isAuthenticated = $failsafeContainer->get(AuthenticationService::class)
                ->loginWithPassword('password', $request, $session);
        } finally {
            while (ob_get_level() > $outputBufferLevel) {
                ob_end_clean();
            }
            $GLOBALS['TYPO3_CONF_VARS'] = $currentConfiguration;
            GeneralUtility::purgeInstances();
            GeneralUtility::setContainer($currentContainer);
            GeneralUtility::resetSingletonInstances($currentSingletons);
        }

        self::assertTrue($isAuthenticated);
    }
}
