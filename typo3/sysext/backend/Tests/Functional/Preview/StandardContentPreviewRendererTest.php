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

namespace TYPO3\CMS\Backend\Tests\Functional\Preview;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Preview\StandardContentPreviewRenderer;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumn;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem;
use TYPO3\CMS\Backend\View\PageLayoutContext;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StandardContentPreviewRendererTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/shortcut_content.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
    }

    #[Test]
    public function shortcutPreviewOfDefaultLanguageRecordShowsReferencedRecord(): void
    {
        $preview = $this->renderPreviewContent(3);

        self::assertStringContainsString('Referenced record <span class="text-variant">[1] ', $preview);
        self::assertStringContainsString('data-contextmenu-uid="1"', $preview);
    }

    #[Test]
    public function shortcutPreviewOfTranslatedRecordShowsTranslationOfReferencedRecord(): void
    {
        $preview = $this->renderPreviewContent(4);

        self::assertStringContainsString('Referenced record translated <span class="text-variant">[2] ', $preview);
        self::assertStringContainsString('data-contextmenu-uid="2"', $preview);
    }

    #[Test]
    public function shortcutPreviewOfTranslatedRecordFallsBackToUntranslatedReferencedRecord(): void
    {
        $preview = $this->renderPreviewContent(6);

        self::assertStringContainsString('Untranslated record <span class="text-variant">[5] ', $preview);
        self::assertStringContainsString('data-contextmenu-uid="5"', $preview);
    }

    private function renderPreviewContent(int $uid): string
    {
        $request = (new ServerRequest('https://example.com/typo3/module/web/layout', 'GET'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams(
                [
                    'HTTP_HOST' => 'example.com',
                    'HTTPS' => 'on',
                    'REQUEST_URI' => '/typo3/module/web/layout',
                    'SCRIPT_NAME' => '/typo3/index.php',
                ],
                [],
                '/var/www/html',
                ''
            ));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $context = self::createStub(PageLayoutContext::class);
        $context->method('getCurrentRequest')->willReturn($request);
        $record = $this->get(RecordFactory::class)->createResolvedRecordFromDatabaseRow(
            'tt_content',
            BackendUtility::getRecord('tt_content', $uid)
        );
        $item = new GridColumnItem($context, self::createStub(GridColumn::class), $record);
        return $this->get(StandardContentPreviewRenderer::class)->renderPageModulePreviewContent($item);
    }
}
