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

namespace TYPO3\CMS\Backend\Tests\Functional\View\BackendLayout;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\View\BackendLayout\ContentFetcher;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Backend\View\Drawing\DrawingConfiguration;
use TYPO3\CMS\Backend\View\PageLayoutContext;
use TYPO3\CMS\Backend\View\PageViewMode;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContentFetcherTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DE' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF8'],
    ];

    /**
     * "X" (1) is copied to German, and the copy (3) is then connected to "Y" (2) as its translation.
     * "W" (4) has a German copy in free mode (5), which counts as copy of "W".
     */
    #[Test]
    public function getTranslationDataDecidesUntranslatedRecordsByTranslationParent(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TranslationParentChanged.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->writeSiteConfiguration(
            'test-site',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de'),
            ]
        );
        $request = new ServerRequest('https://example.com/')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByIdentifier('test-site'))
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $backendLayout = $this->get(BackendLayoutView::class)->getBackendLayoutForPage(1);
        $drawingConfiguration = DrawingConfiguration::create($backendLayout, [], PageViewMode::LayoutView);
        $drawingConfiguration->setSelectedLanguageIds([0, 1]);
        $pageContext = $this->get(PageContextFactory::class)->createWithLanguages($request, 1, [0, 1], $backendUser);
        $pageLayoutContext = new PageLayoutContext($pageContext, $backendLayout, $drawingConfiguration, $request);
        $subject = $this->get(ContentFetcher::class);

        $translationData = $subject->getTranslationData($pageLayoutContext, $subject->getFlatContentRecords($pageLayoutContext, 1), 1);

        self::assertSame(
            [1],
            $translationData['untranslatedRecordUids'],
            '"X" must be untranslated, as no German record has it as translation parent. "Y" is translated, "W" is copied in free mode'
        );
    }
}
