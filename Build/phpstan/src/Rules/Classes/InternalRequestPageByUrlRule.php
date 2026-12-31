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

namespace TYPO3\CMS\PHPStan\Rules\Classes;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Functional tests have to request a frontend page by its URL. The query
 * parameters "id" and "L" do not select a page or a language, so neither they
 * nor the InternalRequest methods adding them can be used for that.
 *
 * Only values known at the place of the call are checked. A URL handed in by a data
 * provider or a helper method, or built with sprintf(), is not detected.
 *
 * A test that sends one of the parameters on purpose, for example to verify that
 * it has no effect, can ignore the error identifier "internalRequest.pageByUrl".
 *
 * @implements Rule<CallLike>
 * @see \TYPO3\CMS\PHPStan\Tests\Rules\Classes\InternalRequestPageByUrlRule\InternalRequestPageByUrlRuleTest
 */
final readonly class InternalRequestPageByUrlRule implements Rule
{
    private const array DISALLOWED_PARAMETERS = ['id', 'L'];

    /**
     * Lowercase, since method names are case-insensitive in PHP.
     */
    private const array CHECKED_METHODS = [
        'withpageid',
        'withlanguageid',
        'withqueryparameter',
        'withqueryparameters',
        'withqueryparams',
    ];

    /**
     * Stands in for the parts of a URL that are not known to static analysis.
     */
    private const string UNKNOWN_PART = '0';

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @param CallLike $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof New_) {
            if ($node->getRawArgs() === [] || !$this->isInstantiationOfInternalRequest($node, $scope)) {
                return [];
            }
            return $this->buildErrors(
                $this->findInUrl($this->getFirstArgument($node, 'uri'), $scope),
                'URL of InternalRequest contains the query parameter "%s".',
                $node->getStartLine(),
            );
        }
        if (!$node instanceof MethodCall
            || !$node->name instanceof Identifier
            // Resolving the type is expensive, so look at the name of the method first
            || !in_array($node->name->toLowerString(), self::CHECKED_METHODS, true)
            || !$this->isInternalRequest($scope->getType($node->var))
        ) {
            return [];
        }
        // A chain of calls starts at the line of the first call, report the line of the method instead
        $line = $node->name->getStartLine();
        return match ($node->name->toLowerString()) {
            'withpageid' => $this->buildErrors(['id'], 'InternalRequest->withPageId() adds the query parameter "%s".', $line),
            'withlanguageid' => $this->buildErrors(['L'], 'InternalRequest->withLanguageId() adds the query parameter "%s".', $line),
            'withqueryparameter' => $this->buildErrors(
                $this->findInName($this->getFirstArgument($node, 'parameterName'), $scope),
                'InternalRequest->withQueryParameter() adds the query parameter "%s".',
                $line,
            ),
            'withqueryparameters' => $this->buildErrors(
                $this->findInArrayKeys($this->getFirstArgument($node, 'parameters'), $scope),
                'InternalRequest->withQueryParameters() adds the query parameter "%s".',
                $line,
            ),
            'withqueryparams' => $this->buildErrors(
                $this->findInArrayKeys($this->getFirstArgument($node, 'query'), $scope),
                'InternalRequest->withQueryParams() adds the query parameter "%s".',
                $line,
            ),
            default => [],
        };
    }

    private function isInstantiationOfInternalRequest(New_ $node, Scope $scope): bool
    {
        // The name is sufficient in most cases, resolving the type of the whole expression is expensive
        return $this->isInternalRequest(
            $node->class instanceof Name ? new ObjectType($scope->resolveName($node->class)) : $scope->getType($node)
        );
    }

    private function isInternalRequest(Type $type): bool
    {
        return new ObjectType(InternalRequest::class)->isSuperTypeOf(TypeCombinator::removeNull($type))->yes();
    }

    private function getFirstArgument(CallLike $node, string $name): ?Expr
    {
        $arguments = $node->getArgs();
        $argument = array_find($arguments, static fn(Arg $argument): bool => $argument->name?->toString() === $name)
            ?? $arguments[0] ?? null;
        if ($argument === null || $argument->unpack) {
            return null;
        }
        return $argument->value;
    }

    /**
     * @return list<string>
     */
    private function findInName(?Expr $expression, Scope $scope): array
    {
        if ($expression === null) {
            return [];
        }
        $names = [];
        foreach ($scope->getType($expression)->getConstantStrings() as $constantString) {
            $names[$constantString->getValue()] = true;
        }
        return $this->filterDisallowed($names);
    }

    /**
     * @return list<string>
     */
    private function findInArrayKeys(?Expr $expression, Scope $scope): array
    {
        if ($expression === null) {
            return [];
        }
        $type = $scope->getType($expression);
        $names = [];
        // Includes optional keys
        foreach ($type->getConstantArrays() as $constantArray) {
            foreach ($constantArray->getKeyTypes() as $keyType) {
                $names[$keyType->getValue()] = true;
            }
        }
        // Keys of arrays that are only partly known, for example by array_merge()
        foreach (self::DISALLOWED_PARAMETERS as $name) {
            if ($type->hasOffsetValueType(new ConstantStringType($name))->yes()) {
                $names[$name] = true;
            }
        }
        return $this->filterDisallowed($names);
    }

    /**
     * @return list<string>
     */
    private function findInUrl(?Expr $expression, Scope $scope): array
    {
        if ($expression === null) {
            return [];
        }
        $names = [];
        foreach ($this->resolveUrls($expression, $scope) as $url) {
            $query = explode('?', explode('#', $url, 2)[0], 2)[1] ?? '';
            parse_str($query, $parameters);
            $names += $parameters;
        }
        return $this->filterDisallowed($names);
    }

    /**
     * Resolves all known values of an expression. A URL is often put together from
     * a fixed query string and a variable value, as in '/?id=' . $pageId. The fixed
     * parts are kept in this case.
     *
     * @return list<string>
     */
    private function resolveUrls(Expr $expression, Scope $scope): array
    {
        $constantStrings = $scope->getType($expression)->getConstantStrings();
        if ($constantStrings !== []) {
            return array_map(static fn(ConstantStringType $constantString): string => $constantString->getValue(), $constantStrings);
        }
        if ($expression instanceof Concat) {
            return $this->combine(
                $this->resolveUrls($expression->left, $scope),
                $this->resolveUrls($expression->right, $scope),
            );
        }
        if ($expression instanceof InterpolatedString) {
            $urls = [''];
            foreach ($expression->parts as $part) {
                $urls = $this->combine(
                    $urls,
                    $part instanceof InterpolatedStringPart ? [$part->value] : $this->resolveUrls($part, $scope),
                );
            }
            return $urls;
        }
        return [self::UNKNOWN_PART];
    }

    /**
     * @param list<string> $prefixes
     * @param list<string> $suffixes
     * @return list<string>
     */
    private function combine(array $prefixes, array $suffixes): array
    {
        $combined = [];
        foreach ($prefixes as $prefix) {
            foreach ($suffixes as $suffix) {
                $combined[] = $prefix . $suffix;
            }
        }
        return $combined;
    }

    /**
     * @param array<array-key, mixed> $names
     * @return list<string>
     */
    private function filterDisallowed(array $names): array
    {
        return array_values(array_filter(
            self::DISALLOWED_PARAMETERS,
            static fn(string $name): bool => array_key_exists($name, $names),
        ));
    }

    /**
     * @param list<string> $parameterNames
     * @return list<\PHPStan\Rules\IdentifierRuleError>
     */
    private function buildErrors(array $parameterNames, string $message, int $line): array
    {
        return array_map(
            static fn(string $parameterName) => RuleErrorBuilder::message(sprintf($message, $parameterName))
                ->identifier('internalRequest.pageByUrl')
                ->line($line)
                ->tip('Request the URL of the page instead, for example "https://example.org/de/about-us".')
                ->build(),
            $parameterNames,
        );
    }
}
