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

namespace TYPO3\CMS\Frontend\Tests\Functional\Upgrades;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\PageTsConfigFactory;
use TYPO3\CMS\Frontend\Upgrades\ContentElementLinkMigration;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContentElementLinkMigrationTest extends FunctionalTestCase
{
    #[Test]
    public function linksToContentElementsAreMigrated(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationBase.csv');
        $subject = $this->createSubject();

        self::assertTrue($subject->updateNecessary());
        self::assertTrue($subject->executeUpdate());
        self::assertFalse($subject->updateNecessary());
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationMigrated.csv');

        $subject->executeUpdate();
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationMigrated.csv');
    }

    #[Test]
    public function linksInFieldsWithoutRecordLinksKeepPageLink(): void
    {
        $GLOBALS['TCA']['tt_content']['columns']['header_link']['config']['allowedTypes'] = ['page', 'url', 'file'];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationBase.csv');

        $this->createSubject()->executeUpdate();

        $headerLink = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->select(['header_link'], 'tt_content', ['uid' => 20])
            ->fetchOne();
        self::assertSame('t3://page?uid=2#c10', $headerLink);
    }

    #[Test]
    public function updateIsNotNecessaryWithoutLinksToContentElements(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationMigrated.csv');

        self::assertFalse($this->createSubject()->updateNecessary());
    }

    #[Test]
    public function recordLinkHandlerContentOfAnotherTableIsReported(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationMigrated.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update(
            'pages',
            ['TSconfig' => 'TCEMAIN.linkHandler.content.configuration.table = tx_news_domain_model_news'],
            ['uid' => 1]
        );
        $subject = $this->createSubject();

        self::assertTrue($subject->updateNecessary());
        self::assertStringContainsString('"tx_news_domain_model_news" on page 1', $subject->getDescription());
    }

    #[Test]
    public function descriptionReportsNoConflictWithShippedRecordLinkHandler(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationBase.csv');

        self::assertStringNotContainsString('ATTENTION', $this->createSubject()->getDescription());
    }

    #[Test]
    public function userTsConfigOfBackendUserIsNotConsidered(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationBase.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->insert('be_users', [
            'uid' => 1,
            'username' => 'admin',
            'admin' => 1,
            'TSconfig' => 'page.TCEMAIN.linkHandler.content.configuration.table = tx_news_domain_model_news',
        ]);
        $this->setUpBackendUser(1);
        $subject = $this->createSubject();

        self::assertStringNotContainsString('ATTENTION', $subject->getDescription());
        $subject->executeUpdate();
        $this->assertCSVDataSet(__DIR__ . '/Fixtures/ContentElementLinkMigrationMigrated.csv');
    }

    private function createSubject(): ContentElementLinkMigration
    {
        return new ContentElementLinkMigration(
            $this->get(ConnectionPool::class),
            $this->get(TcaSchemaFactory::class),
            $this->get(PageAncestryResolver::class),
            $this->get(SiteFinder::class),
            $this->get(PageTsConfigFactory::class),
        );
    }
}
