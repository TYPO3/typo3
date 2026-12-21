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
use TYPO3\CMS\Backend\Middleware\ContentSecurityPolicyReporter;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Middleware\AbstractContentSecurityPolicyReporter;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Reporting\ReportRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContentSecurityPolicyReporterTest extends FunctionalTestCase
{
    private const VALID_DETAILS = [
        'document-uri' => 'https://example.com/typo3/module/web/layout',
        'referrer' => 'https://example.com/typo3/',
        'blocked-uri' => 'https://evil.example.org/script.js',
        'source-file' => 'https://example.com/typo3/main.js',
        'violated-directive' => 'script-src-elem',
        'effective-directive' => 'script-src-elem',
        'original-policy' => "default-src 'self'",
        'disposition' => 'enforce',
        'line-number' => 12,
        'column-number' => 34,
        'status-code' => 200,
        'script-sample' => 'alert(1)',
    ];

    #[Test]
    public function validReportIsStoredUnchanged(): void
    {
        $response = $this->dispatch(json_encode(['csp-report' => self::VALID_DETAILS]));

        self::assertSame(201, $response->getStatusCode());
        $reports = $this->get(ReportRepository::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame(self::VALID_DETAILS, $reports[0]->details->getArrayCopy());
    }

    private function dispatch(string $payload, array $headers = []): ResponseInterface
    {
        $body = new Stream('php://temp', 'rw');
        $body->write($payload);
        $body->rewind();
        $requestTime = '1771490230000000';
        $serverParams = [
            'HTTP_HOST' => 'example.com',
            'HTTPS' => 'on',
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_URI' => '/typo3/@http-reporting?csp=report',
        ];
        $request = new ServerRequest(
            'https://example.com/typo3/@http-reporting?csp=report',
            'POST',
            $body,
            array_merge(['Content-Type' => 'application/csp-report'], $headers),
            $serverParams
        );
        $request = $request
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($serverParams))
            ->withQueryParams([
                'csp' => 'report',
                'requestTime' => $requestTime,
                'requestHash' => $this->get(HashService::class)->hmac($requestTime, AbstractContentSecurityPolicyReporter::class),
            ]);
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(null, 404);
            }
        };
        return $this->get(ContentSecurityPolicyReporter::class)->process($request, $handler);
    }

    #[Test]
    public function reportExceedingSizeLimitIsRejected(): void
    {
        $details = self::VALID_DETAILS;
        $details['original-policy'] = str_repeat('a', 65536);

        $response = $this->dispatch(json_encode(['csp-report' => $details]));

        self::assertSame(413, $response->getStatusCode());
        self::assertCount(0, $this->get(ReportRepository::class)->findAll());
    }

    #[Test]
    public function reportWithContentLengthExceedingSizeLimitIsRejected(): void
    {
        $response = $this->dispatch(json_encode(['csp-report' => self::VALID_DETAILS]), ['Content-Length' => '65537']);

        self::assertSame(413, $response->getStatusCode());
        self::assertCount(0, $this->get(ReportRepository::class)->findAll());
    }

    #[Test]
    public function unknownKeysAndInvalidValuesAreRemovedFromReport(): void
    {
        $details = self::VALID_DETAILS;
        $details['unknown-key'] = 'unknown';
        $details['referrer'] = ['nested' => 'value'];
        $details['source-file'] = 123;
        $details['line-number'] = '12';

        $response = $this->dispatch(json_encode(['csp-report' => $details]));

        self::assertSame(201, $response->getStatusCode());
        $reports = $this->get(ReportRepository::class)->findAll();
        self::assertCount(1, $reports);
        $expected = self::VALID_DETAILS;
        unset($expected['referrer'], $expected['source-file'], $expected['line-number']);
        self::assertSame($expected, $reports[0]->details->getArrayCopy());
    }

    #[Test]
    public function scriptSampleIsTruncated(): void
    {
        $details = self::VALID_DETAILS;
        $details['script-sample'] = str_repeat('ä', 100);

        $response = $this->dispatch(json_encode(['csp-report' => $details]));

        self::assertSame(201, $response->getStatusCode());
        $reports = $this->get(ReportRepository::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame(str_repeat('ä', 40), $reports[0]->details['script-sample']);
    }

    #[Test]
    public function reportWithoutDetailsStructureIsIgnored(): void
    {
        $response = $this->dispatch(json_encode(['csp-report' => 'not-an-object']));

        self::assertSame(201, $response->getStatusCode());
        self::assertCount(0, $this->get(ReportRepository::class)->findAll());
    }

    public static function browserExtensionReportIsNotStoredDataProvider(): \Generator
    {
        yield 'inline script with extension scheme as source file' => [
            ['blocked-uri' => 'inline', 'source-file' => 'moz-extension'],
        ];
        yield 'extension URL as source file' => [
            ['blocked-uri' => 'inline', 'source-file' => 'safari-web-extension://abcdef/content.js'],
        ];
        yield 'extension scheme as blocked URI' => [
            ['blocked-uri' => 'chrome-extension'],
        ];
        yield 'extension URL as blocked URI' => [
            ['blocked-uri' => 'chrome-extension://abcdef/script.js'],
        ];
    }

    #[DataProvider('browserExtensionReportIsNotStoredDataProvider')]
    #[Test]
    public function browserExtensionReportIsNotStored(array $details): void
    {
        $response = $this->dispatch(json_encode(['csp-report' => array_merge(self::VALID_DETAILS, $details)]));

        self::assertSame(201, $response->getStatusCode());
        self::assertCount(0, $this->get(ReportRepository::class)->findAll());
    }

    #[Test]
    public function reportWithExtensionSchemeInUrlPathIsStored(): void
    {
        $details = self::VALID_DETAILS;
        $details['blocked-uri'] = 'https://example.org/chrome-extension://script.js';
        $details['source-file'] = 'https://example.org/moz-extension';

        $this->dispatch(json_encode(['csp-report' => $details]));

        self::assertCount(1, $this->get(ReportRepository::class)->findAll());
    }
}
