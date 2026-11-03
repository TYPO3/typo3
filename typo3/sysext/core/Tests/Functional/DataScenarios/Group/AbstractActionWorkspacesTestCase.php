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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\Group;

abstract class AbstractActionWorkspacesTestCase extends AbstractActionTestCase
{
    protected const VALUE_WorkspaceId = 1;

    protected const SCENARIO_DataSet = __DIR__ . '/DataSet/ImportDefaultWorkspaces.csv';

    protected array $coreExtensionsToLoad = ['workspaces'];

    /**
     * Page with a type=group field (pages.shortcut) pointing to the page itself,
     * then only a single unrelated field is changed (like "Enable/Disable" in the page tree context menu).
     */
    public function modifyHiddenOfSelfReferencingPage(): void
    {
        // Prepare the self reference in live
        $this->setWorkspaceId(0);
        $this->actionService->modifyRecord('pages', self::VALUE_PageId, ['shortcut' => self::VALUE_PageId]);
        $this->setWorkspaceId(static::VALUE_WorkspaceId);
        $this->actionService->modifyRecord('pages', self::VALUE_PageId, ['hidden' => 1]);
    }

    /**
     * Content and its related element are versioned in one DataHandler run
     */
    public function moveContentAndElementOfRelationToDifferentPage(): void
    {
        $this->actionService->invoke(
            [],
            [
                self::TABLE_Content => [self::VALUE_ContentIdFirst => ['move' => self::VALUE_PageIdTarget]],
                self::TABLE_Element => [self::VALUE_ElementIdFirst => ['move' => self::VALUE_PageIdTarget]],
            ]
        );
    }
}
