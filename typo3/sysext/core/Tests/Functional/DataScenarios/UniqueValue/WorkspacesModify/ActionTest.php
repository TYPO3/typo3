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

namespace TYPO3\CMS\Core\Tests\Functional\DataScenarios\UniqueValue\WorkspacesModify;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Tests\Functional\DataScenarios\UniqueValue\AbstractActionWorkspacesTestCase;

/**
 * Values as an editor sees them in the workspace, before publishing.
 *
 * A versioned record lives on the same pid as its live counterpart and starts out with the
 * very same values, so the live record must never be treated as a collision of its own
 * version - neither when the version is created nor on any later save.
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

        self::assertSame([
            'input unique' => 'alpha',
            'input uniqueInPid' => 'delta',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst, true));
    }

    #[Test]
    public function modifyElementWithUnusedValues(): void
    {
        parent::modifyElementWithUnusedValues();

        self::assertSame([
            'input unique' => 'kappa',
            'input uniqueInPid' => 'lambda',
            'input unique (l10n excluded)' => 'my',
            'slug unique' => 'kappa',
            'slug uniqueInSite' => 'lambda',
            'slug uniqueInPid' => 'my',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst, true));
    }

    #[Test]
    public function modifyElementWithValuesOfAnotherElement(): void
    {
        parent::modifyElementWithValuesOfAnotherElement();

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues(self::VALUE_ElementIdSecond, true));
    }

    #[Test]
    public function createElementWithUsedValues(): void
    {
        parent::createElementWithUsedValues();

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues($this->recordIds['newElementId'], true));
    }

    #[Test]
    public function createElementWithUsedValuesAndSubmittedVersionPointer(): void
    {
        parent::createElementWithUsedValuesAndSubmittedVersionPointer();

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues($this->recordIds['newElementId'], true));
    }

    #[Test]
    public function modifyElementWithValuesOfAnotherElementAndSubmittedVersionPointer(): void
    {
        parent::modifyElementWithValuesOfAnotherElementAndSubmittedVersionPointer();

        self::assertSame([
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], array_slice($this->getUniqueValues(self::VALUE_ElementIdSecond, true), 3));
    }

    #[Test]
    public function copyElement(): void
    {
        parent::copyElement();

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega0',
            'slug unique' => 'alpha-1',
            'slug uniqueInSite' => 'sigma-1',
            'slug uniqueInPid' => 'delta-1',
        ], $this->getUniqueValues($this->recordIds['copiedElementId'], true));
    }

    #[Test]
    public function moveElement(): void
    {
        parent::moveElement();

        self::assertSame([
            'input unique' => 'alpha',
            // Element 3 on the target page already uses "delta"
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            // WRONG: should be "delta-1", slugs are not re-evaluated on move
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst, true));
    }

    #[Test]
    public function createElementAndMoveElementToPageWithUsedValues(): void
    {
        parent::createElementAndMoveElementToPageWithUsedValues();

        $record = BackendUtility::getRecord(self::TABLE_Element, $this->recordIds['newElementId']);
        self::assertSame(self::VALUE_PageId, (int)$record['pid']);
        self::assertSame('epsilon0', $record[self::FIELD_UniqueInPidInput]);
    }

    #[Test]
    public function moveElementToOtherSiteWithUsedSlug(): void
    {
        parent::moveElementToOtherSiteWithUsedSlug();

        // "sigma" and "sigma-1" are taken in the second site
        self::assertSame(
            'sigma-2',
            $this->getUniqueValues(self::VALUE_ElementIdFirst, true)['slug uniqueInSite']
        );
    }

    #[Test]
    public function localizeElement(): void
    {
        parent::localizeElement();

        self::assertSame([
            'input unique' => 'alpha0',
            'input uniqueInPid' => 'delta0',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues($this->recordIds['localizedElementId'], true));
    }

    #[Test]
    public function sortLocalizedElement(): void
    {
        parent::sortLocalizedElement();

        self::assertSame([
            'input unique' => 'alpha',
            'input uniqueInPid' => 'delta',
            'input unique (l10n excluded)' => 'omega',
            'slug unique' => 'alpha',
            'slug uniqueInSite' => 'sigma',
            'slug uniqueInPid' => 'delta',
        ], $this->getUniqueValues(self::VALUE_ElementIdFirst, true));

        self::assertSame(
            ['default' => 'kappa', 'localization' => 'kappa'],
            $this->getUniqueInPidExcludedValues(self::VALUE_ElementIdFirst, $this->recordIds['localizedElementId'], true)
        );
    }

    #[Test]
    public function modifyElementAndModifyLiveElementWithItsOwnValues(): void
    {
        parent::modifyElementAndModifyLiveElementWithItsOwnValues();
        $this->assertCSVDataSet(__DIR__ . '/DataSet/modifyElementAndModifyLiveElementWithItsOwnValues.csv');
    }

    #[Test]
    public function modifyElementInSecondWorkspaceAndModifyElementWithItsOwnValues(): void
    {
        parent::modifyElementInSecondWorkspaceAndModifyElementWithItsOwnValues();
        $this->assertCSVDataSet(__DIR__ . '/DataSet/modifyElementInSecondWorkspaceAndModifyElementWithItsOwnValues.csv');
    }

    #[Test]
    public function modifyElementAndModifyOtherLiveElementWithValuesOfVersion(): void
    {
        parent::modifyElementAndModifyOtherLiveElementWithValuesOfVersion();
        $this->assertCSVDataSet(__DIR__ . '/DataSet/modifyElementAndModifyOtherLiveElementWithValuesOfVersion.csv');
    }
}
