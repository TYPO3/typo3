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

namespace TYPO3\CMS\Core\Tests\Unit\ExpressionLanguage;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\ExpressionLanguage\Exception\RuntimeException;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\ExpressionLanguage\DefaultProvider;
use TYPO3\CMS\Core\ExpressionLanguage\FunctionsProvider\DefaultFunctionsProvider;
use TYPO3\CMS\Core\ExpressionLanguage\ProviderConfigurationLoader;
use TYPO3\CMS\Core\ExpressionLanguage\Resolver;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Tests\Unit\Utility\AccessibleProxies\ExtensionManagementUtilityAccessibleProxy;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ResolverTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        GeneralUtility::addInstance(ProviderConfigurationLoader::class, new ProviderConfigurationLoader(
            ExtensionManagementUtilityAccessibleProxy::getPackageManager(),
            new NullFrontend('test'),
            'ExpressionLanguageProviders'
        ));
    }

    public function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    public static function basicExpressionsDataProvider(): array
    {
        return [
            '1+1' => ['1+1', 2],
            '1 < 2' => ['1 < 2', true],
            '2 < 1' => ['2 < 1', false],
            'true' => ['true', true],
            'false' => ['false', false],
            'true != false' => ['true != false', true],
            'true < false' => ['true < false', false],
        ];
    }

    #[DataProvider('basicExpressionsDataProvider')]
    #[Test]
    public function basicExpressionHandlingResultsWorksAsExpected(string $expression, mixed $expectedResult): void
    {
        $defaultProvider = new DefaultProvider(new Typo3Version(), new Context(), new Features());
        GeneralUtility::addInstance(DefaultProvider::class, $defaultProvider);
        $expressionLanguageResolver = new Resolver('default', []);
        self::assertSame($expectedResult, $expressionLanguageResolver->evaluate($expression));
    }

    public static function allowedConstantsDataProvider(): array
    {
        return [
            'PHP constant' => ['constant("PHP_INT_MAX")', PHP_INT_MAX],
            'TYPO3 global constant' => ['constant("LF")', "\n"],
            'TYPO3 class constant' => ['constant("TYPO3\\\\CMS\\\\Core\\\\Database\\\\Connection::PARAM_INT")', Connection::PARAM_INT],
            'TYPO3 enum case' => ['enum("TYPO3\\\\CMS\\\\Core\\\\Type\\\\ContextualFeedbackSeverity::OK")', ContextualFeedbackSeverity::OK],
        ];
    }

    #[DataProvider('allowedConstantsDataProvider')]
    #[Test]
    public function allowedConstantsAreResolvedWithoutDeprecation(string $expression, mixed $expectedResult): void
    {
        GeneralUtility::addInstance(DefaultProvider::class, new DefaultProvider(new Typo3Version(), new Context(), new Features()));
        $expressionLanguageResolver = new Resolver('default', []);
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;
            return true;
        }, E_USER_DEPRECATED);
        try {
            $result = $expressionLanguageResolver->evaluate($expression);
        } finally {
            restore_error_handler();
        }
        self::assertSame($expectedResult, $result);
        self::assertSame([], $deprecations);
    }

    #[Test]
    public function constantNotAllowedByDefaultIsRejected(): void
    {
        GeneralUtility::addInstance(DefaultProvider::class, new DefaultProvider(new Typo3Version(), new Context(), new Features()));
        $expressionLanguageResolver = new Resolver('default', []);
        $this->expectException(RuntimeException::class);
        $expressionLanguageResolver->evaluate('constant("E_ALL")');
    }

    #[BackupGlobals(true)]
    #[Test]
    public function constantAllowedByConfigurationIsResolved(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['expressionLanguage']['allowedConstants'][] = 'E_*';
        GeneralUtility::addInstance(DefaultProvider::class, new DefaultProvider(new Typo3Version(), new Context(), new Features()));
        $expressionLanguageResolver = new Resolver('default', []);
        self::assertSame(E_ALL, $expressionLanguageResolver->evaluate('constant("E_ALL")'));
    }

    public static function basicExpressionsWithVariablesDataProvider(): array
    {
        return [
            'var1 + var2' => ['var1 + var2', 3],
            'var1 < contextVar' => ['var1 < contextVar', true],
            'contextVar > var2' => ['contextVar > var2', true],
            'var1 < var2' => ['var1 < var2', true],
            'var2 < var1' => ['var2 < var1', false],
            'varArray' => ['varArray', ['foo' => 'bar']],
            'varTrue' => ['varTrue', true],
            'varFalse' => ['varFalse', false],
            'varTrue != varFalse' => ['varTrue != varFalse', true],
            'varTrue < varFalse' => ['varTrue < varFalse', false],
        ];
    }

    #[DataProvider('basicExpressionsWithVariablesDataProvider')]
    #[Test]
    public function basicExpressionHandlingWithCustomVariablesWorksAsExpected(string $expression, mixed $expectedResult): void
    {
        $contextStub = self::createStub(DefaultProvider::class);
        $contextStub->method('getExpressionLanguageProviders')->willReturn([]);
        $contextStub->method('getExpressionLanguageVariables')->willReturn([
            'var1' => '1',
            'var2' => '2',
            'varTrue' => true,
            'varFalse' => false,
            'varArray' => ['foo' => 'bar'],
        ]);
        GeneralUtility::addInstance(DefaultProvider::class, $contextStub);
        $expressionLanguageResolver = new Resolver('default', []);
        self::assertSame($expectedResult, $expressionLanguageResolver->evaluate($expression, ['contextVar' => 42]));
    }

    public static function basicExpressionHandlingWithContextVariablesDataProvider(): array
    {
        return [
            'additional context variable can be provided' => ['var1 + var2 + contextVar3', ['contextVar3' => 1], 4],
            'context variable can override default variable with same name' => ['var1 + var2', ['var2' => 41], 42],
        ];
    }

    #[DataProvider('basicExpressionHandlingWithContextVariablesDataProvider')]
    #[Test]
    public function basicExpressionHandlingWithContextVariablesWorksAsExpected(string $expression, array $contextVariables, mixed $expectedResult): void
    {
        $contextStub = self::createStub(DefaultProvider::class);
        $contextStub->method('getExpressionLanguageProviders')->willReturn([]);
        $contextStub->method('getExpressionLanguageVariables')->willReturn([
            'var1' => '1',
            'var2' => '2',
            'varTrue' => true,
            'varFalse' => false,
        ]);
        GeneralUtility::addInstance(DefaultProvider::class, $contextStub);
        $expressionLanguageResolver = new Resolver('default', []);
        self::assertSame($expectedResult, $expressionLanguageResolver->evaluate($expression, $contextVariables));
    }

    public static function basicExpressionsWithVariablesAndExpressionLanguageProviderDataProvider(): array
    {
        return [
            'testMeLowercase(var1) == var2' => ['testMeLowercase(var1) == var2', true],
            'testMeLowercase(var2) == var1' => ['testMeLowercase(var2) == var1', false],
            'testMeLowercase(var1) == var1' => ['testMeLowercase(var1) == var1', false],
            'testMeLowercase(var2) == var2' => ['testMeLowercase(var2) == var2', true],
        ];
    }

    /**
     * @param mixed $expectedResult
     */
    #[DataProvider('basicExpressionsWithVariablesAndExpressionLanguageProviderDataProvider')]
    #[Test]
    public function basicExpressionHandlingWithCustomVariablesAndExpressionLanguageProviderWorksAsExpected(string $expression, mixed $expectedResult): void
    {
        $expressionProviderStub = self::createStub(DefaultFunctionsProvider::class);
        $expressionProviderStub->method('getFunctions')->willReturn([
            new ExpressionFunction('testMeLowercase', static function ($str) {
                return sprintf('(is_string(%1$s) ? strtolower(%1$s) : %1$s)', $str);
            }, static function ($arguments, $str) {
                return is_string($str) ? strtolower($str) : $str;
            }),
        ]);
        $contextStub = self::createStub(DefaultProvider::class);
        $contextStub->method('getExpressionLanguageProviders')->willReturn([DefaultFunctionsProvider::class]);
        $contextStub->method('getExpressionLanguageVariables')->willReturn([
            'var1' => 'FOO',
            'var2' => 'foo',
        ]);
        GeneralUtility::addInstance(DefaultProvider::class, $contextStub);
        GeneralUtility::addInstance(DefaultFunctionsProvider::class, $expressionProviderStub);
        $expressionLanguageResolver = new Resolver('default', []);
        self::assertSame($expectedResult, $expressionLanguageResolver->evaluate($expression));
    }
}
