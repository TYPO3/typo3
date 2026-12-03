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

namespace TYPO3\CMS\Core\ExpressionLanguage\FunctionsProvider;

use Symfony\Component\ExpressionLanguage\ConstantFunctionProvider;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

/**
 * Provides the "constant()" and "enum()" functions, restricted to the PHP_* constants,
 * the TYPO3 line break constants, the class constants and enum cases of the TYPO3\CMS
 * namespace and the constants listed in
 * $GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'].
 *
 * @internal
 */
final readonly class ConstantFunctionsProvider implements ExpressionFunctionProviderInterface
{
    private const DEFAULT_ALLOWED_CONSTANTS = [
        'PHP_*',
        'LF',
        'CR',
        'CRLF',
        'TYPO3\\CMS\\*::*',
    ];

    /**
     * @return ExpressionFunction[]
     */
    public function getFunctions(): array
    {
        $allowedConstants = array_filter(
            (array)($GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'] ?? []),
            static fn(mixed $constant): bool => is_string($constant) && $constant !== ''
        );
        return new ConstantFunctionProvider(
            array_values(array_unique([...self::DEFAULT_ALLOWED_CONSTANTS, ...$allowedConstants]))
        )->getFunctions();
    }
}
