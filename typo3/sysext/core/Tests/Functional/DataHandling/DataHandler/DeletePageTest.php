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
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Deleting a page deletes the records on it, their translations and their workspace versions, each once.
 */
final class DeletePageTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example'];

    #[Test]
    public function deletePageCausesNoErrorsWithTranslatedSubpage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/DeletePage/TranslatedSubpages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $dataHandler = $this->deletePageAsUser(1, 1);
        self::assertSame([], $dataHandler->errorLog);
    }

    public static function nonAdminDeletingPageDeletesTranslatedAndOrphanedContentOnceDataProvider(): array
    {
        return [
            'with permission to edit content' => [Permission::ALL],
            'without permission to edit content' => [Permission::ALL & ~Permission::CONTENT_EDIT],
        ];
    }

    #[Test]
    #[DataProvider('nonAdminDeletingPageDeletesTranslatedAndOrphanedContentOnceDataProvider')]
    public function nonAdminDeletingPageDeletesTranslatedAndOrphanedContentOnce(int $pagePermissions): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/DeletePage/TranslatedPageWithTranslatedContent.csv');
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            ['perms_user' => $pagePermissions, 'perms_group' => $pagePermissions],
            ['pid' => 1]
        );
        $dataHandler = $this->deletePageAsUser(2, 2);
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/DeletePage/TranslatedPageWithTranslatedContentDeletedResult.csv');
        $this->assertDeletedOnce(['pages' => [2, 3], 'tt_content' => [10, 11, 12, 13, 14, 15, 16], 'sys_file_reference' => [20, 21]]);
    }

    #[Test]
    public function nonAdminWithoutAccessToAllLanguagesDeletingPageDeletesNothing(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/DeletePage/TranslatedPageWithTranslatedContent.csv');
        $dataHandler = $this->deletePageAsUser(2, 2, '0');
        self::assertSame(['[1.3]: Attempt to delete page which has prohibited localizations'], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/DeletePage/TranslatedPageWithTranslatedContentNotDeletedResult.csv');
    }

    public static function deletingPageInLiveDiscardsWorkspaceVersionsAndNewWorkspaceRecordsDataProvider(): array
    {
        return [
            'admin' => [1],
            'editor without access to the workspace' => [3],
        ];
    }

    #[Test]
    #[DataProvider('deletingPageInLiveDiscardsWorkspaceVersionsAndNewWorkspaceRecordsDataProvider')]
    public function deletingPageInLiveDiscardsWorkspaceVersionsAndNewWorkspaceRecords(int $backendUserId): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/DeletePage/PageWithWorkspaceVersions.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $dataHandler = $this->deletePageAsUser($backendUserId, 2);
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/DeletePage/PageWithWorkspaceVersionsDeletedResult.csv');
        $this->assertDeletedOnce(['pages' => [2, 3], 'tt_content' => [10, 11, 12]]);
    }

    #[Test]
    public function deletingPageDeletesInlineChildrenOfTheSameTableOnce(): void
    {
        $this->importCSVDataSet(__DIR__ . '/DataSet/DeletePage/PageWithNestedInlineRecords.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users_admin.csv');
        $dataHandler = $this->deletePageAsUser(1, 2);
        self::assertSame([], $dataHandler->errorLog);
        $this->assertCSVDataSet(__DIR__ . '/DataSet/DeletePage/PageWithNestedInlineRecordsDeletedResult.csv');
        $this->assertDeletedOnce(['pages' => [2], 'tx_blogexample_domain_model_folder' => [1, 2]]);
    }

    private function deletePageAsUser(int $backendUserId, int $pageId, ?string $allowedLanguages = null): DataHandler
    {
        $backendUser = $this->setUpBackendUser($backendUserId);
        if ($allowedLanguages !== null) {
            $backendUser->groupData['allowed_languages'] = $allowedLanguages;
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['pages' => [$pageId => ['delete' => 1]]]);
        $dataHandler->process_cmdmap();
        return $dataHandler;
    }

    /**
     * @param array<string, list<int>> $records
     */
    private function assertDeletedOnce(array $records): void
    {
        foreach ($records as $table => $uids) {
            foreach ($uids as $uid) {
                $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_history');
                $count = (int)$queryBuilder->count('uid')->from('sys_history')
                    ->where(
                        $queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter($table)),
                        $queryBuilder->expr()->eq('recuid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                        $queryBuilder->expr()->eq('actiontype', $queryBuilder->createNamedParameter(RecordHistoryStore::ACTION_DELETE, Connection::PARAM_INT))
                    )
                    ->executeQuery()
                    ->fetchOne();
                self::assertSame(1, $count, $table . ':' . $uid . ' is deleted once');
            }
        }
    }
}
