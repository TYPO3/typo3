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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\Flex;

abstract class AbstractActionWorkspacesTestCase extends AbstractActionTestCase
{
    protected const VALUE_WorkspaceId = 1;

    protected const SCENARIO_DataSet = __DIR__ . '/DataSet/ImportDefaultWorkspaces.csv';

    protected array $coreExtensionsToLoad = ['workspaces'];

    public function localizeRecord(): void
    {
        // Localize page first in live.
        $this->setWorkspaceId(0);
        $this->actionService->copyRecordToLanguage(self::TABLE_Page, self::VALUE_PageId, self::VALUE_LanguageId);
        // Localize record in workspace.
        $this->setWorkspaceId(self::VALUE_WorkspaceId);
        $newTableIds = $this->actionService->localizeRecord(self::TABLE_Element, self::VALUE_ElementIdFirst, self::VALUE_LanguageId);
        $this->recordIds['localizedElementId'] = $newTableIds[self::TABLE_Element][self::VALUE_ElementIdFirst];
    }

    public function moveRecordReferencingItselfInFlexForm(): void
    {
        $this->setWorkspaceId(0);
        $this->actionService->modifyRecord(
            self::TABLE_Element,
            self::VALUE_ElementIdFirst,
            [self::FIELD_Flex => ['data' => ['sInline' => ['lDEF' => ['group_1' => ['vDEF' => (string)self::VALUE_ElementIdFirst]]]]]]
        );
        $this->setWorkspaceId(self::VALUE_WorkspaceId);
        $this->actionService->moveRecord(self::TABLE_Element, self::VALUE_ElementIdFirst, -2);
    }
}
