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

namespace TYPO3\CMS\Core\Tests\Unit\TypoScript\IncludeTree\Visitor;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\AbstractConditionInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\ConditionElseInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\ConditionInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\FileInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\IncludeInterface;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\RootInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\SegmentInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\IncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeConditionTreeAccumulatorVisitor;
use TYPO3\CMS\Core\TypoScript\Tokenizer\Token\Token;
use TYPO3\CMS\Core\TypoScript\Tokenizer\Token\TokenType;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class IncludeTreeConditionTreeAccumulatorVisitorTest extends UnitTestCase
{
    #[Test]
    public function conditionTreeKeepsConditionsWithinTheScopeOfConditionsAsChildren(): void
    {
        $nestedFile = new FileInclude();
        $nestedFile->addChild(new SegmentInclude());
        $nestedFile->addChild($this->createCondition(ConditionInclude::class, 'inner'));
        $outerCondition = $this->createCondition(ConditionInclude::class, 'outer');
        $outerCondition->addChild(new SegmentInclude());
        $outerCondition->addChild($nestedFile);
        $rootInclude = new RootInclude();
        $rootInclude->addChild(new SegmentInclude());
        $rootInclude->addChild($outerCondition);
        $rootInclude->addChild($this->createCondition(ConditionElseInclude::class, 'outer'));
        $rootInclude->addChild($this->createCondition(ConditionInclude::class, 'last'));

        $subject = new IncludeTreeConditionTreeAccumulatorVisitor();
        (new IncludeTreeTraverser())->traverse($rootInclude, [$subject]);

        self::assertSame(
            [
                [ConditionInclude::class, 'outer', [[ConditionInclude::class, 'inner', []]]],
                [ConditionElseInclude::class, 'outer', []],
                [ConditionInclude::class, 'last', []],
            ],
            $this->describeConditionTree($subject->getConditionTree())
        );
    }

    /**
     * @param class-string<AbstractConditionInclude> $className
     */
    private function createCondition(string $className, string $expression): AbstractConditionInclude
    {
        $condition = new $className();
        $condition->setConditionToken(new Token(TokenType::T_VALUE, $expression));
        return $condition;
    }

    private function describeConditionTree(IncludeInterface $include): array
    {
        $description = [];
        foreach ($include->getNextChild() as $child) {
            self::assertInstanceOf(AbstractConditionInclude::class, $child);
            $description[] = [$child::class, $child->getConditionToken()->getValue(), $this->describeConditionTree($child)];
        }
        return $description;
    }
}
