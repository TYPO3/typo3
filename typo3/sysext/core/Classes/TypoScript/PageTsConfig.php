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

namespace TYPO3\CMS\Core\TypoScript;

use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;

/**
 * A data object that carries the final page TSconfig. This is created by PageTsConfigFactory.
 *
 * @internal Internal for now until API stabilized. Use BackendUtility::getPagesTSconfig().
 */
final class PageTsConfig
{
    /**
     * @var RootNode|(\Closure(): RootNode)
     */
    private RootNode|\Closure $pageTsConfigTree;
    private readonly array $pageTsConfigArray;

    /**
     * @param RootNode|(\Closure(): RootNode) $pageTsConfigTree The AST, or a closure that builds the
     *        AST when it is accessed the first time. A closure is used along with $pageTsConfigArray.
     */
    public function __construct(
        RootNode|\Closure $pageTsConfigTree,
        private readonly array $conditionListWithVerdicts,
        ?array $pageTsConfigArray = null,
    ) {
        $this->pageTsConfigTree = $pageTsConfigTree;
        $this->pageTsConfigArray = $pageTsConfigArray ?? $this->getPageTsConfigTree()->toArray();
    }

    public function getPageTsConfigTree(): RootNode
    {
        if ($this->pageTsConfigTree instanceof \Closure) {
            $this->pageTsConfigTree = ($this->pageTsConfigTree)();
        }
        return $this->pageTsConfigTree;
    }

    public function getPageTsConfigArray(): array
    {
        return $this->pageTsConfigArray;
    }

    public function getConditionListWithVerdicts(): array
    {
        return $this->conditionListWithVerdicts;
    }

    /**
     * A closure can not be serialized, the AST is built instead.
     */
    public function __serialize(): array
    {
        return [
            'pageTsConfigTree' => $this->getPageTsConfigTree(),
            'conditionListWithVerdicts' => $this->conditionListWithVerdicts,
            'pageTsConfigArray' => $this->pageTsConfigArray,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->pageTsConfigTree = $data['pageTsConfigTree'];
        $this->conditionListWithVerdicts = $data['conditionListWithVerdicts'];
        $this->pageTsConfigArray = $data['pageTsConfigArray'];
    }
}
