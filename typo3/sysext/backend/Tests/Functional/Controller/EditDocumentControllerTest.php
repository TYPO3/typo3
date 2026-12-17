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
use TYPO3\CMS\Backend\Tests\Functional\Controller\Fixtures\EditDocumentControllerWithItsOwnSlugFields;
use TYPO3\CMS\Backend\Tests\Functional\Controller\Fixtures\RejectNewRecordsHook;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class EditDocumentControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/backend/Tests/Functional/Controller/Fixtures/Extensions/test_persist_null',
    ];
    private EditDocumentController $subject;

    private NormalizedParams $normalizedParams;

    /**
     * Sets up this test case.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/test_persist_null.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $this->subject = $this->get(EditDocumentController::class);
        $this->normalizedParams = new NormalizedParams(['HTTP_HOST' => 'www.example.com', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/typo3/record/edit'], [], '', '');
    }

    #[Test]
    public function processedDataTakesOverDefaultValues(): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $defaultValues = [
            'colPos' => 123,
            'CType' => 'bullets',
        ];

        $queryParams = $this->getQueryParamsWithDefaults($defaultValues);
        $parsedBody = $this->getParsedBody();

        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);

        $newRecord = BackendUtility::getRecord('tt_content', 2);
        self::assertEquals(
            [$defaultValues['colPos'], $defaultValues['CType']],
            [$newRecord['colPos'], $newRecord['CType']]
        );
        // Redirect to GET is applied after processing
        self::assertEquals(302, $response->getStatusCode());
    }

    #[Test]
    public function processedDataDoesNotOverridePostWithDefaultValues(): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $defaultValues = [
            'colPos' => 123,
            'CType' => 'bullets',
        ];

        $queryParams = $this->getQueryParamsWithDefaults($defaultValues);
        $parsedBody = $this->getParsedBody(['colPos' => 0, 'CType' => 'text']);
        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);

        $newRecord = BackendUtility::getRecord('tt_content', 2);
        self::assertEquals(
            [0, 'text'],
            [$newRecord['colPos'], $newRecord['CType']],
        );
        // Redirect to GET is applied after processing
        self::assertEquals(302, $response->getStatusCode());
    }

    #[Test]
    public function redirectAfterPersistingNewRecordDropsDefaultValues(): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($this->getQueryParamsWithDefaults(['CType' => 'bullets']))
            ->withParsedBody($this->getParsedBody());
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);

        self::assertEquals(302, $response->getStatusCode());
        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $redirectQueryParams);
        self::assertSame(['tt_content' => ['2' => 'edit']], $redirectQueryParams['edit']);
        self::assertArrayNotHasKey('defVals', $redirectQueryParams);
    }

    #[Test]
    public function redirectAfterRejectedNewRecordKeepsDefaultValues(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['rejectNewRecords'] = RejectNewRecordsHook::class;
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($this->getQueryParamsWithDefaults(['CType' => 'bullets']))
            ->withParsedBody($this->getParsedBody());
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);

        self::assertNull(BackendUtility::getRecord('tt_content', 2));
        self::assertEquals(302, $response->getStatusCode());
        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $redirectQueryParams);
        self::assertSame(['tt_content' => ['-1' => 'new']], $redirectQueryParams['edit']);
        self::assertSame(['tt_content' => ['CType' => 'bullets']], $redirectQueryParams['defVals'] ?? null);
    }

    #[Test]
    public function redirectAfterSaveAndNewKeepsDefaultValues(): void
    {
        $parsedBody = $this->getParsedBody();
        unset($parsedBody['_savedok']);
        $parsedBody['_savedoknew'] = '1';
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($this->getQueryParamsWithDefaults(['CType' => 'bullets']))
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);

        self::assertNotNull(BackendUtility::getRecord('tt_content', 2));
        self::assertEquals(302, $response->getStatusCode());
        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $redirectQueryParams);
        self::assertSame(['tt_content' => ['-2' => 'new']], $redirectQueryParams['edit']);
        self::assertSame(['tt_content' => ['CType' => 'bullets']], $redirectQueryParams['defVals'] ?? null);
    }

    #[Test]
    public function savedokaddrecordRedirectsToWizardAddWithTheRealPersistedUid(): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $queryParams = [
            'edit' => [
                'tt_content' => [
                    -1 => 'new',
                ],
            ],
        ];
        $parsedBody = [
            'data' => [
                'tt_content' => [
                    'NEW123456' => [
                        'sys_language_uid' => 0,
                        'header' => 'Test header',
                        'pid' => -1,
                    ],
                ],
            ],
            '_savedokaddrecord' => '1',
            'addRecordAfterSave' => [
                'originalUid' => 'NEW123456',
                'ownerTable' => 'tt_content',
                'ownerField' => 'some_group_field',
                'table' => 'sys_category',
                'pid' => '1',
                'setValue' => 'append',
                'flexFormPath' => '',
            ],
        ];

        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $response = $this->subject->mainAction($request);

        self::assertEquals(302, $response->getStatusCode());

        $newRecord = BackendUtility::getRecord('tt_content', 2);
        self::assertSame('Test header', $newRecord['header']);

        $location = $response->getHeaderLine('Location');
        self::assertStringContainsString('wizard/add', $location);
        self::assertStringContainsString('uid%5D=' . $newRecord['uid'], $location);
        self::assertStringContainsString('table%5D=tt_content', $location);
        self::assertStringContainsString('field%5D=some_group_field', $location);
        self::assertStringNotContainsString('NEW123456', $location);

        // Once the wizard is done, it must redirect back to the document that was
        // being edited (built server-side from the now-persisted editconf), not to
        // whatever URL a client happened to submit. See add-record.ts, which
        // deliberately no longer sends its own returnUrl for this exact reason.
        $decodedLocation = rawurldecode(rawurldecode($location));
        self::assertStringContainsString('typo3/record/edit', $decodedLocation);
        self::assertStringContainsString('edit[tt_content][' . $newRecord['uid'] . ']=edit', $decodedLocation);
    }

    #[Test]
    public function savedokaddrecordKeepsQueryParametersOfTheCurrentDocumentInTheReturnUrl(): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        // This is how Wizard/AddController opens a new record: "returnEditConf" tells it
        // to link the record back into the field of the document that started the wizard,
        // once this document is closed. It must survive a nested "+" click, otherwise the
        // outer wizard never links anything.
        $queryParams = [
            'edit' => [
                'tt_content' => [
                    -1 => 'new',
                ],
            ],
            'returnEditConf' => 1,
            'columnsOnly' => [
                'tt_content' => ['header'],
            ],
        ];
        $parsedBody = [
            'data' => [
                'tt_content' => [
                    'NEW123456' => [
                        'sys_language_uid' => 0,
                        'header' => 'Test header',
                        'pid' => -1,
                    ],
                ],
            ],
            '_savedok' => '1',
            '_savedokaddrecord' => '1',
            'addRecordAfterSave' => [
                'originalUid' => 'NEW123456',
                'ownerTable' => 'tt_content',
                'ownerField' => 'some_group_field',
                'table' => 'sys_category',
                'pid' => '1',
                'setValue' => 'append',
                'flexFormPath' => '',
            ],
        ];

        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $response = $this->subject->mainAction($request);

        self::assertEquals(302, $response->getStatusCode());

        $decodedLocation = rawurldecode(rawurldecode($response->getHeaderLine('Location')));
        self::assertStringContainsString('returnEditConf=1', $decodedLocation);
        self::assertStringContainsString('columnsOnly[tt_content][0]=header', $decodedLocation);
    }

    #[Test]
    public function documentTitleIsEscapedOnce(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', ['header' => 'Sample text & media'], ['uid' => 1]);

        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => ['tt_content' => [1 => 'edit']]]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        self::assertStringContainsString('<title>Sample text &amp; media · ', $html);
        self::assertStringContainsString('display-name="Sample text &amp; media · ', $html);
    }

    #[Test]
    public function docHeaderDoesNotContainReloadButton(): void
    {
        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => ['tt_content' => [1 => 'edit']]]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        self::assertStringContainsString('name="_savedok"', $html);
        self::assertStringNotContainsString('title="Reload"', $html);
    }

    #[Test]
    public function editWholeRecordButtonLinksToTheDocumentWithoutColumnsOnly(): void
    {
        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams([
                'edit' => ['tt_content' => [1 => 'edit']],
                'columnsOnly' => ['tt_content' => ['header']],
                'q' => 'a b',
                'p' => 'a+b',
            ]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        preg_match('#<a [^>]*href="([^"]*)"[^>]*title="Edit whole record"#', $html, $matches);
        $query = (string)parse_url(htmlspecialchars_decode($matches[1] ?? ''), PHP_URL_QUERY);
        parse_str($query, $parameters);
        self::assertSame(['tt_content' => ['1' => 'edit']], $parameters['edit']);
        self::assertSame('a b', $parameters['q']);
        self::assertSame('a+b', $parameters['p']);
        self::assertStringNotContainsString('columnsOnly', $query);
    }

    #[Test]
    public function recordIdentityOfRecordWithTypeFromRelatedRecordIsRendered(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_file')
            ->insert('sys_file', ['uid' => 1, 'pid' => 0, 'storage' => 0, 'type' => 2, 'identifier' => '/image.png', 'name' => 'image.png']);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')
            ->insert('sys_file_reference', ['uid' => 1, 'pid' => 1, 'uid_local' => 1, 'uid_foreign' => 1, 'tablenames' => 'tt_content', 'fieldname' => 'image']);

        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => ['sys_file_reference' => [1 => 'edit']]]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        self::assertMatchesRegularExpression('#<span class="recordidentity-type">.*File Reference</span>#s', $html);
    }

    public static function changingColumnOfContentElementReloadsFormDataProvider(): \Generator
    {
        yield 'page without content type restrictions' => [1, false];
        yield 'page with a column restricting content types' => [10, true];
    }

    #[DataProvider('changingColumnOfContentElementReloadsFormDataProvider')]
    #[Test]
    public function changingColumnOfContentElementReloadsFormIfColumnsRestrictContentTypes(int $uid, bool $expectReload): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/content_type_restrictions.csv');
        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => ['tt_content' => [$uid => 'edit']]]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        $onChangeNames = $this->getOnChangeNamesOfField($html, 'data[tt_content][' . $uid . '][colPos]');
        self::assertContains('typo3-backend-form-update-value', $onChangeNames);
        self::assertSame($expectReload, in_array('typo3-backend-form-reload', $onChangeNames, true));
    }

    /**
     * @return list<string>
     */
    private function getOnChangeNamesOfField(string $html, string $fieldName): array
    {
        $selectPattern = '/<select\b[^>]*\bname="' . preg_quote($fieldName, '/') . '"[^>]*>/';
        self::assertMatchesRegularExpression($selectPattern, $html);
        preg_match($selectPattern, $html, $selectTag);
        preg_match('/\bid="([^"]+)"/', $selectTag[0], $selectId);
        $onChangeNames = [];
        preg_match_all('#<script\b[^>]*>/\* (.*?) \*/</script>#s', $html, $payloads);
        foreach ($payloads[1] as $payload) {
            foreach (json_decode($payload, true, flags: JSON_THROW_ON_ERROR) as $instruction) {
                foreach ($instruction['payload']['items'] ?? [] as $item) {
                    if (($item['args'][0] ?? null) === '#' . $selectId[1]) {
                        $onChangeNames = [...$onChangeNames, ...array_column($item['args'][1]['onChange'] ?? [], 'name')];
                    }
                }
            }
        }
        return $onChangeNames;
    }

    public static function parametersOfTheBodyDataProvider(): \Generator
    {
        yield 'columnsOnly' => ['columnsOnly', ['pages' => ['title']], []];
        yield 'defVals' => ['defVals', ['pages' => ['title' => 'Default']], []];
        yield 'overrideVals' => ['overrideVals', ['pages' => ['nav_title' => 'Override']], []];
        yield 'returnEditConf' => ['returnEditConf', '1', []];
        yield 'columnsOnly of the body before the query' => ['columnsOnly', ['pages' => ['title']], ['columnsOnly' => ['pages' => ['nav_title']]]];
        yield 'defVals of the body before the query' => ['defVals', ['pages' => ['title' => 'Default']], ['defVals' => ['pages' => ['title' => 'Query']]]];
        yield 'overrideVals of the body before the query' => ['overrideVals', ['pages' => ['nav_title' => 'Override']], ['overrideVals' => ['pages' => ['nav_title' => 'Query']]]];
        yield 'returnEditConf of the body before the query' => ['returnEditConf', '1', ['returnEditConf' => '0']];
    }

    #[DataProvider('parametersOfTheBodyDataProvider')]
    #[Test]
    public function redirectAfterAPostKeepsAParameterOfTheBody(string $parameter, array|string $value, array $queryParams): void
    {
        $query = $this->getQueryOfTheRedirectAfterAPost($queryParams, ['edit' => ['pages' => [1 => 'edit']], $parameter => $value]);

        self::assertSame($value, $query[$parameter] ?? null);
    }

    #[Test]
    public function redirectAfterAPostKeepsNoOtherParameterOfTheBody(): void
    {
        $query = $this->getQueryOfTheRedirectAfterAPost([], ['edit' => ['pages' => [1 => 'edit']], 'noView' => '1', 'unknown' => 'value']);

        self::assertSame(['pages' => [1 => 'edit']], $query['edit'] ?? null);
        self::assertArrayNotHasKey('noView', $query);
        self::assertArrayNotHasKey('unknown', $query);
    }

    public static function newRecordDataProvider(): \Generator
    {
        yield 'content element created after another one' => [
            'tt_content', -1, 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1', 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-2',
        ];
        yield 'content element created on top of the page' => [
            'tt_content', 1, 'https://www.example.com/typo3/module/web/layout?id=1', 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-2',
        ];
        yield 'return URL with a fragment of another module' => [
            'tt_content', 1, 'https://www.example.com/typo3/module/custom?id=1#tab-2', 'https://www.example.com/typo3/module/custom?id=1#tab-2',
        ];
        yield 'record of another table' => [
            'be_groups', 0, 'https://www.example.com/typo3/module/content/records?id=0#t3-table-be_groups', 'https://www.example.com/typo3/module/content/records?id=0#element-be_groups-1',
        ];
    }

    #[DataProvider('newRecordDataProvider')]
    #[Test]
    public function returnUrlPointsToTheNewRecordAfterSaving(string $table, int $target, string $returnUrl, string $expectedReturnUrl): void
    {
        $query = $this->getQueryOfTheRedirectAfterAPost(
            ['edit' => [$table => [$target => 'new']], 'returnUrl' => $returnUrl],
            $this->getDataOfANewRecord($table, $target) + ['_savedok' => '1'],
        );

        self::assertSame($expectedReturnUrl, $query['returnUrl']);
        self::assertSame($target < 0 ? (string)abs($target) : null, $query['adjacentRecord'] ?? null);
    }

    #[DataProvider('newRecordDataProvider')]
    #[Test]
    public function saveAndCloseOfANewRecordRedirectsToThatRecord(string $table, int $target, string $returnUrl, string $expectedReturnUrl): void
    {
        $response = $this->subject->mainAction($this->createPostRequest(
            ['edit' => [$table => [$target => 'new']], 'returnUrl' => $returnUrl],
            $this->getDataOfANewRecord($table, $target) + ['_saveandclosedok' => '1'],
        ));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame($expectedReturnUrl, $response->getHeaderLine('Location'));
    }

    #[Test]
    public function returnUrlPointsToTheDuplicateAfterDuplicating(): void
    {
        $query = $this->getQueryOfTheRedirectAfterAPost(
            ['edit' => ['tt_content' => [1 => 'edit']], 'returnUrl' => 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1'],
            ['data' => ['tt_content' => [1 => ['header' => 'Changed']]], '_duplicatedoc' => '1'],
        );

        self::assertSame(['tt_content' => ['2' => 'edit']], $query['edit']);
        self::assertSame('https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-2', $query['returnUrl']);
        self::assertSame('1', $query['adjacentRecord'] ?? null);
    }

    #[Test]
    public function returnUrlStaysTheSameAfterSavingAnExistingRecord(): void
    {
        $query = $this->getQueryOfTheRedirectAfterAPost(
            ['edit' => ['tt_content' => [1 => 'edit']], 'returnUrl' => 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1', 'adjacentRecord' => '5'],
            ['data' => ['tt_content' => [1 => ['header' => 'Changed']]], '_savedok' => '1'],
        );

        self::assertSame('https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1', $query['returnUrl']);
        self::assertSame('5', $query['adjacentRecord'] ?? null);
    }

    #[Test]
    public function editConfigurationIsAddedToTheQueryOfAReturnUrlWithFragment(): void
    {
        $response = $this->subject->mainAction($this->createPostRequest(
            [
                'edit' => ['tt_content' => [-1 => 'new']],
                'returnUrl' => 'https://www.example.com/typo3/wizard/add?id=1#element-tt_content-1',
                'returnEditConf' => '1',
            ],
            $this->getDataOfANewRecord('tt_content', -1) + ['_saveandclosedok' => '1'],
        ));

        self::assertSame(
            'https://www.example.com/typo3/wizard/add?id=1&returnEditConf=' . rawurlencode('{"tt_content":{"2":"edit"}}') . '#element-tt_content-1',
            $response->getHeaderLine('Location')
        );
    }

    public static function deleteButtonRedirectsToTheAdjacentRecordDataProvider(): \Generator
    {
        yield 'adjacent record given' => ['5', 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-5'];
        yield 'no adjacent record given' => [null, 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1'];
        yield 'invalid adjacent record given' => [['5'], 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1'];
    }

    #[DataProvider('deleteButtonRedirectsToTheAdjacentRecordDataProvider')]
    #[Test]
    public function deleteButtonRedirectsToTheAdjacentRecord(string|array|null $adjacentRecord, string $expectedRedirect): void
    {
        $response = $this->subject->mainAction($this->createGetRequest(array_filter([
            'edit' => ['tt_content' => [1 => 'edit']],
            'returnUrl' => 'https://www.example.com/typo3/module/web/layout?id=1#element-tt_content-1',
            'adjacentRecord' => $adjacentRecord,
        ])));

        self::assertSame(1, preg_match('/href="([^"]*)"[^>]*t3js-editform-delete-record|t3js-editform-delete-record[^>]*href="([^"]*)"/', (string)$response->getBody(), $matches));
        parse_str((string)parse_url(html_entity_decode(end($matches)), PHP_URL_QUERY), $query);
        self::assertSame($expectedRedirect, $query['redirect']);
    }

    public static function deleteButtonUsesSeverityDependingOnSoftDeleteDataProvider(): \Generator
    {
        yield 'table with soft delete' => [true, ContextualFeedbackSeverity::WARNING];
        yield 'table without soft delete' => [false, ContextualFeedbackSeverity::ERROR];
    }

    #[DataProvider('deleteButtonUsesSeverityDependingOnSoftDeleteDataProvider')]
    #[Test]
    public function deleteButtonUsesSeverityDependingOnSoftDelete(bool $softDelete, ContextualFeedbackSeverity $expected): void
    {
        if (!$softDelete) {
            unset($GLOBALS['TCA']['tt_content']['ctrl']['delete']);
            $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);
        }

        $response = $this->subject->mainAction($this->createGetRequest(['edit' => ['tt_content' => [1 => 'edit']]]));

        self::assertSame(1, preg_match('/<a[^>]*t3js-editform-delete-record[^>]*>/', (string)$response->getBody(), $matches));
        self::assertStringContainsString('data-severity="' . $expected->value . '"', $matches[0]);
    }

    private function getDataOfANewRecord(string $table, int $pid): array
    {
        return ['data' => [$table => ['NEW123456' => ['pid' => $pid, $table === 'be_groups' ? 'title' : 'header' => 'New record']]]];
    }

    private function getQueryOfTheRedirectAfterAPost(array $queryParams, array $parsedBody): array
    {
        $response = $this->subject->mainAction($this->createPostRequest($queryParams, $parsedBody));

        self::assertSame(302, $response->getStatusCode());
        parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);
        return $query;
    }

    private function createPostRequest(array $queryParams, array $parsedBody): ServerRequest
    {
        $request = new ServerRequest('https://www.example.com/typo3/record/edit', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $request;
    }

    #[DataProvider('invalidEditParametersDoNotRenderAnEditFormDataProvider')]
    #[Test]
    public function invalidEditParametersDoNotRenderAnEditForm(mixed $editParameter): void
    {
        $request = new ServerRequest('https://www.example.com/', 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams(['edit' => $editParameter]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $response = $this->subject->mainAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Edit form could not be loaded', (string)$response->getBody());
    }

    public static function invalidEditParametersDoNotRenderAnEditFormDataProvider(): \Generator
    {
        yield 'edit is not an array' => ['fail'];
        yield 'table name is an integer' => [[0 => [1 => 'edit']]];
        yield 'command is not an array' => [[0 => 'edit']];
    }

    #[DataProvider('invalidEditParametersDoNotRenderAnEditFormWithColumnsOnlyGivenDataProvider')]
    #[Test]
    public function invalidEditParametersDoNotRenderAnEditFormWithColumnsOnlyGiven(mixed $editParameter, array $columnsOnly): void
    {
        $request = $this->createGetRequest([
            'edit' => $editParameter,
            'columnsOnly' => $columnsOnly,
        ]);

        $response = $this->subject->mainAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Edit form could not be loaded', (string)$response->getBody());
    }

    public static function invalidEditParametersDoNotRenderAnEditFormWithColumnsOnlyGivenDataProvider(): \Generator
    {
        yield 'edit is not an array' => ['fail', ['tt_content' => ['header']]];
        yield 'table name is an integer' => [[0 => [1 => 'edit']], [0 => ['header']]];
    }

    #[Test]
    public function fieldsGivenAsArraysInColumnsOnlyAreSkipped(): void
    {
        $request = $this->createGetRequest([
            'edit' => ['tt_content' => [1 => 'edit']],
            'columnsOnly' => ['tt_content' => [['bodytext'], 'header']],
        ]);

        $html = (string)$this->subject->mainAction($request)->getBody();

        self::assertStringContainsString('name="data[tt_content][1][header]"', $html);
        self::assertStringNotContainsString('name="data[tt_content][1][bodytext]"', $html);
    }

    #[Test]
    public function aControllerThatExtendsAddSlugFieldsToColumnsOnlyChangesTheHiddenFields(): void
    {
        $request = $this->createGetRequest([
            'edit' => ['pages' => [0 => 'new']],
            'columnsOnly' => ['pages' => ['slug']],
        ]);
        $arguments = array_map(
            fn(\ReflectionParameter $parameter): object => $this->get(ltrim((string)$parameter->getType(), '?')),
            new \ReflectionMethod(EditDocumentController::class, '__construct')->getParameters()
        );
        $subject = new EditDocumentControllerWithItsOwnSlugFields(...$arguments);

        $html = (string)$subject->mainAction($request)->getBody();
        $htmlWithoutTheExtension = (string)$this->subject->mainAction($request)->getBody();

        self::assertMatchesRegularExpression('/name="data\[pages\]\[NEW[^\]]+\]\[title\]"/', $html);
        self::assertMatchesRegularExpression('/name="data\[pages\]\[NEW[^\]]+\]\[abstract\]"/', $html);
        self::assertMatchesRegularExpression('/name="data\[pages\]\[NEW[^\]]+\]\[title\]"/', $htmlWithoutTheExtension);
        self::assertDoesNotMatchRegularExpression('/name="data\[pages\]\[NEW[^\]]+\]\[abstract\]"/', $htmlWithoutTheExtension);
    }

    private function createGetRequest(array $queryParams): ServerRequest
    {
        $request = new ServerRequest('https://www.example.com/', 'GET');
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $request;
    }

    private function getParsedBody(array $additionalData = []): array
    {
        return [
            'data' => [
                'tt_content' => [
                    'NEW123456' => array_replace_recursive([
                        'sys_language_uid' => 0,
                        'header' => 'Test header',
                        'pid' => -1,
                    ], $additionalData),
                ],
            ],
            '_savedok' => '1',
        ];
    }

    private function getQueryParamsWithDefaults(array $defaultValues): array
    {
        return [
            'edit' => [
                'tt_content' => [
                    -1 => 'new',
                ],
            ],
            'defVals' => [
                'tt_content' => $defaultValues,
            ],
        ];
    }

    public static function saveNullValuesViaControlDataProvider(): \Generator
    {
        yield 'field "input_null": save value without setting control' => [
            'expectedField' => 'input_null',
            'dataInput' => 'testValue',
            'setControl' => false,
            'controlInput' => 0,
            'expectedValue' => 'testValue',
        ];
        yield 'field "input_null": save value with setting checkbox to keep value' => [
            'expectedField' => 'input_null',
            'dataInput' => 'testValue',
            'setControl' => true,
            'controlInput' => 1,
            'expectedValue' => 'testValue',
        ];
        yield 'field "input_null": save value without setting checkbox' => [
            'expectedField' => 'input_null',
            'dataInput' => 'testValue',
            'setControl' => true,
            'controlInput' => 0,
            'expectedValue' => null,
        ];
        yield 'field "number_null": save value 1 without setting control' => [
            'expectedField' => 'number_null',
            'dataInput' => 1,
            'setControl' => false,
            'controlInput' => 0,
            'expectedValue' => 1,
        ];
        yield 'field "number_null": save value 1 with setting checkbox to keep value' => [
            'expectedField' => 'number_null',
            'dataInput' => 1,
            'setControl' => true,
            'controlInput' => 1,
            'expectedValue' => 1,
        ];
        yield 'field "number_null": save value 1 without setting checkbox' => [
            'expectedField' => 'number_null',
            'dataInput' => 1,
            'setControl' => true,
            'controlInput' => 0,
            'expectedValue' => null,
        ];
        yield 'field "number_null": save value 0 without setting control' => [
            'expectedField' => 'number_null',
            'dataInput' => 0,
            'setControl' => false,
            'controlInput' => 0,
            'expectedValue' => 0,
        ];
        yield 'field "number_null": save value 0 with setting checkbox to keep value' => [
            'expectedField' => 'number_null',
            'dataInput' => 0,
            'setControl' => true,
            'controlInput' => 1,
            'expectedValue' => 0,
        ];
        yield 'field "number_null": save value 0 without setting checkbox' => [
            'expectedField' => 'number_null',
            'dataInput' => 0,
            'setControl' => true,
            'controlInput' => 0,
            'expectedValue' => null,
        ];
        yield 'field "number_null_float": save value 1.23 without setting control' => [
            'expectedField' => 'number_null_float',
            'dataInput' => 1.23,
            'setControl' => false,
            'controlInput' => 0,
            'expectedValue' => '1.23',
        ];
        yield 'field "number_null_float": save value 1.23 with setting checkbox to keep value' => [
            'expectedField' => 'number_null_float',
            'dataInput' => 1.23,
            'setControl' => true,
            'controlInput' => 1,
            'expectedValue' => '1.23',
        ];
        yield 'field "number_null_float": save value 1.23 without setting checkbox' => [
            'expectedField' => 'number_null_float',
            'dataInput' => 1.23,
            'setControl' => true,
            'controlInput' => 0,
            'expectedValue' => null,
        ];
    }

    #[Test]
    #[DataProvider('saveNullValuesViaControlDataProvider')]
    public function saveNullValuesViaControlForNewRecords(string $expectedField, mixed $dataInput, bool $setControl, int $controlInput, mixed $expectedValue): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $queryParams = [
            'edit' => [
                'test_persist_null' => [
                    '0' => 'new',
                ],
            ],
        ];
        $parsedBody = [
            'data' => [
                'test_persist_null' => [
                    'NEW123456' => [
                        'pid' => 0,
                        $expectedField => $dataInput,
                    ],
                ],
            ],
            '_savedok' => '1',
        ];
        if ($setControl) {
            $parsedBody['control']['active']['test_persist_null']['NEW123456'][$expectedField] = $controlInput;
        }
        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $response = $this->subject->mainAction($request);
        $decodedLocation = rawurldecode(rawurldecode($response->getHeaderLine('Location')));
        $query = parse_url($decodedLocation, PHP_URL_QUERY);
        parse_str($query, $queryParams);
        $uid = array_key_first($queryParams['edit']['test_persist_null']);

        $newRecord = BackendUtility::getRecord('test_persist_null', $uid);
        self::assertSame($expectedValue, $newRecord[$expectedField]);
    }

    #[Test]
    #[DataProvider('saveNullValuesViaControlDataProvider')]
    public function saveNullValuesViaControlForExistingRecord(string $expectedField, mixed $dataInput, bool $setControl, int $controlInput, mixed $expectedValue): void
    {
        $request = new ServerRequest('https://www.example.com/', 'POST')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $queryParams = [
            'edit' => [
                'test_persist_null' => [
                    '1' => 'edit',
                ],
            ],
        ];
        $parsedBody = [
            'data' => [
                'test_persist_null' => [
                    '1' => [
                        $expectedField => $dataInput,
                    ],
                ],
            ],
            '_savedok' => '1',
        ];
        if ($setControl) {
            $parsedBody['control']['active']['test_persist_null']['1'][$expectedField] = $controlInput;
        }
        $request = $request
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withParsedBody($parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $this->subject->mainAction($request);

        $record = BackendUtility::getRecord('test_persist_null', 1);
        self::assertSame($expectedValue, $record[$expectedField]);
    }
}
