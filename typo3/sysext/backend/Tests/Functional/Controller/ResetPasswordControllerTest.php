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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use TYPO3\CMS\Backend\Authentication\PasswordReset;
use TYPO3\CMS\Backend\Controller\ResetPasswordController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\AuthenticationStyleInformation;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Exception as CoreException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Information;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\SystemResource\Identifier\SystemResourceIdentifierFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ResetPasswordControllerTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private ResetPasswordController $subject;
    private ServerRequestInterface $request;

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'backend' => [
                'loginHighlightColor' => '#abcdef',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $passwordResetStub = self::createStub(PasswordReset::class);
        $passwordResetStub->method('isEnabled')->willReturn(true);
        $passwordResetStub->method('isValidResetTokenFromRequest')->willReturn(true);
        $passwordResetStub->method('resetPassword')->willReturn(true);

        $this->subject = new ResetPasswordController(
            $this->get(Context::class),
            $this->get(Locales::class),
            $this->get(Features::class),
            $this->get(UriBuilder::class),
            $this->get(PageRenderer::class),
            $passwordResetStub,
            $this->get(Typo3Information::class),
            $this->get(AuthenticationStyleInformation::class),
            new ExtensionConfiguration(),
            $this->get(BackendViewFactory::class),
            $this->get(SystemResourceIdentifierFactory::class),
            new NullLogger(),
        );

        $normalizedParams = self::createStub(NormalizedParams::class);
        $normalizedParams->method('getSitePath')->willReturn('/');
        $this->request = new ServerRequest('https://example.com/typo3/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));

        $GLOBALS['BE_USER'] = new BackendUserAuthentication();
        $GLOBALS['BE_USER']->initializeUserSessionManager();
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    private function createSubjectWithDisabledPasswordReset(): ResetPasswordController
    {
        $passwordResetStub = self::createStub(PasswordReset::class);
        $passwordResetStub->method('isEnabled')->willReturn(false);

        return new ResetPasswordController(
            $this->get(Context::class),
            $this->get(Locales::class),
            $this->get(Features::class),
            $this->get(UriBuilder::class),
            $this->get(PageRenderer::class),
            $passwordResetStub,
            $this->get(Typo3Information::class),
            $this->get(AuthenticationStyleInformation::class),
            new ExtensionConfiguration(),
            $this->get(BackendViewFactory::class),
            $this->get(SystemResourceIdentifierFactory::class),
            new NullLogger(),
        );
    }

    #[Test]
    public function forgetPasswordFormActionRedirectsToLoginWhenPasswordResetIsDisabled(): void
    {
        $subject = $this->createSubjectWithDisabledPasswordReset();
        $GLOBALS['TYPO3_REQUEST'] = $this->request;
        $response = $subject->forgetPasswordFormAction($this->request);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/typo3/login', $response->getHeaderLine('location'));
    }

    #[Test]
    public function initiatePasswordResetActionRedirectsToLoginWhenPasswordResetIsDisabled(): void
    {
        $subject = $this->createSubjectWithDisabledPasswordReset();
        $request = $this->request->withParsedBody(['email' => 'admin@example.com']);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $subject->initiatePasswordResetAction($request);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/typo3/login', $response->getHeaderLine('location'));
    }

    #[Test]
    public function passwordResetActionRedirectsToLoginWhenPasswordResetIsDisabled(): void
    {
        $subject = $this->createSubjectWithDisabledPasswordReset();
        $GLOBALS['TYPO3_REQUEST'] = $this->request;
        $response = $subject->passwordResetAction($this->request);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/typo3/login', $response->getHeaderLine('location'));
    }

    #[Test]
    public function passwordResetFinishActionRedirectsToLoginWhenPasswordResetIsDisabled(): void
    {
        $subject = $this->createSubjectWithDisabledPasswordReset();
        $GLOBALS['TYPO3_REQUEST'] = $this->request;
        $response = $subject->passwordResetFinishAction($this->request);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/typo3/login', $response->getHeaderLine('location'));
    }

    #[Test]
    public function throwsPropagateResponseExceptionOnLoggedInUser(): void
    {
        $backendUser = new BackendUserAuthentication();
        $backendUser->user['uid'] = 13;
        $this->get(Context::class)->setAspect('backend.user', new UserAspect($backendUser));

        $this->expectExceptionCode(1618342858);
        $this->expectException(PropagateResponseException::class);
        $GLOBALS['TYPO3_REQUEST'] = $this->request;
        $this->subject->forgetPasswordFormAction($this->request);
    }

    #[Test]
    public function customStylingIsApplied(): void
    {
        $request = $this->request;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->forgetPasswordFormAction($request)->getBody()->__toString();
        self::assertStringContainsString('/*loginHighlightColor*/', $response);
        self::assertMatchesRegularExpression('/\.btn-login {.*--typo3-btn-bg: #abcdef;.*}.*\.card-login \.card-footer { border-color: #abcdef; }/s', $response);
    }

    #[Test]
    public function queryArgumentsAreKept(): void
    {
        $queryParams = [
            'loginProvider'  => '123456789',
            'redirect' => 'records',
            'redirectParams' => 'id=123',
        ];
        $request = $this->request->withQueryParams($queryParams);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        // Both views supply "go back" links which should contain the defined queryParams
        $expected = htmlspecialchars(http_build_query($queryParams));

        self::assertStringContainsString($expected, $this->subject->forgetPasswordFormAction($request)->getBody()->__toString());
        self::assertStringContainsString($expected, $this->subject->initiatePasswordResetAction($request)->getBody()->__toString());
        self::assertStringContainsString($expected, $this->subject->passwordResetAction($request)->getBody()->__toString());
    }

    #[Test]
    public function initiatePasswordResetValidatesGivenEmailAddress(): void
    {
        $request = $this->request->withParsedBody(['email' => 'email..email@example.com']);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        self::assertStringContainsString(
            'The entered email address is invalid. Please try again.',
            $this->subject->initiatePasswordResetAction($request)->getBody()->__toString()
        );
    }

    #[Test]
    public function resetPasswordFormUrlContainsQueryParameters(): void
    {
        $queryParams = [
            't'  => 'some-token-123',
            'i' => 'some-identifier-456',
            'e' => '1618401660',
        ];
        $request = $this->request->withQueryParams($queryParams);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        // Expect the form action to contain the necessary reset query params
        $expected = '<form action="/typo3/login/password-reset/finish?' . htmlspecialchars(http_build_query($queryParams));

        self::assertStringContainsString($expected, $this->subject->passwordResetAction($request)->getBody()->__toString());
    }

    public static function mailFailureIsLoggedDataProvider(): array
    {
        return [
            'message cannot be sent' => [new TransportException('Connection refused')],
            'transport cannot be created' => [new CoreException('Transport is not configured', 1291068569)],
        ];
    }

    #[DataProvider('mailFailureIsLoggedDataProvider')]
    #[Test]
    public function mailFailureIsLogged(\Exception $exception): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            'Password reset email to {email} could not be sent.',
            ['email' => 'editor@example.com', 'exception' => $exception]
        );
        $subject = $this->createSubjectWithFailingPasswordReset($exception, $logger);
        $request = $this->request->withParsedBody(['email' => 'editor@example.com']);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $response = $subject->initiatePasswordResetAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('editor@example.com', (string)$response->getBody());
        self::assertStringNotContainsString('typo3-forget-password-form', (string)$response->getBody());
    }

    #[Test]
    public function exceptionUnrelatedToMailDeliveryIsNotCaught(): void
    {
        $subject = $this->createSubjectWithFailingPasswordReset(new CoreException('Unrelated', 1797937365), new NullLogger());
        $request = $this->request->withParsedBody(['email' => 'editor@example.com']);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $this->expectException(CoreException::class);
        $this->expectExceptionCode(1797937365);
        $subject->initiatePasswordResetAction($request);
    }

    private function createSubjectWithFailingPasswordReset(\Exception $exception, LoggerInterface $logger): ResetPasswordController
    {
        $passwordResetStub = self::createStub(PasswordReset::class);
        $passwordResetStub->method('isEnabled')->willReturn(true);
        $passwordResetStub->method('initiateReset')->willThrowException($exception);

        return new ResetPasswordController(
            $this->get(Context::class),
            $this->get(Locales::class),
            $this->get(Features::class),
            $this->get(UriBuilder::class),
            $this->get(PageRenderer::class),
            $passwordResetStub,
            $this->get(Typo3Information::class),
            $this->get(AuthenticationStyleInformation::class),
            new ExtensionConfiguration(),
            $this->get(BackendViewFactory::class),
            $this->get(SystemResourceIdentifierFactory::class),
            $logger,
        );
    }
}
