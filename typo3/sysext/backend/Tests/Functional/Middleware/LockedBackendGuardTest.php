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

namespace TYPO3\CMS\Backend\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Authentication\BackendLocker;
use TYPO3\CMS\Backend\Exception\BackendAccessDeniedException;
use TYPO3\CMS\Backend\Exception\BackendLockedException;
use TYPO3\CMS\Backend\Middleware\LockedBackendGuard;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LockedBackendGuardTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    private BackendLocker $backendLocker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backendLocker = $this->get(BackendLocker::class);
    }

    protected function tearDown(): void
    {
        if ($this->backendLocker->isLocked()) {
            $this->backendLocker->unlock();
        }
        parent::tearDown();
    }

    public static function lockFileContentDataProvider(): array
    {
        return [
            'without redirect' => [''],
            'with redirect' => ['https://example.com/maintenance'],
        ];
    }

    #[DataProvider('lockFileContentDataProvider')]
    #[Test]
    public function lockedBackendIsReportedAsJsonIfRequested(string $lockFileContent): void
    {
        $this->backendLocker->lockBackend($lockFileContent);

        $response = $this->process($this->createRequest()->withHeader('Accept', 'application/json'));

        self::assertSame(200, $response->getStatusCode());
        $content = json_decode((string)$response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($content['login']['locked']);
        self::assertFalse($content['login']['timed_out']);
    }

    #[Test]
    public function lockedBackendRedirectsBrowserRequestIfRedirectIsConfigured(): void
    {
        $this->backendLocker->lockBackend('https://example.com/maintenance');

        $response = $this->process($this->createRequest()->withHeader('Accept', 'text/html'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://example.com/maintenance', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function lockedBackendThrowsExceptionForBrowserRequestWithoutRedirect(): void
    {
        $this->backendLocker->lockBackend('');

        $this->expectException(BackendLockedException::class);
        $this->expectExceptionCode(1517949793);

        $this->process($this->createRequest()->withHeader('Accept', 'text/html'));
    }

    #[Test]
    public function mismatchingIpAddressIsNotReportedAsLockedBackend(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['IPmaskList'] = '192.168.1.*';

        $this->expectException(BackendAccessDeniedException::class);
        $this->expectExceptionCode(1517949792);

        $this->process($this->createRequest()->withHeader('Accept', 'application/json'));
    }

    #[Test]
    public function requestIsHandledIfBackendIsNotLocked(): void
    {
        self::assertSame(204, $this->process($this->createRequest())->getStatusCode());
    }

    private function createRequest(): ServerRequestInterface
    {
        $serverParams = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/index.php'];
        $request = new ServerRequest('https://example.com/typo3/ajax/login/timedout', 'GET', null, [], $serverParams);
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    private function process(ServerRequestInterface $request): ResponseInterface
    {
        $requestHandler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(null, 204);
            }
        };
        return (new LockedBackendGuard($this->backendLocker))->process($request, $requestHandler);
    }
}
