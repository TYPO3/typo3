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

namespace TYPO3\CMS\Core\Tests\Unit\Html;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Html\DefaultSanitizerBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DefaultSanitizerBuilderTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    public static function sanitizedLinksDataProvider(): \Generator
    {
        yield 'external url is kept' => ['<a href="https://example.com/x">link</a>', '<a href="https://example.com/x">link</a>'];
        yield 'mailto is kept' => ['<a href="mailto:info@example.com">link</a>', '<a href="mailto:info@example.com">link</a>'];
        yield 'anchor is kept' => ['<a href="#anchor">link</a>', '<a href="#anchor">link</a>'];
        yield 'relative path is kept' => ['<a href="page.html">link</a>', '<a href="page.html">link</a>'];
        yield 'typo3 page link is kept' => ['<a href="t3://page?uid=1">link</a>', '<a href="t3://page?uid=1">link</a>'];
        yield 'typo3 file link is kept' => ['<a href="t3://file?uid=5">link</a>', '<a href="t3://file?uid=5">link</a>'];
        yield 'javascript link is removed' => ['<a href="javascript:alert(1)">link</a>', '<a>link</a>'];
        yield 'typo3 uri in image source removes the image' => ['<img src="t3://file?uid=5">', ''];
    }

    #[DataProvider('sanitizedLinksDataProvider')]
    #[Test]
    public function sanitizeWithoutRequestDoesNotThrow(string $html, string $expected): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);

        self::assertSame($expected, (new DefaultSanitizerBuilder())->build()->sanitize($html));
    }

    #[Test]
    public function sanitizeWithRequestWithoutNormalizedParamsDoesNotThrow(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = new ServerRequest('https://example.com/');

        self::assertSame('<a>link</a>', (new DefaultSanitizerBuilder())->build()->sanitize('<a href="javascript:alert(1)">link</a>'));
    }

    #[DataProvider('sanitizedLinksDataProvider')]
    #[Test]
    public function sanitizeWithRequestReturnsSameResultAsWithout(string $html, string $expected): void
    {
        $serverParams = ['HTTP_HOST' => 'example.com', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php'];
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/', 'GET', 'php://input', [], $serverParams))
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($serverParams));

        self::assertSame($expected, (new DefaultSanitizerBuilder())->build()->sanitize($html));
    }

    #[Test]
    public function absolutePathIsKeptWithoutRequest(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);

        self::assertSame(
            '<a href="/fileadmin/a.pdf">link</a>',
            (new DefaultSanitizerBuilder())->build()->sanitize('<a href="/fileadmin/a.pdf">link</a>')
        );
    }
}
