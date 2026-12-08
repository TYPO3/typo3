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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\UniqueValue;

abstract class AbstractActionWorkspacesTestCase extends AbstractActionTestCase
{
    protected const VALUE_WorkspaceId = 1;
    protected const VALUE_WorkspaceIdSecond = 2;

    protected const SCENARIO_DataSet = __DIR__ . '/DataSet/ImportDefaultWorkspaces.csv';

    protected array $coreExtensionsToLoad = ['workspaces'];

    /**
     * Save the live element with its own values while a version of it exists in the workspace.
     */
    public function modifyElementAndModifyLiveElementWithItsOwnValues(): void
    {
        $this->actionService->modifyRecord(self::TABLE_Element, self::VALUE_ElementIdFirst, ['title' => 'First in workspace']);
        // Switch to live workspace
        $this->setWorkspaceId(0);
        parent::modifyElementWithItsOwnValues();
        // Switch back to draft workspace
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
    }

    /**
     * Save the element with its own values while a version of it exists in another workspace.
     */
    public function modifyElementInSecondWorkspaceAndModifyElementWithItsOwnValues(): void
    {
        // Switch to second draft workspace
        $this->setWorkspaceId(self::VALUE_WorkspaceIdSecond);
        $this->actionService->modifyRecord(self::TABLE_Element, self::VALUE_ElementIdFirst, ['title' => 'First in second workspace']);
        // Switch back to draft workspace
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        parent::modifyElementWithItsOwnValues();
    }

    /**
     * Assign the values the version of element 1 uses in the workspace to the live element 2.
     */
    public function modifyElementAndModifyOtherLiveElementWithValuesOfVersion(): void
    {
        parent::modifyElementWithUnusedValues();
        // Switch to live workspace
        $this->setWorkspaceId(0);
        $this->actionService->modifyRecord(self::TABLE_Element, self::VALUE_ElementIdSecond, [
            self::FIELD_UniqueInput => 'kappa',
            self::FIELD_UniqueInPidInput => 'lambda',
            self::FIELD_UniqueExcludedInput => 'my',
        ]);
        // Switch back to draft workspace
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
    }

    /**
     * Create an element on page 90 and move it to page 89, where element 2 already uses
     * the "uniqueInPid" value "epsilon" of the new element.
     */
    public function createElementAndMoveElementToPageWithUsedValues(): void
    {
        $newTableIds = $this->actionService->createNewRecord(self::TABLE_Element, self::VALUE_TargetPageId, [
            'title' => 'Created',
            self::FIELD_UniqueInPidInput => 'epsilon',
        ]);
        $this->recordIds['newElementId'] = $newTableIds[self::TABLE_Element][0];
        $this->actionService->moveRecord(self::TABLE_Element, $this->recordIds['newElementId'], self::VALUE_PageId);
    }
}
