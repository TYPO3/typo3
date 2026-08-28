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

namespace TYPO3\CMS\Redirects\Tests\Functional\Security;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Ensures that the per-site redirect permission boundary that RedirectPermissionGuard
 * enforces on the datamap (create/update) is also enforced on the cmdmap (delete, ...).
 *
 * A restricted, non-admin backend user with generic sys_redirect table modify rights,
 * who may only manage redirects of "bar.com", must not be able to delete a redirect
 * belonging to "foo.com" via a direct DataHandler command.
 */
final class RedirectCmdmapPermissionGuardTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en-US'],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/sys_redirect.csv');

        $this->writeSiteConfiguration(
            'bar',
            $this->buildSiteConfiguration(13, 'https://bar.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', 'https://bar.com/')],
        );
        $this->writeSiteConfiguration(
            'foo',
            $this->buildSiteConfiguration(14, 'https://foo.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', 'https://foo.com/')],
        );
    }

    #[Test]
    public function restrictedUserCanNotDeleteRedirectOfInaccessibleSiteViaCmdmap(): void
    {
        $this->authenticateUser(2);
        $this->deleteRedirect(1);

        self::assertFalse(
            $this->redirectIsGone(1),
            'A restricted user must not be able to delete a redirect of a site they cannot manage.'
        );
    }

    #[Test]
    public function restrictedUserCanDeleteRedirectOfAccessibleSiteViaCmdmap(): void
    {
        $this->authenticateUser(2);
        $this->deleteRedirect(2);

        self::assertTrue(
            $this->redirectIsGone(2),
            'A restricted user must still be able to delete a redirect of a site they manage.'
        );
    }

    #[Test]
    public function adminCanDeleteRedirectViaCmdmap(): void
    {
        $this->authenticateUser(1);
        $this->deleteRedirect(1);

        self::assertTrue(
            $this->redirectIsGone(1),
            'An admin user is allowed to delete any redirect.'
        );
    }

    private function authenticateUser(int $uid): void
    {
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function deleteRedirect(int $uid): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['sys_redirect' => [$uid => ['delete' => 1]]], $GLOBALS['BE_USER']);
        $dataHandler->process_cmdmap();
    }

    private function redirectIsGone(int $uid): bool
    {
        $row = $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select(['deleted'], 'sys_redirect', ['uid' => $uid])
            ->fetchAssociative();

        // "Gone" means either hard-deleted (row absent) or soft-deleted (deleted flag set).
        return $row === false || (int)$row['deleted'] === 1;
    }
}
