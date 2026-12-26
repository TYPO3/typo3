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

use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

final class DisallowedFixture
{
    private const string URL = 'https://example.org/?id=1';

    public function helperMethods(InternalRequest $request, ?InternalRequest $nullable): void
    {
        $request->withPageId(1);
        $request->withLanguageId(1);
        new InternalRequest()->withPageId(1)->withLanguageId(1);
        $request->WITHPAGEID(1);
        $nullable?->withPageId(1);
        $nullable->withPageId(1);
        new InternalRequest()
            ->withPageId(1)
            ->withLanguageId(1);
    }

    public function queryParameters(InternalRequest $request, string $value): void
    {
        $request->withQueryParameter('id', 1);
        $request->withQueryParameter('L', 1);
        $request->withQueryParameters(['foo' => 'bar', 'id' => $value]);
        $request->withQueryParameters(['id' => 1, 'L' => 1]);
        $request->withQueryParams(['L' => 1]);
        $request->withQueryParameter(value: 1, parameterName: 'id');
    }

    public function partlyKnownQueryParameters(InternalRequest $request, array $more, bool $flag): void
    {
        $request->withQueryParameters(array_merge($more, ['id' => 1]));
        $request->withQueryParameters(['id' => 1] + $more);
        $parameters = $more;
        $parameters['L'] = 1;
        $request->withQueryParams($parameters);
        $optional = ['foo' => 1];
        if ($flag) {
            $optional['id'] = 1;
        }
        $request->withQueryParameters($optional);
    }

    public function urls(int $pageId, bool $flag): void
    {
        new InternalRequest('https://example.org/?id=1');
        new InternalRequest('https://example.org/index.php?foo=bar&L=1#c1');
        new InternalRequest('https://example.org/?id=1&L=1');
        new InternalRequest(self::URL);
        new InternalRequest('https://example.org/?id=' . $pageId);
        new InternalRequest("https://example.org/?id={$pageId}&foo=1");
        new InternalRequest('https://example.org/?foo=' . $pageId . '&L=' . $pageId);
        new InternalRequest($flag ? 'https://example.org/' : 'https://example.org/?L=1');
        new InternalRequest(uri: 'https://example.org/?id=1');
        new InternalRequest('https://example.org/?id[]=1');
    }

    public function subclass(CustomInternalRequest $request): void
    {
        $request->withPageId(1);
        new CustomInternalRequest('https://example.org/?id=1');
    }
}

class CustomInternalRequest extends InternalRequest {}
