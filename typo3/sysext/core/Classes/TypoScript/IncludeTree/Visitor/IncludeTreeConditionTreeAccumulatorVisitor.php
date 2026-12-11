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

namespace TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor;

use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\IncludeConditionInterface;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\IncludeInterface;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\RootInclude;

/**
 * Gather the condition nodes of an include tree as a tree that consists of condition
 * nodes only. In contrast to IncludeTreeConditionIncludeListAccumulatorVisitor, a
 * condition node within the scope of another condition node (an import below a
 * condition) stays a child of it. Traversing this tree with the
 * ConditionVerdictAwareIncludeTreeTraverser evaluates the same conditions in the same
 * order as traversing the full include tree, without loading the include tree.
 *
 * This visitor must be used with the IncludeTreeTraverser, which visits all nodes.
 *
 * @internal: Internal tree structure.
 */
final class IncludeTreeConditionTreeAccumulatorVisitor implements IncludeTreeVisitorInterface
{
    private RootInclude $rootInclude;
    private IncludeInterface $currentInclude;

    /**
     * @var list<IncludeInterface>
     */
    private array $parentIncludes = [];

    public function __construct()
    {
        $this->rootInclude = new RootInclude();
        $this->currentInclude = $this->rootInclude;
    }

    public function getConditionTree(): RootInclude
    {
        return $this->rootInclude;
    }

    public function visitBeforeChildren(IncludeInterface $include, int $currentDepth): void
    {
        if (!$include instanceof IncludeConditionInterface) {
            return;
        }
        /** @var IncludeConditionInterface&IncludeInterface $newConditionInclude */
        $newConditionInclude = new ($include::class)();
        $newConditionInclude->setConditionToken($include->getConditionToken());
        $this->currentInclude->addChild($newConditionInclude);
        $this->parentIncludes[] = $this->currentInclude;
        $this->currentInclude = $newConditionInclude;
    }

    public function visit(IncludeInterface $include, int $currentDepth): void
    {
        if ($include instanceof IncludeConditionInterface) {
            $this->currentInclude = array_pop($this->parentIncludes);
        }
    }
}
