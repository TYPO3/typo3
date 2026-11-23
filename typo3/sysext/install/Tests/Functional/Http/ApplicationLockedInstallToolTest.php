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

namespace TYPO3\CMS\Install\Tests\Functional\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\ClassLoadingInformation;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Install\Http\Application;
use TYPO3\CMS\Install\Service\EnableFileService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ApplicationLockedInstallToolTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $coreExtensionsToLoad = ['install'];

    protected array $configurationToUseInTestInstance = [
        'BE' => [
            // Non-empty to satisfy Maintenance middleware integrity check, value irrelevant.
            'installToolPassword' => '$argon2i$v=19$m=65536,t=16,p=1$placeholder',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        EnableFileService::removeInstallToolEnableFile();
    }

    public static function lockedActionDataProvider(): iterable
    {
        yield 'showLogin' => ['showLogin'];
        yield 'checkLogin' => ['checkLogin'];
        yield 'login' => ['login'];
    }

    #[Test]
    #[DataProvider('lockedActionDataProvider')]
    public function lockedInstallToolRespondsWithForbiddenForAction(string $action): void
    {
        $request = (new ServerRequest(
            new Uri('http://localhost/?install%5Baction%5D=' . $action),
            'GET',
            'php://input',
            [],
            [
                'SCRIPT_NAME' => '/index.php',
                'HTTP_HOST' => 'localhost',
                'SERVER_NAME' => 'localhost',
                'HTTPS' => 'off',
                'REMOTE_ADDR' => '127.0.0.1',
            ],
        ))->withQueryParams([
            'install' => [
                'action' => $action,
            ],
        ]);

        $outputBufferingLevel = ob_get_level();
        try {
            $container = Bootstrap::init(ClassLoadingInformation::getClassLoader(), true);
            $response = $container->get(Application::class)->handle($request);
        } finally {
            // Close a session Middleware\Maintenance may have started while
            // SYS.encryptionKey is still in $GLOBALS['TYPO3_CONF_VARS'], see ApplicationFailedLoginEmailTest.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }
            while (ob_get_level() > $outputBufferingLevel) {
                ob_end_clean();
            }
        }

        self::assertSame(403, $response->getStatusCode());
    }
}
