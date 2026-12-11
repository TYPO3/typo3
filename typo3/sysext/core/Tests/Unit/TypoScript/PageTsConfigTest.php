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

namespace TYPO3\CMS\Core\Tests\Unit\TypoScript;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\TypoScript\AST\Node\ChildNode;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\PageTsConfig;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PageTsConfigTest extends UnitTestCase
{
    #[Test]
    public function pageTsConfigArrayIsCalculatedFromGivenTree(): void
    {
        $subject = new PageTsConfig($this->createTree(), ['someCondition' => true]);
        self::assertSame(['value' => 'fromTree'], $subject->getPageTsConfigArray());
        self::assertSame(['someCondition' => true], $subject->getConditionListWithVerdicts());
    }

    #[Test]
    public function pageTsConfigTreeIsBuiltOnceWhenAccessed(): void
    {
        $tree = $this->createTree();
        $calls = new \ArrayObject();
        $subject = new PageTsConfig(
            static function () use ($tree, $calls): RootNode {
                $calls->append(true);
                return $tree;
            },
            [],
            ['value' => 'fromArray']
        );
        self::assertSame(['value' => 'fromArray'], $subject->getPageTsConfigArray());
        self::assertCount(0, $calls);
        self::assertSame($tree, $subject->getPageTsConfigTree());
        self::assertSame($tree, $subject->getPageTsConfigTree());
        self::assertCount(1, $calls);
    }

    #[Test]
    public function pageTsConfigWithTreeClosureCanBeSerialized(): void
    {
        $tree = $this->createTree();
        $subject = new PageTsConfig(static fn(): RootNode => $tree, ['someCondition' => false], ['value' => 'fromTree']);
        $unserialized = unserialize(
            serialize($subject),
            ['allowed_classes' => [PageTsConfig::class, RootNode::class, ChildNode::class]]
        );
        self::assertInstanceOf(PageTsConfig::class, $unserialized);
        self::assertSame(['value' => 'fromTree'], $unserialized->getPageTsConfigArray());
        self::assertSame(['someCondition' => false], $unserialized->getConditionListWithVerdicts());
        self::assertSame(['value' => 'fromTree'], $unserialized->getPageTsConfigTree()->toArray());
    }

    private function createTree(): RootNode
    {
        $childNode = new ChildNode('value');
        $childNode->setValue('fromTree');
        $tree = new RootNode();
        $tree->addChild($childNode);
        return $tree;
    }
}
