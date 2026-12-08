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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\UniqueValue\WorkspacesPublish;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Tests\Functional\DataScenarios\UniqueValue\AbstractActionWorkspacesTestCase;

/**
 * Values that end up in the live workspace after publishing a single record.
 */
final class ActionTest extends AbstractActionWorkspacesTestCase
{
    #[Test]
    public function verifyCleanReferenceIndex(): void
    {
        // Fix refindex, then compare with import csv again to verify nothing changed.
        // This is to make sure the import csv is 'clean' - important for the other tests.
        $this->get(ReferenceIndex::class)->updateIndex(false);
        $this->assertCSVDataSet(self::SCENARIO_DataSet);
    }

    #[Test]
    public function modifyElementWithItsOwnValues(): void
    {
        parent::modifyElementWithItsOwnValues();
        $this->actionService->publishRecord(self::TABLE_Element, self::VALUE_ElementIdFirst);

        self::assertSame([
            'input unique' => 'alpha',
            'input uniqueInPid' => 'delta',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst));
    }

    #[Test]
    public function modifyElementWithUnusedValues(): void
    {
        parent::modifyElementWithUnusedValues();
        $this->actionService->publishRecord(self::TABLE_Element, self::VALUE_ElementIdFirst);

        self::assertSame([
            'input unique' => 'kappa',
            'input uniqueInPid' => 'lambda',
            'input unique (l10n excluded)' => 'my',
            'slug unique' => 'kappa',
            'slug uniqueInSite' => 'lambda',
            'slug uniqueInPid' => 'my',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst));
    }

    #[Test]
    public function modifyElementWithValuesOfAnotherElement(): void
    {
        parent::modifyElementWithValuesOfAnotherElement();
        $this->actionService->publishRecord(self::TABLE_Element, self::VALUE_ElementIdSecond);

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues(self::VALUE_ElementIdSecond));
    }

    /**
     * Records created in a workspace have no live counterpart, are published by
     * publishNewRecord() instead of version_swap() and therefore keep their values.
     */
    #[Test]
    public function createElementWithUsedValues(): void
    {
        parent::createElementWithUsedValues();
        $this->actionService->publishRecord(self::TABLE_Element, $this->recordIds['newElementId']);

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues($this->recordIds['newElementId']));
    }

    #[Test]
    public function createElementAndMoveElementToPageWithUsedValues(): void
    {
        parent::createElementAndMoveElementToPageWithUsedValues();
        $this->actionService->publishRecord(self::TABLE_Element, $this->recordIds['newElementId']);

        $record = BackendUtility::getRecord(self::TABLE_Element, $this->recordIds['newElementId']);
        self::assertSame(self::VALUE_PageId, (int)$record['pid']);
        self::assertSame('epsilon0', $record[self::FIELD_UniqueInPidInput]);
    }

    #[Test]
    public function moveElement(): void
    {
        parent::moveElement();
        $this->actionService->publishRecord(self::TABLE_Element, self::VALUE_ElementIdFirst);

        $record = BackendUtility::getRecord(self::TABLE_Element, self::VALUE_ElementIdFirst);
        self::assertSame(self::VALUE_TargetPageId, (int)$record['pid']);
        self::assertSame([
            'input unique' => 'alpha',
            // Element 3 on the target page already uses "delta"
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            // WRONG: should be "delta-1". Neither the move in the workspace nor the publishing
            // re-evaluates the slug against the target page.
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst));
    }
}
