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

namespace TYPO3\CMS\Core\Tests\Functional\DataHandling\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\DataHandling\Localization\SynchronizedTranslationField;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SynchronizedTranslationFieldTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DA' => ['id' => 1, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedContent.csv');
        $this->writeSiteConfiguration(
            'test-site',
            $this->buildSiteConfiguration(1, 'https://test.local/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
            ],
        );
    }

    public static function hiddenFieldDataProvider(): array
    {
        return [
            'default language record of an excluded field' => [
                'uid' => 1,
                'l10nMode' => 'exclude',
                'allowLanguageSynchronization' => false,
                'l10nState' => null,
                'expected' => false,
            ],
            'translation of a translatable field' => [
                'uid' => 2,
                'l10nMode' => null,
                'allowLanguageSynchronization' => false,
                'l10nState' => null,
                'expected' => false,
            ],
            'translation of an excluded field' => [
                'uid' => 2,
                'l10nMode' => 'exclude',
                'allowLanguageSynchronization' => false,
                'l10nState' => null,
                'expected' => true,
            ],
            'translation of a synchronized field without state' => [
                'uid' => 2,
                'l10nMode' => null,
                'allowLanguageSynchronization' => true,
                'l10nState' => null,
                'expected' => true,
            ],
            'translation of a synchronized field in parent state' => [
                'uid' => 2,
                'l10nMode' => null,
                'allowLanguageSynchronization' => true,
                'l10nState' => '{"hidden":"parent"}',
                'expected' => true,
            ],
            'translation of a synchronized field in source state' => [
                'uid' => 2,
                'l10nMode' => null,
                'allowLanguageSynchronization' => true,
                'l10nState' => '{"hidden":"source"}',
                'expected' => true,
            ],
            'translation of a synchronized field in custom state' => [
                'uid' => 2,
                'l10nMode' => null,
                'allowLanguageSynchronization' => true,
                'l10nState' => '{"hidden":"custom"}',
                'expected' => false,
            ],
        ];
    }

    /**
     * The field counts as synchronized exactly where DataHandler ignores
     * a value submitted for it.
     */
    #[DataProvider('hiddenFieldDataProvider')]
    #[Test]
    public function isSynchronizedMatchesWhetherDataHandlerIgnoresASubmittedValue(
        int $uid,
        ?string $l10nMode,
        bool $allowLanguageSynchronization,
        ?string $l10nState,
        bool $expected
    ): void {
        if ($l10nMode !== null) {
            $GLOBALS['TCA']['tt_content']['columns']['hidden']['l10n_mode'] = $l10nMode;
        }
        if ($allowLanguageSynchronization) {
            $GLOBALS['TCA']['tt_content']['columns']['hidden']['config']['behaviour']['allowLanguageSynchronization'] = true;
        }
        $tcaSchemaFactory = $this->get(TcaSchemaFactory::class);
        $tcaSchemaFactory->rebuild($GLOBALS['TCA']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['l10n_state' => $l10nState], ['uid' => $uid]);
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $isSynchronized = new SynchronizedTranslationField()->isSynchronized(
            $tcaSchemaFactory->get('tt_content'),
            'hidden',
            BackendUtility::getRecord('tt_content', $uid)
        );

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tt_content' => [$uid => ['hidden' => 1]]], [], $backendUser);
        $dataHandler->process_datamap();
        $valueWasIgnored = (int)BackendUtility::getRecord('tt_content', $uid)['hidden'] === 0;

        self::assertSame($expected, $isSynchronized);
        self::assertSame($expected, $valueWasIgnored);
    }
}
