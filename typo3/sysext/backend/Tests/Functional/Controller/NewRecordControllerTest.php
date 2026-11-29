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
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Controller\Event\ModifyNewRecordCreationLinksEvent;
use TYPO3\CMS\Backend\Controller\NewRecordController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NewRecordControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_translation_domain',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function modifyNewRecordCreationLinksEventIsDispatched(): void
    {
        $eventReference = null;
        $capturedGroupedLinks = null;
        $capturedPageId = null;

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-new-record-event-listener',
            static function (ModifyNewRecordCreationLinksEvent $event) use (&$eventReference, &$capturedGroupedLinks, &$capturedPageId) {
                $eventReference = $event;
                $capturedGroupedLinks = $event->groupedCreationLinks;
                $capturedPageId = $event->pageId;

                // Modify the links to test event functionality
                $event->groupedCreationLinks['test_group'] = [
                    'title' => 'Test Group',
                    'icon' => '<span>test-icon</span>',
                    'items' => [
                        'test_table' => [
                            'url' => '/test/url',
                            'icon' => '<span>test-table-icon</span>',
                            'label' => 'Test Table',
                        ],
                    ],
                ];
            }
        );

        $eventListener = $container->get(ListenerProvider::class);
        $eventListener->addListener(ModifyNewRecordCreationLinksEvent::class, 'test-new-record-event-listener');

        $request = $this->createRequest('/record/new', ['id' => 1]);
        $controller = $this->get(NewRecordController::class);

        $response = $controller->mainAction($request);
        $content = (string)$response->getBody();

        // Verify event was dispatched
        self::assertInstanceOf(ModifyNewRecordCreationLinksEvent::class, $eventReference);
        self::assertArrayNotHasKey('test_group', $capturedGroupedLinks);
        self::assertArrayHasKey('test_group', $eventReference->groupedCreationLinks);
        self::assertEquals(1, $capturedPageId);

        // Verify event modification worked
        self::assertStringContainsString('Test Group', $content);
        self::assertStringContainsString('Test Table', $content);
    }

    #[Test]
    #[IgnoreDeprecations] // This is triggered by GeneralUtility::sanitizeLocalUrl() on resolving the returnUrl
    public function eventReceivesCorrectRequest(): void
    {
        $capturedRequest = null;

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-request-capture-listener',
            static function (ModifyNewRecordCreationLinksEvent $event) use (&$capturedRequest) {
                $capturedRequest = $event->request;
            }
        );

        $eventListener = $container->get(ListenerProvider::class);
        $eventListener->addListener(ModifyNewRecordCreationLinksEvent::class, 'test-request-capture-listener');

        $request = $this->createRequest('/record/new', ['id' => 1, 'returnUrl' => 'test-return']);
        $controller = $this->get(NewRecordController::class);

        $controller->mainAction($request);

        // Verify request object is passed correctly
        self::assertInstanceOf(ServerRequest::class, $capturedRequest);
        self::assertEquals(1, $capturedRequest->getQueryParams()['id']);
        self::assertEquals('test-return', $capturedRequest->getQueryParams()['returnUrl']);
    }

    #[Test]
    public function controllerHandlesRecordTypesWithSubSchemas(): void
    {
        $request = $this->createRequest('/record/new', ['id' => 1]);
        $controller = $this->get(NewRecordController::class);

        $response = $controller->mainAction($request);
        $content = (string)$response->getBody();

        self::assertEquals(200, $response->getStatusCode());
        self::assertStringContainsString('list-group mt-2', $content);
        self::assertStringContainsString('Selection of single files', $content);
    }

    #[Test]
    public function controllerRendersSelectionWhenSingleAllowedTableHasSubSchemas(): void
    {
        // Limit creation to sys_file_collection, which supports sub-types. The single-item
        // fast-redirect path must not dereference a missing 'url' key on items that carry
        // a 'types' sub-array, but fall through to render the selection wizard.
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->update(
            'pages',
            ['TSconfig' => 'mod.web_list.allowedNewTables = sys_file_collection'],
            ['uid' => 1]
        );

        $request = $this->createRequest('/record/new', ['id' => 1]);
        $controller = $this->get(NewRecordController::class);

        $response = $controller->mainAction($request);
        $content = (string)$response->getBody();

        self::assertEquals(200, $response->getStatusCode());
        self::assertStringContainsString('Selection of single files', $content);
    }

    #[Test]
    public function controllerRespectsTSConfigDeniedTables(): void
    {
        // Set up page TSconfig to deny specific tables
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->update(
            'pages',
            ['TSconfig' => 'mod.web_list.deniedNewTables = sys_file_collection'],
            ['uid' => 1]
        );

        $request = $this->createRequest('/record/new', ['id' => 1]);
        $controller = $this->get(NewRecordController::class);

        $response = $controller->mainAction($request);
        $content = (string)$response->getBody();

        self::assertEquals(200, $response->getStatusCode());
        self::assertStringNotContainsString('Files from a selected folder', $content);
    }

    #[Test]
    public function translationDomainDeterminesRecordGroupPackage(): void
    {
        $groupedLinks = [];

        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set(
            'test-new-record-group-listener',
            static function (ModifyNewRecordCreationLinksEvent $event) use (&$groupedLinks): void {
                $groupedLinks = $event->groupedCreationLinks;
            }
        );
        $container->get(ListenerProvider::class)->addListener(
            ModifyNewRecordCreationLinksEvent::class,
            'test-new-record-group-listener'
        );

        $controller = $this->get(NewRecordController::class);
        $controller->mainAction($this->createRequest('/record/new', ['id' => 1]));

        self::assertArrayHasKey('testtranslationdomain', $groupedLinks);
        self::assertSame(
            'A test extension for translation domain mapping',
            $groupedLinks['testtranslationdomain']['title']
        );
        self::assertSame('TYPO3 CMS Backend', $groupedLinks['backend']['title']);
        self::assertNotSame($groupedLinks['testtranslationdomain']['icon'], $groupedLinks['backend']['icon']);
    }

    public static function pagesHiddenFromDisplayAreNotOfferedDataProvider(): iterable
    {
        yield 'admin on hidden page' => [1, '3', false];
        yield 'admin below hidden page' => [1, '2', true];
        yield 'admin without hidden pages' => [1, '', true];
        yield 'editor on hidden page' => [2, '3', false];
        yield 'editor below hidden page' => [2, '2', false];
        yield 'editor below hidden page above the webmount' => [2, '1', true];
        yield 'editor without hidden pages' => [2, '', true];
    }

    #[DataProvider('pagesHiddenFromDisplayAreNotOfferedDataProvider')]
    #[Test]
    public function pagesHiddenFromDisplayAreNotOffered(int $backendUserId, string $hiddenPageIds, bool $isOffered): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/NewRecordController/editor.csv');
        $this->getConnectionPool()->getConnectionForTable('be_users')->update(
            'be_users',
            ['TSconfig' => 'options.hideRecords.pages = ' . $hiddenPageIds],
            ['uid' => $backendUserId]
        );
        $backendUser = $this->setUpBackendUser($backendUserId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $content = (string)$this->get(NewRecordController::class)->mainAction($this->createRequest('/record/new', ['id' => 3]))->getBody();

        self::assertSame($isOffered, str_contains($content, 'Dummy 1-2-3'));
    }

    private function createRequest(string $path, array $queryParams = []): ServerRequest
    {
        $normalizedParams = new NormalizedParams([], [], '', '');

        $request = new ServerRequest('http://localhost' . $path, 'GET')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $normalizedParams)
            ->withAttribute('route', new Route($path, ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams($queryParams)
            ->withAttribute('site', new NullSite());
        return $request->withAttribute('pageContext', $this->get(PageContextFactory::class)->createFromRequest($request, (int)($queryParams['id'] ?? 0), $GLOBALS['BE_USER']));
    }
}
