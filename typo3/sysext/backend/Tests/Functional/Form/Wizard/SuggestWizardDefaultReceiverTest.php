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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Wizard;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Wizard\SuggestWizardDefaultReceiver;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SuggestWizardDefaultReceiverTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function pidListWorksRecursively(): void
    {
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '1,110',
            'pidDepth' => 3,
        ]);
        $parameters = ['value' => 'Dummy'];
        $result = $subject->queryTable($parameters);
        self::assertCount(5, $result);
    }

    #[Test]
    public function pidListWorksRecursivelyInTheWorkspaceOfTheUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_suggest_workspace.csv');
        $GLOBALS['BE_USER']->workspace = 1;
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '9001',
            'pidDepth' => 3,
        ]);
        $parameters = ['value' => 'Suggest'];
        $titles = array_column($subject->queryTable($parameters), 'label');
        sort($titles);
        self::assertSame(['Suggest below new page', 'Suggest live page', 'Suggest new page'], $titles);
    }

    #[Test]
    public function labelIsNotHtmlEncoded(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_special_titles.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '1',
        ]);
        $parameters = ['value' => 'quoted'];
        $result = $subject->queryTable($parameters);
        self::assertSame('Tom & Jerry "quoted" \'single\'', $result['pages_200']['label']);
    }

    #[Test]
    public function labelIsCroppedToTitleLength(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_special_titles.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '1',
        ]);
        $parameters = ['value' => 'very long'];
        $result = $subject->queryTable($parameters);
        self::assertSame('Tom & Jerry with a very long title that exceeds th...', $result['pages_201']['label']);
    }

    #[Test]
    public function labelWithLessThanSignIsNotStripped(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_special_titles.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '1',
        ]);
        $parameters = ['value' => 'Kids'];
        $result = $subject->queryTable($parameters);
        self::assertSame('Kids <12 years, a<b and c>d', $result['pages_203']['label']);
    }

    #[Test]
    public function emptyLabelFallsBackToNoTitle(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_special_titles.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'pidList' => '1',
        ]);
        $parameters = ['value' => '202'];
        $result = $subject->queryTable($parameters);
        self::assertSame('[No title]', $result['pages_202']['label']);
    }

    #[Test]
    public function allMatchesAreReturnedIfMaxItemsExceedsMatches(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_suggest.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'maxItemsInResultList' => 9999,
        ]);
        $parameters = ['value' => 'Suggest'];
        $result = $subject->queryTable($parameters);
        self::assertCount(122, $result);
    }

    #[Test]
    public function resultIsLimitedToMaxItemsInSortOrder(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_suggest.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'maxItemsInResultList' => 60,
        ]);
        $parameters = ['value' => 'Suggest'];
        $result = $subject->queryTable($parameters);
        self::assertSame(range(1001, 1060), array_column(array_values($result), 'uid'));
    }

    #[Test]
    public function recordsWithEqualLabelsAreReturnedOnceAcrossResultPages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_suggest_equal_titles.csv');
        $subject = new SuggestWizardDefaultReceiver('pages', [
            'maxItemsInResultList' => 60,
        ]);
        $parameters = ['value' => 'Equal title'];
        $result = $subject->queryTable($parameters);
        self::assertSame(range(3001, 3060), array_column(array_values($result), 'uid'));
    }

    #[Test]
    public function accessibleMatchesAfterInaccessibleOnesAreReturned(): void
    {
        $this->setUpRestrictedBackendUser();
        $subject = new SuggestWizardDefaultReceiver('tt_content', [
            'maxItemsInResultList' => 10,
        ]);
        $parameters = ['value' => 'Suggest'];
        $result = $subject->queryTable($parameters);
        // The first 120 matches are on a page the user cannot read
        self::assertSame(range(2121, 2130), array_column(array_values($result), 'uid'));
    }

    #[Test]
    public function fetchingStopsAfterMaxItemsPlusOnePagesIfMatchesAreInaccessible(): void
    {
        $this->setUpRestrictedBackendUser();
        $subject = new SuggestWizardDefaultReceiver('tt_content', [
            'maxItemsInResultList' => 1,
        ]);
        $parameters = ['value' => 'Suggest'];
        $result = $subject->queryTable($parameters);
        // Two pages of 50 records cover only inaccessible matches, the first
        // accessible match is record 121
        self::assertSame([], $result);
    }

    private function setUpRestrictedBackendUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/tt_content_suggest_access.csv');
        $backendUser = $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }
}
