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

namespace TYPO3\CMS\Backend\Tests\Functional\ContextMenu\ItemProviders;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\ContextMenu\ContextMenu;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RecordProviderTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslatedContent.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    public static function visibilityItemDataProvider(): array
    {
        return [
            'default language record of an excluded field' => [
                'uid' => 1,
                'hiddenFieldTca' => ['l10n_mode' => 'exclude'],
                'l10nState' => null,
                'expected' => true,
            ],
            'translation of a translatable field' => [
                'uid' => 2,
                'hiddenFieldTca' => [],
                'l10nState' => null,
                'expected' => true,
            ],
            'translation of an excluded field' => [
                'uid' => 2,
                'hiddenFieldTca' => ['l10n_mode' => 'exclude'],
                'l10nState' => null,
                'expected' => false,
            ],
            'translation of a synchronized field in parent state' => [
                'uid' => 2,
                'hiddenFieldTca' => ['config' => ['behaviour' => ['allowLanguageSynchronization' => true]]],
                'l10nState' => '{"hidden":"parent"}',
                'expected' => false,
            ],
            'translation of a synchronized field in custom state' => [
                'uid' => 2,
                'hiddenFieldTca' => ['config' => ['behaviour' => ['allowLanguageSynchronization' => true]]],
                'l10nState' => '{"hidden":"custom"}',
                'expected' => true,
            ],
        ];
    }

    #[DataProvider('visibilityItemDataProvider')]
    #[Test]
    public function disableItemIsOfferedOnlyIfDisabledFieldIsNotSynchronized(int $uid, array $hiddenFieldTca, ?string $l10nState, bool $expected): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['hidden'] = array_replace_recursive($GLOBALS['TCA']['tt_content']['columns']['hidden'], $hiddenFieldTca);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['l10n_state' => $l10nState], ['uid' => $uid]);

        $items = $this->get(ContextMenu::class)->getItems('tt_content', (string)$uid);

        self::assertArrayHasKey('edit', $items);
        self::assertSame($expected, array_key_exists('disable', $items));
    }

    #[Test]
    public function enableItemIsNotOfferedForHiddenTranslationOfExcludedField(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['hidden']['l10n_mode'] = 'exclude';
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['hidden' => 1], ['uid' => 2]);

        $items = $this->get(ContextMenu::class)->getItems('tt_content', '2');

        self::assertArrayHasKey('edit', $items);
        self::assertArrayNotHasKey('enable', $items);
    }

    #[Test]
    public function contextMenuOfPageTreeRootOffersNewSubpage(): void
    {
        $items = $this->get(ContextMenu::class)->getItems('pages', '0');

        self::assertArrayHasKey('new', $items);
        self::assertArrayNotHasKey('edit', $items);
        self::assertArrayNotHasKey('disable', $items);
    }

    #[Test]
    public function deleteItemUsesWarningSeverityForSoftDeletableRecord(): void
    {
        $items = $this->get(ContextMenu::class)->getItems('tt_content', '1');

        self::assertSame(ContextualFeedbackSeverity::WARNING->value, $items['delete']['additionalAttributes']['data-severity']);
    }

    #[Test]
    public function deleteItemUsesErrorSeverityForRecordWithoutSoftDelete(): void
    {
        unset($GLOBALS['TCA']['tt_content']['ctrl']['delete']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $items = $this->get(ContextMenu::class)->getItems('tt_content', '1');

        self::assertSame(ContextualFeedbackSeverity::ERROR->value, $items['delete']['additionalAttributes']['data-severity']);
    }

    #[Test]
    public function deleteItemUsesWarningSeverityForPage(): void
    {
        $items = $this->get(ContextMenu::class)->getItems('pages', '1');

        self::assertSame(ContextualFeedbackSeverity::WARNING->value, $items['delete']['additionalAttributes']['data-severity']);
    }

    #[DataProvider('clipboardReleaseItemDataProvider')]
    #[Test]
    public function clipboardReleaseItemIsLabelledAsRelease(string $table, string $mode, string $itemName, string $expected): void
    {
        $GLOBALS['BE_USER']->pushModuleData('clipboard', [
            'normal' => ['mode' => $mode, 'el' => [$table . '|1' => '1']],
            'current' => 'normal',
        ]);

        $items = $this->get(ContextMenu::class)->getItems($table, '1');

        self::assertSame($expected, $items[$itemName]['label'] ?? null);
    }

    public static function clipboardReleaseItemDataProvider(): \Generator
    {
        yield 'copied record' => ['tt_content', 'copy', 'copyRelease', 'Copy release'];
        yield 'cut record' => ['tt_content', 'cut', 'cutRelease', 'Cut release'];
        yield 'copied page' => ['pages', 'copy', 'copyRelease', 'Copy release'];
        yield 'cut page' => ['pages', 'cut', 'cutRelease', 'Cut release'];
    }
}
