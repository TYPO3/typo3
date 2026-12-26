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

namespace TYPO3\CMS\PHPStan\Tests\Rules\Classes\InternalRequestPageByUrlRule\Fixtures;

use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

final class AllowedFixture
{
    public function urls(string $url, int $value): void
    {
        new InternalRequest();
        new InternalRequest('https://example.org/de/about-us');
        new InternalRequest('https://example.org/?foo=id&type=1&uid=1&l=1&tx_foo[id]=1&tx_foo[L]=1');
        new InternalRequest('https://example.org/#?id=1');
        new InternalRequest('https://example.org/id=1&L=1');
        new InternalRequest('https://example.org/?foo=' . $value . '&bar=' . $value);
        new InternalRequest("https://example.org/page-{$value}?foo={$value}");
        new InternalRequest($url);
    }

    public function requestMethods(InternalRequest $request, string $name, array $parameters): void
    {
        $request->withMountPoint(1, 2);
        $request->withQueryParameter('foo', 'id');
        $request->withQueryParameter($name, 1);
        $request->withQueryParameters(['foo' => 'id', 'tx_foo' => ['id' => 1, 'L' => 1]]);
        $request->withQueryParameters($parameters);
        $request->withQueryParameters($parameters + ['foo' => 1]);
        $request->withQueryParams(['foo' => 'bar']);
        $request->withParsedBody(['id' => 1]);
    }

    public function otherClasses(ServerRequest $request, OtherRequest $other): void
    {
        $request->withQueryParams(['id' => 1, 'L' => 1]);
        new ServerRequest('https://example.org/?id=1');
        $other->withPageId(1);
    }
}

final class OtherRequest
{
    public function withPageId(int $pageId): self
    {
        return $this;
    }
}
