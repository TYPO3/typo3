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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\Security\SudoModeController;
use TYPO3\CMS\Backend\Security\SudoMode\Access\AccessClaim;
use TYPO3\CMS\Backend\Security\SudoMode\Access\AccessStorage;
use TYPO3\CMS\Backend\Security\SudoMode\Access\RouteAccessSubject;
use TYPO3\CMS\Backend\Security\SudoMode\Access\ServerRequestInstruction;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SudoModeControllerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_core.csv');
    }

    public static function verifyActionAnswersDependingOnClaimExpirationDataProvider(): \Generator
    {
        yield 'expired claim' => [
            'expirationOffset' => -1,
            'expectedStatusCode' => 400,
            'expectedMessage' => 'verificationExpired',
        ];
        yield 'valid claim' => [
            'expirationOffset' => 300,
            'expectedStatusCode' => 403,
            'expectedMessage' => 'invalidPassword',
        ];
    }

    #[Test]
    #[DataProvider('verifyActionAnswersDependingOnClaimExpirationDataProvider')]
    public function verifyActionAnswersDependingOnClaimExpiration(int $expirationOffset, int $expectedStatusCode, string $expectedMessage): void
    {
        $this->setUpBackendUser(1);
        $claim = new AccessClaim(
            ServerRequestInstruction::createForServerRequest(new ServerRequest('https://example.com/typo3/module/test')),
            $GLOBALS['EXEC_TIME'] + $expirationOffset,
            null,
            null,
            new RouteAccessSubject('/module/test'),
        );
        $this->get(AccessStorage::class)->addClaim($claim);
        $subject = $this->get(SudoModeController::class);
        $verifyUri = $subject->buildVerifyActionUriForClaim($claim);
        parse_str($verifyUri->getQuery(), $queryParams);
        $request = (new ServerRequest($verifyUri, 'POST'))
            ->withQueryParams($queryParams)
            ->withParsedBody(['password' => 'not-the-password']);

        $response = $subject->verifyAction($request);

        self::assertSame($expectedStatusCode, $response->getStatusCode());
        self::assertSame(['message' => $expectedMessage], json_decode((string)$response->getBody(), true));
    }

    #[Test]
    public function labelsExplainUserPasswordWithoutSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);

        $labels = $this->get(SudoModeController::class)->buildLabels();

        self::assertStringContainsString('your user password', $labels['sudoModeUserPasswordExplanation']);
    }

    #[Test]
    public function labelsNameOriginalUserInSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->setAndSaveSessionData('backuserid', 1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);

        $labels = $this->get(SudoModeController::class)->buildLabels();

        self::assertStringContainsString('"admin"', $labels['sudoModeUserPasswordExplanation']);
    }

    #[Test]
    public function verificationUsernameIsCurrentUserWithoutSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);

        self::assertSame('editor', $this->get(SudoModeController::class)->getVerificationUsername());
    }

    #[Test]
    public function verificationUsernameIsOriginalUserInSwitchUserMode(): void
    {
        $this->setUpBackendUser(2);
        $GLOBALS['BE_USER']->setAndSaveSessionData('backuserid', 1);

        self::assertSame('admin', $this->get(SudoModeController::class)->getVerificationUsername());
    }
}
