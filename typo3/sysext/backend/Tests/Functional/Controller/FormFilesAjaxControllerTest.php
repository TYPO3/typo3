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
use TYPO3\CMS\Backend\Controller\FormFilesAjaxController;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaColumnsProcessFieldLabels;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Tests\Functional\Form\Fixtures\InlineParentRecordTypeLabelProvider;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FormFilesAjaxControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_irre_csv',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Form/Fixtures/FormDataProviderInlineParent.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['thumbnails'] = false;
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][InlineParentRecordTypeLabelProvider::class] = [
            'depends' => [TcaColumnsProcessFieldLabels::class],
        ];
    }

    #[Test]
    public function createActionPassesParentRecordTypeToFileReference(): void
    {
        $response = $this->get(FormFilesAjaxController::class)->createAction(
            $this->createRequest('data-1-tt_content-4-image-sys_file_reference', '1')
        );
        $jsonArray = json_decode((string)$response->getBody(), true);
        self::assertStringContainsString('Parent record type: textpic', $jsonArray['data']);
    }

    #[Test]
    public function detailsActionPassesParentRecordTypeToFileReference(): void
    {
        $response = $this->get(FormFilesAjaxController::class)->detailsAction(
            $this->createRequest('data-1-tt_content-4-image-sys_file_reference-1')
        );
        $jsonArray = json_decode((string)$response->getBody(), true);
        self::assertStringContainsString('Parent record type: textpic', $jsonArray['data']);
    }

    private function createRequest(string $domObjectId, ?string $fileId = null): ServerRequest
    {
        $configJson = json_encode([
            'type' => 'file',
            'foreign_table' => 'sys_file_reference',
            'foreign_field' => 'uid_foreign',
            'foreign_sortby' => 'sorting_foreign',
            'foreign_table_field' => 'tablenames',
            'foreign_match_fields' => [
                'fieldname' => 'image',
            ],
            'foreign_label' => 'uid_local',
            'foreign_selector' => 'uid_local',
            'maxitems' => 10,
            'appearance' => [
                'enabledControls' => [
                    'info' => true,
                    'dragdrop' => true,
                    'sort' => false,
                    'hide' => true,
                    'delete' => true,
                    'localize' => true,
                ],
            ],
            'originalReturnUrl' => '',
            'inline' => [
                'parentSysLanguageUid' => 0,
                'parentRecordType' => 'textpic',
                'first' => false,
                'last' => false,
            ],
        ]);
        $ajax = [
            0 => $domObjectId,
            'context' => json_encode([
                'config' => $configJson,
                'hmac' => (new HashService())->hmac($configJson, 'FilesContext'),
            ]),
        ];
        if ($fileId !== null) {
            $ajax[1] = $fileId;
        }
        return (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withParsedBody(['ajax' => $ajax]);
    }
}
