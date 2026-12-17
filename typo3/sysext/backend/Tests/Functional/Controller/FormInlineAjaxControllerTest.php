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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\FormInlineAjaxController;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaColumnsProcessFieldLabels;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\InlineParentRecordTypeLabelProvider;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FormInlineAjaxControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    /**
     * @var array
     */
    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
        'DA' => ['id' => 1, 'title' => 'Dansk', 'locale' => 'da_DK.UTF8'],
    ];

    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_csv',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_testirrecsv_hotel.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/en/'),
                $this->buildLanguageConfiguration('DA', '/da/'),
            ]
        );
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function createActionWithNewParentReturnsResponseForInlineChildData(): void
    {
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-NEW59c1062549e56282348897-offers-tx_testirrecsv_offer',
                'context' => json_encode($this->getContextForSysLanguageUid(0)),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        $body = (string)$response->getBody();
        $jsonArray = json_decode($body, true);
        self::assertNotEmpty($jsonArray['data']);
    }

    #[Test]
    public function createActionWithoutAjaxContextReturnsANoOpResponseInsteadOfThrowing(): void
    {
        // Regression test: a stale/interrupted request (e.g. the browser
        // navigated away before this in-flight request completed) can arrive
        // with neither a parsed body nor query params carrying "ajax" at all.
        // This must degrade gracefully instead of a PHP "undefined array key"
        // warning escalating into an uncaught exception.
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody([]);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        self::assertSame(204, $response->getStatusCode());
    }

    #[Test]
    public function createActionWithExistingParentReturnsResponseForInlineChildData(): void
    {
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-NEW59c1062549e56282348897-offers-tx_testirrecsv_offer',
                'context' => json_encode($this->getContextForSysLanguageUid(0)),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        $body = (string)$response->getBody();
        $jsonArray = json_decode($body, true);
        self::assertNotEmpty($jsonArray['data']);
    }

    #[Test]
    public function createActionWithExistingLocalizedParentReturnsResponseWithLocalizedChildData(): void
    {
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-NEW59c1062549e56282348897-offers-tx_testirrecsv_offer',
                'context' => json_encode($this->getContextForSysLanguageUid(1)),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        $body = (string)$response->getBody();
        $jsonArray = json_decode($body, true);
        self::assertMatchesRegularExpression('/<option value="1"[^>]* selected="selected">Dansk<\/option>/', $jsonArray['data']);
    }

    #[Test]
    public function createActionWithExistingLocalizedParentAndNotLocalizableChildReturnsResponseWithChildData(): void
    {
        unset($GLOBALS['TCA']['tx_testirrecsv_offer']['ctrl']['languageField']);
        unset($GLOBALS['TCA']['tx_testirrecsv_offer']['ctrl']['transOrigPointerField']);
        unset($GLOBALS['TCA']['tx_testirrecsv_offer']['ctrl']['transOrigDiffSourceField']);
        unset($GLOBALS['TCA']['tx_testirrecsv_offer']['columns']['sys_language_uid']);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-NEW59c1062549e56282348897-offers-tx_testirrecsv_offer',
                'context' => json_encode($this->getContextForSysLanguageUid(1)),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        $body = (string)$response->getBody();
        $jsonArray = json_decode($body, true);
        self::assertDoesNotMatchRegularExpression('/<select[^>]* name="data\[tx_testirrecsv_offer\]\[NEW[[:alnum:]]+\]\[sys_language_uid\]"[^>]*>/', $jsonArray['data']);
    }

    #[Test]
    public function createActionPassesParentRecordTypeToInlineChild(): void
    {
        $this->registerInlineParentRecordTypeLabelProvider();
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-NEW59c1062549e56282348897-offers-tx_testirrecsv_offer',
                'context' => json_encode($this->getContextForSysLanguageUid(0, ['parentRecordType' => 'textpic'])),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->createAction($request);
        $jsonArray = json_decode((string)$response->getBody(), true);
        self::assertStringContainsString('Parent record type: textpic', $jsonArray['data']);
    }

    #[Test]
    public function detailsActionPassesParentRecordTypeToInlineChild(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_testirrecsv_offer.csv');
        $this->registerInlineParentRecordTypeLabelProvider();
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-1-offers-tx_testirrecsv_offer-1',
                'context' => json_encode($this->getContextForSysLanguageUid(0, ['parentRecordType' => 'textpic'], ['originalReturnUrl' => ''])),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->detailsAction($request);
        $jsonArray = json_decode((string)$response->getBody(), true);
        self::assertStringContainsString('Parent record type: textpic', $jsonArray['data']);
    }

    #[Test]
    public function detailsActionReturnsForbiddenResponseIfUserIsNotAllowedToEditChild(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_testirrecsv_offer.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users_inline_restricted.csv');
        $backendUser = $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $parsedBody = [
            'ajax' => [
                0 => 'data-1-tx_testirrecsv_hotel-1-offers-tx_testirrecsv_offer-1',
                'context' => json_encode($this->getContextForSysLanguageUid(0, [], ['originalReturnUrl' => ''])),
            ],
        ];
        $request = new ServerRequest();
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']));
        $request = $request->withParsedBody($parsedBody);
        $response = $this->get(FormInlineAjaxController::class)->detailsAction($request);
        self::assertSame(403, $response->getStatusCode());
        self::assertNotEmpty(json_decode((string)$response->getBody(), true)['message'] ?? '');
    }

    private function registerInlineParentRecordTypeLabelProvider(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][InlineParentRecordTypeLabelProvider::class] = [
            'depends' => [TcaColumnsProcessFieldLabels::class],
        ];
    }

    private function getContextForSysLanguageUid(int $sysLanguageUid, array $inline = [], array $additionalConfig = []): array
    {
        $config = [
            'type' => 'inline',
            'foreign_table' => 'tx_testirrecsv_offer',
            'maxitems' => 10,
            'appearance' => [
                'showSynchronizationLink' => 1,
                'showAllLocalizationLink' => 1,
                'showPossibleLocalizationRecords' => true,
                'levelLinksPosition' => 'top',
                'enabledControls' => [
                    'info' => true,
                    'new' => true,
                    'dragdrop' => true,
                    'sort' => true,
                    'hide' => true,
                    'delete' => true,
                    'localize' => true,
                ],
            ],
            'default' => '',
            'inline' => [
                'parentSysLanguageUid' => $sysLanguageUid,
                'first' => false,
                'last' => false,
            ] + $inline,
        ] + $additionalConfig;
        $configJson = json_encode($config);
        return [
            'config' => $configJson,
            'hmac' => (new HashService())->hmac($configJson, 'InlineContext'),
        ];
    }
}
