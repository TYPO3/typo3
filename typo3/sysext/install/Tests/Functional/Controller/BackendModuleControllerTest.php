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

namespace TYPO3\CMS\Install\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Session\SessionManager;
use TYPO3\CMS\Install\Controller\BackendModuleController;
use TYPO3\CMS\Install\Service\SessionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendModuleControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['install'];

    public static function themeDataProvider(): iterable
    {
        yield 'user without a stored theme gets the default theme' => [null, '', 'fresh'];
        yield 'stored theme is kept' => ['classic', '', 'classic'];
        yield 'modern is the theme without an attribute' => ['modern', '', null];
        yield 'disabled field falls back to the default theme' => ['classic', 'setup.fields.theme.disabled = 1', 'fresh'];
        yield 'disabled field uses the theme from user TSconfig' => ['modern', "setup.fields.theme = classic\nsetup.fields.theme.disabled = 1", 'classic'];
    }

    #[DataProvider('themeDataProvider')]
    #[Test]
    public function installToolUsesThemeOfTheBackend(?string $storedTheme, string $userTsConfig, ?string $expectedTheme): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../../../core/Tests/Functional/Fixtures/be_users.csv');
        $this->getConnectionPool()->getConnectionForTable('be_users')->update('be_users', ['TSconfig' => $userTsConfig], ['uid' => 1]);
        $backendUser = $this->setUpBackendUser(1);
        unset($backendUser->uc['theme']);
        if ($storedTheme !== null) {
            $backendUser->uc['theme'] = $storedTheme;
        }
        $request = new ServerRequest('https://example.com/typo3/module/system/maintenance');
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $subject = new BackendModuleController(
            $this->get(ModuleTemplateFactory::class),
            self::createStub(SessionService::class),
            $this->get(SessionManager::class)->getSessionBackend('BE'),
        );

        $response = $subject->maintenanceAction($request);

        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $parameters);
        self::assertSame($expectedTheme, $parameters['install']['theme'] ?? null);
    }
}
