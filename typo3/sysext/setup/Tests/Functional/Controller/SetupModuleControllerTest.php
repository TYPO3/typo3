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

namespace TYPO3\CMS\Setup\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Setup\Controller\SetupModuleController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SetupModuleControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['setup'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
    }

    #[Test]
    public function mainActionDoesNotStoreEmailDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.email.disabled = 1');
        $this->submitSetupModule(['email' => 'attacker@example.com']);
        $row = $this->getConnectionPool()->getConnectionForTable('be_users')
            ->select(['email'], 'be_users', ['uid' => 1])->fetchAssociative();
        self::assertSame('', (string)$row['email']);
    }

    #[Test]
    public function mainActionDoesNotStoreRealNameDisabledByUserTsConfig(): void
    {
        $this->setUserTsConfig('setup.fields.realName.disabled = 1');
        $this->submitSetupModule(['realName' => 'Changed']);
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
        $this->submitSetupModule(['password' => 'N3w-Passw0rd!xyz', 'password2' => 'N3w-Passw0rd!xyz']);
        $passwordAfter = $connection->select(['password'], 'be_users', ['uid' => 1])->fetchOne();
        self::assertSame($passwordBefore, $passwordAfter);
    }

    #[Test]
    public function mainActionStoresRenderedEmailRealNameAndPassword(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('be_users');
        $passwordBefore = $connection->select(['password'], 'be_users', ['uid' => 1])->fetchOne();
        $this->submitSetupModule([
            'email' => 'new@example.com',
            'realName' => 'Changed',
            'password' => 'N3w-Passw0rd!xyz',
            'password2' => 'N3w-Passw0rd!xyz',
        ]);
        $row = $connection->select(['email', 'realName', 'password'], 'be_users', ['uid' => 1])->fetchAssociative();
        self::assertSame('new@example.com', $row['email']);
        self::assertSame('Changed', $row['realName']);
        self::assertNotSame($passwordBefore, $row['password']);
    }

    private function setUserTsConfig(string $tsConfig): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('be_users')
            ->update('be_users', ['TSconfig' => $tsConfig], ['uid' => 1]);
    }

    private function submitSetupModule(array $backendUserFields): void
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $normalizedParams->method('getRequestUri')->willReturn('/typo3/setup');
        $request = (new ServerRequest('https://example.com/typo3/setup', 'POST'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('route', new Route('/module/user/setup', ['packageName' => 'typo3/cms-setup', '_identifier' => 'user_setup']));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $formToken = $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('BE user setup', 'edit');
        $request = $request->withParsedBody([
            'formToken' => $formToken,
            'data' => [
                'save' => 1,
                'setValuesToDefault' => '',
                'titleLen' => '50',
                'be_users' => $backendUserFields + ['lang' => 'default'],
            ],
        ]);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $this->get(SetupModuleController::class)->mainAction($request);
    }
}
