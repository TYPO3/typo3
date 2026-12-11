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

namespace TYPO3\CMS\Core\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;
use TYPO3\CMS\Core\Http\AbstractApplication;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AbstractApplicationTest extends UnitTestCase
{
    public static function sendResponseKeepsStatusCodeWithWwwAuthenticateHeaderDataProvider(): array
    {
        return [
            'bad request' => [400],
            'unauthorized' => [401],
            'forbidden' => [403],
        ];
    }

    /**
     * header() is only effective while no output was sent, which requires a process of its own
     */
    #[Test]
    #[DataProvider('sendResponseKeepsStatusCodeWithWwwAuthenticateHeaderDataProvider')]
    #[RunInSeparateProcess]
    public function sendResponseKeepsStatusCodeWithWwwAuthenticateHeader(int $statusCode): void
    {
        // The CLI SAPI starts without a status code, a web SAPI starts with 200
        http_response_code(200);
        $subject = new class extends AbstractApplication {
            public function emit(ResponseInterface $response): void
            {
                $this->sendResponse($response);
            }
        };
        $subject->emit(new Response(null, $statusCode, ['WWW-Authenticate' => 'Bearer error="insufficient_scope"']));
        self::assertSame($statusCode, http_response_code());
    }

    public static function sendResponseKeepsCookiesSetWithSetcookieDataProvider(): array
    {
        return [
            'no cookie in response' => [
                [],
            ],
            'one cookie in response' => [
                ['fe_typo_user=abc; path=/; httponly'],
            ],
            'two cookies in response' => [
                ['fe_typo_user=abc; path=/; httponly', 'other_cookie=def; path=/'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('sendResponseKeepsCookiesSetWithSetcookieDataProvider')]
    public function sendResponseKeepsCookiesSetWithSetcookie(array $responseCookies): void
    {
        // Cookies get lost when sendResponse() hands the PSR-7 response over to PHP's header list,
        // which only exists in a web SAPI. A functional test can not cover this: it runs in the CLI
        // SAPI as well, and its frontend requests end with Application->handle(), which returns the
        // PSR-7 response without sending it. PHP's built-in web server is used to get a real HTTP
        // response. Binding to port 0 lets the system pick a free port for it.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $server = new Process(
            [PHP_BINARY, '-S', $address, __DIR__ . '/Fixtures/SendResponseWithNativeCookie.php'],
            null,
            ['TYPO3_TEST_RESPONSE_COOKIES' => json_encode($responseCookies, JSON_THROW_ON_ERROR)]
        );
        $server->start();
        try {
            $deadline = microtime(true) + 10;
            while (($connection = @fsockopen('tcp://' . $address)) === false && microtime(true) < $deadline) {
                usleep(50000);
            }
            self::assertNotFalse($connection, 'Built-in web server did not start: ' . $server->getErrorOutput());
            fclose($connection);
            $stream = fopen('http://' . $address . '/', 'r');
            $headers = stream_get_meta_data($stream)['wrapper_data'];
            $body = stream_get_contents($stream);
            fclose($stream);
        } finally {
            $server->stop(0);
        }

        self::assertSame('ok', $body, $server->getErrorOutput());
        $setCookieHeaders = array_values(array_filter(
            $headers,
            static fn(string $header): bool => stripos($header, 'Set-Cookie:') === 0
        ));
        $expected = array_merge(
            ['Set-Cookie: native_cookie=1; path=/'],
            array_map(static fn(string $cookie): string => 'Set-Cookie: ' . $cookie, $responseCookies)
        );
        self::assertSame($expected, $setCookieHeaders);
    }
}
