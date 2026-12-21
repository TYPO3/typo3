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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\SetupModuleController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SetupModuleControllerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
    }

    #[Test]
    public function mainActionRendersUserSettingsFields(): void
    {
        $html = $this->renderSetupModule();
        self::assertStringContainsString('user_settings__emailMeAtLogin', $html);
        self::assertStringContainsString('[be_users__password]', $html);
        self::assertStringContainsString('user_settings__password2', $html);
    }

    #[Test]
    public function mainActionDoesNotRenderFieldDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.emailMeAtLogin.disabled = 1');
        $html = $this->renderSetupModule();
        self::assertStringNotContainsString('user_settings__emailMeAtLogin', $html);
        self::assertStringContainsString('user_settings__titleLen', $html);
    }

    #[Test]
    public function mainActionDisablingPasswordAlsoHidesPasswordConfirmation(): void
    {
        $this->setUserTsConfig('setup.fields.password.disabled = 1');
        $html = $this->renderSetupModule();
        self::assertStringNotContainsString('[be_users__password]', $html);
        self::assertStringNotContainsString('user_settings__password2', $html);
    }

    #[Test]
    public function mainActionRendersOverriddenFieldsAsDisabled(): void
    {
        $this->setUserTsConfig("setup.override.emailMeAtLogin = 1\nsetup.override.startModule = dashboard");
        $html = $this->renderSetupModule();
        self::assertStringContainsString('disabled', $this->extractFormElementTag($html, 'user_settings__emailMeAtLogin'));
        self::assertStringContainsString('disabled', $this->extractFormElementTag($html, 'user_settings__startModule'));
        self::assertStringNotContainsString('disabled', $this->extractFormElementTag($html, 'user_settings__titleLen'));
    }

    #[Test]
    public function mainActionDoesNotStoreEmailDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.email.disabled = 1');
        $this->submitSetupModule(['be_users__email' => 'attacker@example.com']);
        $row = $this->getConnectionPool()->getConnectionForTable('be_users')
            ->select(['email'], 'be_users', ['uid' => 1])->fetchAssociative();
        self::assertSame('', (string)$row['email']);
    }

    #[Test]
    public function mainActionDoesNotStoreRealNameDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.realName.disabled = 1');
        $this->submitSetupModule(['be_users__realName' => 'Changed']);
        $row = $this->getConnectionPool()->getConnectionForTable('be_users')
            ->select(['realName'], 'be_users', ['uid' => 1])->fetchAssociative();
        self::assertSame('', (string)$row['realName']);
    }

    #[Test]
    public function mainActionDoesNotStorePasswordDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.password.disabled = 1');
        $connection = $this->getConnectionPool()->getConnectionForTable('be_users');
        $passwordBefore = $connection->select(['password'], 'be_users', ['uid' => 1])->fetchOne();
        $this->submitSetupModule([
            'be_users__password' => 'N3w-Passw0rd!xyz',
            'user_settings__password2' => 'N3w-Passw0rd!xyz',
        ]);
        $passwordAfter = $connection->select(['password'], 'be_users', ['uid' => 1])->fetchOne();
        self::assertSame($passwordBefore, $passwordAfter);
    }

    #[Test]
    public function mainActionStoresRenderedEmailRealNameAndPassword(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('be_users');
        $passwordBefore = $connection->select(['password'], 'be_users', ['uid' => 1])->fetchOne();
        $this->submitSetupModule([
            'be_users__email' => 'new@example.com',
            'be_users__realName' => 'Changed',
            'be_users__password' => 'N3w-Passw0rd!xyz',
            'user_settings__password2' => 'N3w-Passw0rd!xyz',
        ]);
        $row = $connection->select(['email', 'realName', 'password'], 'be_users', ['uid' => 1])->fetchAssociative();
        self::assertSame('new@example.com', $row['email']);
        self::assertSame('Changed', $row['realName']);
        self::assertNotSame($passwordBefore, $row['password']);
    }

    private function submitSetupModule(array $fields): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $normalizedParams->method('getRequestUri')->willReturn('/typo3/setup');
        $request = (new ServerRequest('https://example.com/typo3/setup', 'POST'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('route', new Route('/module/user/setup', ['packageName' => 'typo3/cms-backend', '_identifier' => 'user_setup']));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $formToken = $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('BE user setup', 'edit');
        $request = $request->withParsedBody([
            'formToken' => $formToken,
            'data' => [
                'save' => 1,
                'be_users_settings' => [1 => $fields + ['user_settings__titleLen' => '50']],
            ],
        ]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $this->get(SetupModuleController::class)->mainAction($request);
    }

    private function extractFormElementTag(string $html, string $tcaFieldName): string
    {
        $matchCount = preg_match(
            '/<(?:input|select)\b[^>]*\[' . preg_quote($tcaFieldName, '/') . '\][^>]*>/',
            $html,
            $matches
        );
        self::assertSame(1, $matchCount, 'Form element for field "' . $tcaFieldName . '" not found');
        return $matches[0];
    }

    private function setUserTsConfig(string $tsConfig): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('be_users')
            ->update('be_users', ['TSconfig' => $tsConfig], ['uid' => 1]);
    }

    private function renderSetupModule(): string
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $normalizedParams->method('getRequestUri')->willReturn('/typo3/setup');
        $request = (new ServerRequest('https://example.com/typo3/setup'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('route', new Route('/module/user/setup', ['packageName' => 'typo3/cms-backend', '_identifier' => 'user_setup']));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->get(SetupModuleController::class)->mainAction($request);
        return (string)$response->getBody();
    }
}
