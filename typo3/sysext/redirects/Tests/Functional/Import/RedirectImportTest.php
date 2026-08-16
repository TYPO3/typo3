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

namespace TYPO3\CMS\Redirects\Tests\Functional\Import;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Redirects\Import\RedirectImportAnalyzer;
use TYPO3\CMS\Redirects\Import\RedirectImporter;
use TYPO3\CMS\Redirects\Import\RedirectImportItem;
use TYPO3\CMS\Redirects\Import\RedirectImportItemState;
use TYPO3\CMS\Redirects\Import\RedirectImportParser;
use TYPO3\CMS\Redirects\Import\RedirectImportSettings;
use TYPO3\CMS\Redirects\Service\RedirectCacheService;
use TYPO3\CMS\Redirects\Service\RedirectService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RedirectImportTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://example.com/'),
                $this->buildLanguageConfiguration('DE', 'https://de.example.com/'),
            ]
        );
    }

    private function settings(string $sourceHost = 'example.com'): RedirectImportSettings
    {
        return new RedirectImportSettings($sourceHost);
    }

    /**
     * @return list<RedirectImportItem>
     */
    private function analyze(string $input, ?RedirectImportSettings $settings = null): array
    {
        $settings ??= $this->settings();

        return $this->get(RedirectImportAnalyzer::class)->analyze(
            $this->get(RedirectImportParser::class)->parse($input),
            $settings
        );
    }

    /**
     * @return list<RedirectImportItem>
     */
    private function import(string $input, ?RedirectImportSettings $settings = null): array
    {
        $settings ??= $this->settings();

        return $this->get(RedirectImporter::class)->import(
            $this->get(RedirectImportParser::class)->parse($input),
            $settings
        );
    }

    #[Test]
    public function internalTargetIsResolvedToThePageItPointsAt(): void
    {
        $items = $this->analyze('/old-shoes;https://example.com/products/shoes');

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertSame(4, $items[0]->getPageId());
        self::assertSame(0, $items[0]->getLanguageId());
        self::assertSame('t3://page?uid=4&_language=0', $items[0]->getTargetLink());
    }

    #[Test]
    public function targetOfATranslationCarriesTheLanguage(): void
    {
        $items = $this->analyze('/alte-schuhe;https://de.example.com/produkte/schuhe');

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertSame(1, $items[0]->getLanguageId());
        self::assertStringContainsString('_language=1', $items[0]->getTargetLink());
    }

    #[Test]
    public function relativeTargetIsResolvedAgainstTheSourceHost(): void
    {
        $items = $this->analyze('/old-shoes;/products/shoes');

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertSame(4, $items[0]->getPageId());
    }

    #[Test]
    #[TestWith(['4', 4, 0])]
    #[TestWith(['t3://page?uid=4', 4, 0])]
    #[TestWith(['t3://page?uid=4&_language=1', 4, 1])]
    #[TestWith(['5', 4, 1])]
    public function pageIdTargetIsStoredAsPageReference(string $target, int $expectedPageId, int $expectedLanguageId): void
    {
        $items = $this->analyze('/old-shoes;' . $target);

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertSame($expectedPageId, $items[0]->getPageId());
        self::assertSame($expectedLanguageId, $items[0]->getLanguageId());
        self::assertSame(
            't3://page?uid=' . $expectedPageId . '&_language=' . $expectedLanguageId,
            $items[0]->getTargetLink()
        );
    }

    #[Test]
    public function pageIdTargetDoesNotNeedASourceHost(): void
    {
        $items = $this->analyze('/old-shoes;4', $this->settings('*'));

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertSame('t3://page?uid=4&_language=0', $items[0]->getTargetLink());
    }

    #[Test]
    public function pageIdTargetIsImportedOnTheRootPageOfItsSite(): void
    {
        $items = $this->import('/old-shoes;4', $this->settings('*'));

        self::assertSame(RedirectImportItemState::Created, $items[0]->getState());
        $row = $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select(['pid', 'target'], 'sys_redirect', ['uid' => $items[0]->getCreatedUid()])
            ->fetchAssociative();
        self::assertSame(1, (int)$row['pid']);
        self::assertSame('t3://page?uid=4&_language=0', $row['target']);
    }

    #[Test]
    public function externalTargetIsStoredAsGiven(): void
    {
        $items = $this->analyze('/campaign;https://other-domain.example/landingpage');

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertNull($items[0]->getPageId());
        self::assertSame('https://other-domain.example/landingpage', $items[0]->getTargetLink());
    }

    #[Test]
    public function targetWithoutAMatchingPageIsReported(): void
    {
        $items = $this->analyze('/old;https://example.com/there-is-no-such-page');

        self::assertSame(RedirectImportItemState::TargetNotResolvable, $items[0]->getState());
    }

    #[Test]
    public function sourcePointingAtItselfIsSkipped(): void
    {
        $items = $this->analyze('https://example.com/contact;https://example.com/contact');

        self::assertSame(RedirectImportItemState::SourceEqualsTarget, $items[0]->getState());
    }

    #[Test]
    public function sourceWithoutAPathIsInvalid(): void
    {
        $items = $this->analyze(';https://example.com/contact');

        self::assertSame(RedirectImportItemState::InvalidSource, $items[0]->getState());
    }

    #[Test]
    public function queryInTheSourceEnablesRespectQueryParameters(): void
    {
        $items = $this->analyze('/old-page?id=5;https://example.com/contact');

        self::assertTrue($items[0]->getRespectQueryParameters());
        self::assertSame('/old-page?id=5', $items[0]->getSourcePath());
    }

    #[Test]
    public function trailingSlashInFrontOfTheQueryIsRemoved(): void
    {
        $items = $this->analyze('/old-page/?id=5;https://example.com/contact');

        self::assertSame('/old-page?id=5', $items[0]->getSourcePath());
    }

    #[Test]
    public function queryParameterOrderIsKeptAsGiven(): void
    {
        $items = $this->analyze('/old-page?b=2&a=1;https://example.com/contact');

        self::assertSame('/old-page?b=2&a=1', $items[0]->getSourcePath());
    }

    #[Test]
    public function sourceWithoutQueryDoesNotRespectQueryParameters(): void
    {
        $items = $this->analyze('/old-page;https://example.com/contact');

        self::assertFalse($items[0]->getRespectQueryParameters());
        self::assertSame('/old-page', $items[0]->getSourcePath());
    }

    #[Test]
    public function hostOfTheSourceLineWinsOverTheConfiguredSourceHost(): void
    {
        $items = $this->analyze('https://de.example.com/alt;https://example.com/contact');

        self::assertSame('de.example.com', $items[0]->getSourceHost());
        self::assertSame('/alt', $items[0]->getSourcePath());
    }

    #[Test]
    public function existingRedirectWithTheSameTargetIsAnIdenticalDuplicate(): void
    {
        $this->import('/old-page;https://example.com/contact');

        $items = $this->analyze('/old-page;https://example.com/contact');

        self::assertSame(RedirectImportItemState::DuplicateIdentical, $items[0]->getState());
        self::assertNotNull($items[0]->getExistingUid());
    }

    #[Test]
    public function existingRedirectWithAnotherTargetIsAConflictingDuplicate(): void
    {
        $this->import('/old-page;https://example.com/contact');

        $items = $this->analyze('/old-page;https://example.com/products/shoes');

        self::assertSame(RedirectImportItemState::DuplicateConflicting, $items[0]->getState());
    }

    #[Test]
    public function importWritesTheRecord(): void
    {
        $items = $this->import('/old-shoes;https://example.com/products/shoes');

        self::assertSame(RedirectImportItemState::Created, $items[0]->getState());
        self::assertNotNull($items[0]->getCreatedUid());

        $row = $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select(['*'], 'sys_redirect', ['uid' => $items[0]->getCreatedUid()])
            ->fetchAssociative();

        self::assertSame('example.com', $row['source_host']);
        self::assertSame('/old-shoes', $row['source_path']);
        self::assertSame('t3://page?uid=4&_language=0', $row['target']);
        self::assertSame(307, (int)$row['target_statuscode']);
        self::assertSame(2, (int)$row['creation_type']);
        self::assertSame(0, (int)$row['respect_query_parameters']);
        // Stored on the root page of the site, the way SlugService stores auto created ones.
        self::assertSame(1, (int)$row['pid']);
    }

    #[Test]
    public function importWritesRespectQueryParametersForASourceWithQuery(): void
    {
        $items = $this->import('/old-page?id=5;https://example.com/contact');

        $row = $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select(['*'], 'sys_redirect', ['uid' => $items[0]->getCreatedUid()])
            ->fetchAssociative();

        self::assertSame('/old-page?id=5', $row['source_path']);
        self::assertSame(1, (int)$row['respect_query_parameters']);
    }

    /**
     * There is no dry run flag: analyzing instead of importing is the dry run, and this is
     * what the preview of the module does.
     */
    #[Test]
    public function analyzingWritesNothing(): void
    {
        $items = $this->analyze('/old-shoes;https://example.com/products/shoes');

        self::assertSame(RedirectImportItemState::Importable, $items[0]->getState());
        self::assertNull($items[0]->getCreatedUid());
        self::assertSame(0, $this->countRedirects());
    }

    #[Test]
    public function onlyImportableLinesAreWritten(): void
    {
        $input = implode("\n", [
            '/old-shoes;https://example.com/products/shoes',
            '/contact;https://example.com/there-is-no-such-page',
            '/old-contact;https://example.com/contact',
        ]);

        $items = $this->import($input);

        self::assertSame(RedirectImportItemState::Created, $items[0]->getState());
        self::assertSame(RedirectImportItemState::TargetNotResolvable, $items[1]->getState());
        self::assertSame(RedirectImportItemState::Created, $items[2]->getState());
        self::assertSame(2, $this->countRedirects());
    }

    #[Test]
    public function importWritesMoreLinesThanFitIntoASingleChunk(): void
    {
        $lines = [];
        for ($i = 1; $i <= 120; $i++) {
            $lines[] = '/old-' . $i . ';https://example.com/contact';
        }

        $items = $this->import(implode("\n", $lines));

        self::assertCount(120, $items);
        self::assertSame(120, $this->countRedirects());
        self::assertSame(RedirectImportItemState::Created, $items[119]->getState());
    }

    /**
     * The test that proves the whole normalization: a source carrying a query string has to
     * be stored in exactly the form RedirectService looks it up in, otherwise the imported
     * redirect exists in the database but silently never matches.
     */
    #[Test]
    public function importedRedirectWithAQueryInTheSourceIsMatchedByTheRedirectService(): void
    {
        $this->import('/old-page?id=5;https://example.com/products/shoes');
        $this->get(RedirectCacheService::class)->rebuildAll();

        $matched = $this->get(RedirectService::class)->matchRedirect('example.com', '/old-page', 'id=5');

        self::assertIsArray($matched);
        self::assertSame('t3://page?uid=4&_language=0', $matched['target']);
    }

    #[Test]
    public function importedRedirectWithoutAQueryIsMatchedByTheRedirectService(): void
    {
        $this->import('/old-page;https://example.com/products/shoes');
        $this->get(RedirectCacheService::class)->rebuildAll();

        $matched = $this->get(RedirectService::class)->matchRedirect('example.com', '/old-page');

        self::assertIsArray($matched);
        self::assertSame('t3://page?uid=4&_language=0', $matched['target']);
    }

    #[Test]
    #[TestWith(['/old', '/old/'])]
    #[TestWith(['/old/', '/old'])]
    #[TestWith(['/old/?id=5', '/old?id=5'])]
    public function existingRedirectDifferingOnlyInTheTrailingSlashIsADuplicate(string $existing, string $imported): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_redirect')->insert('sys_redirect', [
            'source_host' => 'example.com',
            'source_path' => $existing,
            'respect_query_parameters' => str_contains($existing, '?') ? 1 : 0,
            'target' => 'https://other-domain.example/',
        ]);

        $items = $this->analyze($imported . ';https://example.com/contact');

        self::assertSame(RedirectImportItemState::DuplicateConflicting, $items[0]->getState());
    }

    #[Test]
    public function sourceRepeatedWithinTheListIsOnlyImportedOnce(): void
    {
        $items = $this->import(implode("\n", [
            '/old;https://example.com/contact',
            '/old/;https://example.com/contact',
            '/old;https://example.com/products/shoes',
        ]));

        self::assertSame(
            [
                RedirectImportItemState::Created,
                RedirectImportItemState::DuplicateIdentical,
                RedirectImportItemState::DuplicateConflicting,
            ],
            array_map(static fn(RedirectImportItem $item): RedirectImportItemState => $item->getState(), $items)
        );
        self::assertSame(1, $this->countRedirects());
    }

    #[Test]
    #[TestWith([';/contact', 'The source is empty.'])]
    #[TestWith(['https://example.com;/contact', 'The source "https://example.com" has no path.'])]
    #[TestWith(['/old;', 'The target is empty.'])]
    #[TestWith(['/old;contact', 'No site matches the target "contact".', 'unknown.test'])]
    #[TestWith(['/old;https://example.com/nope', 'The target "https://example.com/nope" does not match a page of the site "website-local".'])]
    #[TestWith(['/old;99', 'The page 99 of the target "99" does not exist.'])]
    #[TestWith(['/old;t3://page?uid=99', 'The page 99 of the target "t3://page?uid=99" does not exist.'])]
    #[TestWith(['/old;t3://page?uid=6', 'The page 6 of the target "t3://page?uid=6" does not exist.'])]
    #[TestWith(['/old;t3://page?uid=4&_language=7', 'The language 7 of the target "t3://page?uid=4&_language=7" is not available in the site "website-local".'])]
    #[TestWith(['/old;7', 'The page 7 of the target "7" belongs to no site.'])]
    public function rejectedLineExplainsWhy(string $line, string $expectedMessage, string $sourceHost = 'example.com'): void
    {
        $items = $this->analyze($line, $this->settings($sourceHost));

        self::assertSame($expectedMessage, $items[0]->getMessage());
    }

    private function countRedirects(): int
    {
        return (int)$this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->count('uid', 'sys_redirect', []);
    }
}
