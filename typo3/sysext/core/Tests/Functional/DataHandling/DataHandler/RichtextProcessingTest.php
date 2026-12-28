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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\DataHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\DataHandling\ActionService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RichtextProcessingTest extends FunctionalTestCase
{
    private const string FIELD_WITH_OPTION = 'bodytext';
    private const string FIELD_WITHOUT_OPTION = 'tx_testdatahandler_richttext_minvalue';

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_datahandler',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    public static function processingOptionsOfOneFieldAreNotAppliedToOtherFieldDataProvider(): array
    {
        return [
            'allowAttributes' => [
                'processingOption' => 'allowAttributes.0 = class',
                'content' => '<p class="a" id="b" lang="de">Text</p>',
                'expectedWithOption' => '<p class="a">Text</p>',
                'expectedWithoutOption' => '<p class="a" id="b" lang="de">Text</p>',
            ],
            'allowAttributes as list' => [
                'processingOption' => 'allowAttributes = class',
                'content' => '<p class="a" id="b" lang="de">Text</p>',
                'expectedWithOption' => '<p class="a">Text</p>',
                'expectedWithoutOption' => '<p class="a" id="b" lang="de">Text</p>',
            ],
            'allowTagsOutside' => [
                'processingOption' => 'allowTagsOutside = address',
                'content' => '<p>First</p><hr /><p>Second</p>',
                'expectedWithOption' => "<p>First</p>\r\n<p>Second</p>",
                'expectedWithoutOption' => "<p>First</p>\r\n<hr />\r\n<p>Second</p>",
            ],
            'blockElementList' => [
                'processingOption' => 'blockElementList = table',
                'content' => '<h2>Header</h2><p>Text</p>',
                'expectedWithOption' => "<p>Header</p>\r\n<p>Text</p>",
                'expectedWithoutOption' => "<h2>Header</h2>\r\n<p>Text</p>",
            ],
        ];
    }

    #[DataProvider('processingOptionsOfOneFieldAreNotAppliedToOtherFieldDataProvider')]
    #[Test]
    public function processingOptionsOfOneFieldAreNotAppliedToOtherField(
        string $processingOption,
        string $content,
        string $expectedWithOption,
        string $expectedWithoutOption,
    ): void {
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            ['TSconfig' => 'RTE.config.tt_content.' . self::FIELD_WITH_OPTION . '.proc.' . $processingOption],
            ['uid' => 1]
        );

        $map = new ActionService()->createNewRecord('tt_content', 1, [
            'CType' => 'text',
            self::FIELD_WITH_OPTION => $content,
            self::FIELD_WITHOUT_OPTION => $content,
        ]);

        $record = BackendUtility::getRecord('tt_content', reset($map['tt_content']));
        self::assertSame($expectedWithOption, $record[self::FIELD_WITH_OPTION]);
        self::assertSame($expectedWithoutOption, $record[self::FIELD_WITHOUT_OPTION]);
    }
}
