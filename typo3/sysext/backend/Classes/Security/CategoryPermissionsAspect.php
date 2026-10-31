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

namespace TYPO3\CMS\Backend\Security;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Tree\TreeNode;
use TYPO3\CMS\Backend\Tree\TreeNodeCollection;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Tree\Event\ModifyTreeDataEvent;
use TYPO3\CMS\Core\Tree\TableConfiguration\DatabaseTreeDataProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * This event listener deals with tree data security which reacts on a PSR-14 event
 * on data object initialization.
 *
 * The aspect defines category mount points according to BE User permissions.
 *
 * @internal This class is TYPO3-internal hook and is not considered part of the Public TYPO3 API.
 */
final class CategoryPermissionsAspect
{
    /**
     * @var string
     */
    private $categoryTableName = 'sys_category';

    /**
     * The listener for the event in DatabaseTreeDataProvider, which only affects the TYPO3 Backend
     */
    #[AsEventListener('backend-user-permissions')]
    public function addUserPermissionsToCategoryTreeData(ModifyTreeDataEvent $event): void
    {
        // Only evaluate this in the backend
        if (!($GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface
            || !ApplicationType::fromRequest($GLOBALS['TYPO3_REQUEST'])->isBackend()
        ) {
            return;
        }

        /** @var DatabaseTreeDataProvider $dataProvider */
        $dataProvider = $event->getProvider();
        $treeData = $event->getTreeData();

        if (!$GLOBALS['BE_USER']->isAdmin() && $dataProvider->getTableName() === $this->categoryTableName) {
            // Get User permissions related to category
            $categoryMountPoints = $GLOBALS['BE_USER']->getCategoryMountPoints();

            if (!empty($categoryMountPoints) && $treeData->hasChildNodes()) {
                if (count($dataProvider->getStartingPoints()) > 1) {
                    // Multiple starting points are attached to a virtual root node, each one is secured on its own
                    $securedTreeNodes = [];
                    foreach ($treeData->getChildNodes() as $startingPointNode) {
                        // A category is loaded with its children only once, at its first occurrence in the tree.
                        // Overlapping starting points therefore keep the first node found for each category.
                        if ($this->isWithinCategoryMountPoints((int)$startingPointNode->getId(), $categoryMountPoints)) {
                            $securedTreeNodes[(int)$startingPointNode->getId()] ??= $startingPointNode;
                            continue;
                        }
                        foreach ($this->findCategoryMountPointNodes($categoryMountPoints, $startingPointNode) as $treeNode) {
                            $securedTreeNodes[(int)$treeNode->getId()] ??= $treeNode;
                        }
                    }
                    $securedTreeNodeCollection = GeneralUtility::makeInstance(TreeNodeCollection::class);
                    foreach ($securedTreeNodes as $treeNode) {
                        $securedTreeNodeCollection->append($treeNode);
                    }
                    $treeData->setChildNodes($securedTreeNodeCollection);
                } elseif (!$this->isWithinCategoryMountPoints((int)$treeData->getId(), $categoryMountPoints)) {
                    $treeData->setChildNodes($this->findCategoryMountPointNodes($categoryMountPoints, $treeData));
                }
            }
        }
    }

    /**
     * Whether the category is a category mount point or located below one
     */
    private function isWithinCategoryMountPoints(int $uid, array $categoryMountPoints): bool
    {
        if (in_array($uid, $categoryMountPoints)) {
            return true;
        }
        return array_intersect($categoryMountPoints, $this->findUidsInRootline($uid)) !== [];
    }

    /**
     * Collects the nodes of all category mount points found below the given node
     */
    private function findCategoryMountPointNodes(array $categoryMountPoints, TreeNode $treeNode): TreeNodeCollection
    {
        $securedTreeNodeCollection = GeneralUtility::makeInstance(TreeNodeCollection::class);
        if (!$treeNode->hasChildNodes()) {
            return $securedTreeNodeCollection;
        }
        foreach ($categoryMountPoints as $categoryMountPoint) {
            $mountPointNode = $this->lookUpCategoryMountPointInTreeNodes((int)$categoryMountPoint, $treeNode->getChildNodes());
            if ($mountPointNode !== null) {
                $securedTreeNodeCollection->append($mountPointNode);
            }
        }
        return $securedTreeNodeCollection;
    }

    /**
     * Recursively look up for a category mount point within a tree.
     */
    private function lookUpCategoryMountPointInTreeNodes(int $categoryMountPoint, TreeNodeCollection $treeNodeCollection): ?TreeNode
    {
        $result = null;

        // If any User permission, recursively traverse the tree and set tree part as mount point
        foreach ($treeNodeCollection as $treeNode) {
            /** @var TreeNode $treeNode */
            if ((int)$treeNode->getId() === $categoryMountPoint) {
                $result = $treeNode;
                break;
            }

            if ($treeNode->hasChildNodes()) {
                $node = $this->lookUpCategoryMountPointInTreeNodes($categoryMountPoint, $treeNode->getChildNodes());
                if ($node !== null) {
                    $result = $node;
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * Find parent uids in rootline
     */
    private function findUidsInRootline(int $uid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable($this->categoryTableName);
        $row = $queryBuilder
            ->select('parent')
            ->from($this->categoryTableName)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        $parentUids = [];
        if (($row['parent'] ?? 0) > 0) {
            $parentUids = $this->findUidsInRootline($row['parent']);
            $parentUids[] = $row['parent'];
        }
        return $parentUids;
    }
}
