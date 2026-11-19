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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\FieldWizard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LocalizationStateSelectorTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_core.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DatetimeLocalizationState.csv');
        $GLOBALS['BE_USER'] = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
    }

    public static function datetimeValueOfDefaultLanguageIsRenderedAsIso8601DataProvider(): array
    {
        return [
            'timestamp' => ['starttime', date('Y-m-d\TH:i:s', 1457103519)],
            'empty value' => ['endtime', ''],
        ];
    }

    #[DataProvider('datetimeValueOfDefaultLanguageIsRenderedAsIso8601DataProvider')]
    #[Test]
    public function datetimeValueOfDefaultLanguageIsRenderedAsIso8601(string $fieldName, string $expectedValue): void
    {
        $result = $this->get(NodeFactory::class)->create([
            'renderType' => 'localizationStateSelector',
            'tableName' => 'pages',
            'fieldName' => $fieldName,
            'databaseRow' => BackendUtility::getRecord('pages', 2),
            'defaultLanguageRow' => BackendUtility::getRecord('pages', 1),
            'processedTca' => $GLOBALS['TCA']['pages'],
        ])->render();

        self::assertMatchesRegularExpression('/value="parent"\s+checked="checked"\s+data-original-language-value="' . preg_quote($expectedValue, '/') . '"/', $result['html']);
    }
}
