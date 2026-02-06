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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\EditDocumentController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class EditDocumentControllerLocalizationTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DA' => ['id' => 1, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
        'DE' => ['id' => 2, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/localization_permissions.csv');
        $pagesConnection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        foreach ([1 => 30, 2 => 31] as $languageId => $uid) {
            $pagesConnection->insert('pages', [
                'uid' => $uid,
                'pid' => 0,
                'title' => 'Translatable page ' . $languageId,
                'sys_language_uid' => $languageId,
                'l10n_parent' => 20,
                'perms_everybody' => 31,
            ]);
        }
        $this->writeSiteConfiguration(
            'localization-permissions',
            $this->buildSiteConfiguration(20, '/localization-permissions/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
            ]
        );
    }

    public static function languageSelectorOnlyOffersLocalizationsTheUserMayCreateDataProvider(): array
    {
        return [
            'all target languages are offered' => [
                'backendUserId' => 20,
                'expectedTargetLanguages' => [1, 2],
                'unexpectedTargetLanguages' => [],
            ],
            'target language not allowed for user is not offered' => [
                'backendUserId' => 21,
                'expectedTargetLanguages' => [2],
                'unexpectedTargetLanguages' => [1],
            ],
            'no target language is offered for record not allowed on page type' => [
                'backendUserId' => 20,
                'expectedTargetLanguages' => [],
                'unexpectedTargetLanguages' => [1, 2],
                'allowedRecordTypes' => ['pages'],
            ],
            'no target language is offered to admin for record not allowed on page type' => [
                'backendUserId' => 1,
                'expectedTargetLanguages' => [],
                'unexpectedTargetLanguages' => [1, 2],
                'allowedRecordTypes' => ['pages'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('languageSelectorOnlyOffersLocalizationsTheUserMayCreateDataProvider')]
    public function languageSelectorOnlyOffersLocalizationsTheUserMayCreate(int $backendUserId, array $expectedTargetLanguages, array $unexpectedTargetLanguages, ?array $allowedRecordTypes = null): void
    {
        if ($allowedRecordTypes !== null) {
            $GLOBALS['TCA']['pages']['types']['1']['allowedRecordTypes'] = $allowedRecordTypes;
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
            $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['doktype' => 1], ['uid' => 20]);
        }
        $backendUser = $this->setUpBackendUser($backendUserId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $request = new ServerRequest('https://www.example.com/', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => ['tt_content' => [200 => 'edit']]]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $content = (string)$this->get(EditDocumentController::class)->mainAction($request)->getBody();

        // The record is editable, so the form is rendered
        self::assertStringContainsString('data[tt_content][200]', $content);

        foreach ($expectedTargetLanguages as $targetLanguage) {
            self::assertStringContainsString('target-language="' . $targetLanguage . '"', $content);
        }
        foreach ($unexpectedTargetLanguages as $targetLanguage) {
            self::assertStringNotContainsString('target-language="' . $targetLanguage . '"', $content);
        }
    }
}
