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

namespace TYPO3\CMS\PHPStan\Tests\Rules\Classes\InternalRequestPageByUrlRule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use TYPO3\CMS\PHPStan\Rules\Classes\InternalRequestPageByUrlRule;

/**
 * @extends RuleTestCase<InternalRequestPageByUrlRule>
 */
final class InternalRequestPageByUrlRuleTest extends RuleTestCase
{
    private const string TIP = 'Request the URL of the page instead, for example "https://example.org/de/about-us".';

    protected function getRule(): Rule
    {
        return new InternalRequestPageByUrlRule();
    }

    public function testDisallowedParametersAreReported(): void
    {
        // The fixture classes are not autoloaded, but needed to resolve the constant and the subclass
        require_once __DIR__ . '/Fixtures/DisallowedFixture.php';
        $this->analyse([__DIR__ . '/Fixtures/DisallowedFixture.php'], [
            ['InternalRequest->withPageId() adds the query parameter "id".', 28, self::TIP],
            ['InternalRequest->withLanguageId() adds the query parameter "L".', 29, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 30, self::TIP],
            ['InternalRequest->withLanguageId() adds the query parameter "L".', 30, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 31, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 32, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 33, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 35, self::TIP],
            ['InternalRequest->withLanguageId() adds the query parameter "L".', 36, self::TIP],
            ['InternalRequest->withQueryParameter() adds the query parameter "id".', 41, self::TIP],
            ['InternalRequest->withQueryParameter() adds the query parameter "L".', 42, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "id".', 43, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "id".', 44, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "L".', 44, self::TIP],
            ['InternalRequest->withQueryParams() adds the query parameter "L".', 45, self::TIP],
            ['InternalRequest->withQueryParameter() adds the query parameter "id".', 46, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "id".', 51, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "id".', 52, self::TIP],
            ['InternalRequest->withQueryParams() adds the query parameter "L".', 55, self::TIP],
            ['InternalRequest->withQueryParameters() adds the query parameter "id".', 60, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 65, self::TIP],
            ['URL of InternalRequest contains the query parameter "L".', 66, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 67, self::TIP],
            ['URL of InternalRequest contains the query parameter "L".', 67, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 68, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 69, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 70, self::TIP],
            ['URL of InternalRequest contains the query parameter "L".', 71, self::TIP],
            ['URL of InternalRequest contains the query parameter "L".', 72, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 73, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 74, self::TIP],
            ['InternalRequest->withPageId() adds the query parameter "id".', 79, self::TIP],
            ['URL of InternalRequest contains the query parameter "id".', 80, self::TIP],
        ]);
    }

    public function testOtherRequestsAreNotReported(): void
    {
        require_once __DIR__ . '/Fixtures/AllowedFixture.php';
        $this->analyse([__DIR__ . '/Fixtures/AllowedFixture.php'], []);
    }
}
