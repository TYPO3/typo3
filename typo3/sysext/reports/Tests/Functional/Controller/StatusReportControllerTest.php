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

namespace TYPO3\CMS\Reports\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyGenericBackendMessagesEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Serializer\DenyListDeserializer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Controller\StatusReportController;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\CMS\Reports\Report\WarningsForAboutModule;
use TYPO3\CMS\Reports\Service\StatusService;
use TYPO3\CMS\Reports\StatusProviderInterface;
use TYPO3\CMS\Reports\Tests\Functional\Fixtures\StatusProvider\FailingStatusProvider;
use TYPO3\CMS\Reports\Tests\Functional\Fixtures\StatusProvider\NoticeStatusProvider;
use TYPO3\CMS\Reports\Tests\Functional\Fixtures\StatusProvider\OtherStatusProvider;
use TYPO3\CMS\Reports\Tests\Functional\Fixtures\StatusProvider\WarningStatusProvider;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StatusReportControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['reports'];

    private WarningStatusProvider $warningProvider;
    private NoticeStatusProvider $noticeProvider;
    private OtherStatusProvider $otherProvider;
    private FailingStatusProvider $failingProvider;
    private StatusService $statusService;
    private StatusReportController $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../backend/Tests/Functional/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $this->warningProvider = new WarningStatusProvider($this->get(PageRenderer::class));
        $this->noticeProvider = new NoticeStatusProvider();
        $this->otherProvider = new OtherStatusProvider();
        $this->failingProvider = new FailingStatusProvider();
        $statusRegistry = new StatusRegistry([$this->warningProvider, $this->noticeProvider, $this->otherProvider, $this->failingProvider]);
        $this->statusService = new StatusService($statusRegistry, $this->get(Registry::class));
        $this->subject = new StatusReportController(
            $this->get(ModuleTemplateFactory::class),
            $this->statusService,
            $this->get(BackendViewFactory::class),
            $this->get(PageRenderer::class),
        );
    }

    #[Test]
    public function handleRequestRendersOneWrapperPerGroupWithoutRunningProviders(): void
    {
        $body = (string)$this->subject->handleRequest($this->createRequest(['adminCmd' => 'remove_ENABLE_INSTALL_TOOL']))->getBody();

        self::assertSame(1, substr_count($body, 'data-status-provider-group="fixture"'));
        self::assertSame(1, substr_count($body, 'data-status-provider-group="other"'));
        self::assertSame(1, substr_count($body, 'data-status-provider-group="failing"'));
        self::assertSame(3, substr_count($body, 'data-status-provider-admin-cmd="remove_ENABLE_INSTALL_TOOL"'));
        self::assertStringNotContainsString('Fixture warning', $body);
        self::assertStringNotContainsString('Other status', $body);
    }

    #[Test]
    public function providerActionRendersMergedStatusesOfRequestedGroupOnly(): void
    {
        $response = $this->subject->providerAction($this->createRequest(['group' => 'fixture']));
        $data = $this->decodeResponse($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Fixture OK', $data['html']);
        self::assertStringContainsString('Fixture warning', $data['html']);
        self::assertStringContainsString('Fixture notice', $data['html']);
        self::assertStringNotContainsString('Other status', $data['html']);
    }

    #[Test]
    public function providerActionReturnsJavaScriptItemsRegisteredByProviders(): void
    {
        $data = $this->decodeResponse($this->subject->providerAction($this->createRequest(['group' => 'fixture'])));

        $moduleNames = array_map(
            static fn(array $item): ?string => $item['type'] === 'javaScriptModuleInstruction' ? $item['payload']['name'] : null,
            $data['javaScriptItems']
        );
        self::assertContains('@typo3/backend/notification.js', $moduleNames);
    }

    #[Test]
    public function providerActionReturnsNotFoundForUnknownGroup(): void
    {
        self::assertSame(404, $this->subject->providerAction($this->createRequest(['group' => 'unknown']))->getStatusCode());
        self::assertSame(404, $this->subject->providerAction($this->createRequest([]))->getStatusCode());
    }

    #[Test]
    public function providerActionStoresHighestSeverityOfAllGroups(): void
    {
        self::assertNull($this->statusService->getStoredHighestSeverity());

        $this->subject->providerAction($this->createRequest(['group' => 'other']));
        self::assertSame(ContextualFeedbackSeverity::OK->value, $this->statusService->getStoredHighestSeverity());

        $this->subject->providerAction($this->createRequest(['group' => 'fixture']));
        self::assertSame(ContextualFeedbackSeverity::WARNING->value, $this->statusService->getStoredHighestSeverity());

        // The lower severity of a later group does not replace the warning
        $this->subject->providerAction($this->createRequest(['group' => 'other']));
        self::assertSame(ContextualFeedbackSeverity::WARNING->value, $this->statusService->getStoredHighestSeverity());
    }

    #[Test]
    public function providerActionKeepsSeverityStoredByParallelRequest(): void
    {
        $parallelRequest = function (): void {
            $this->createSubjectForNewRequest([$this->failingProvider])->providerAction($this->createRequest(['group' => 'failing']));
        };
        // The second provider of the group runs after the registry has been loaded by the first one
        $slowProvider = new class ($parallelRequest) implements StatusProviderInterface {
            public function __construct(private readonly \Closure $parallelRequest) {}

            public function getStatus(): array
            {
                ($this->parallelRequest)();
                return [];
            }

            public function getLabel(): string
            {
                return 'fixture';
            }
        };
        $providers = [$this->noticeProvider, $slowProvider, $this->failingProvider];
        $this->createSubjectForNewRequest($providers)->providerAction($this->createRequest(['group' => 'fixture']));

        self::assertSame(ContextualFeedbackSeverity::ERROR->value, $this->createStatusServiceForNewRequest($providers)->getStoredHighestSeverity());
    }

    #[Test]
    public function providerActionKeepsSeverityStoredBySchedulerTask(): void
    {
        $providers = [$this->otherProvider, $this->failingProvider];
        $this->createStatusServiceForNewRequest($providers)->getDetailedSystemStatus();
        $this->createSubjectForNewRequest($providers)->providerAction($this->createRequest(['group' => 'other']));

        self::assertSame(ContextualFeedbackSeverity::ERROR->value, $this->createStatusServiceForNewRequest($providers)->getStoredHighestSeverity());
    }

    #[Test]
    public function storedSeverityIsShownAsGenericBackendMessage(): void
    {
        $context = new Context();
        $context->setAspect('backend.user', new UserAspect($GLOBALS['BE_USER']));
        $subject = new WarningsForAboutModule($this->statusService, $context);

        $event = new ModifyGenericBackendMessagesEvent();
        $subject($event);
        self::assertSame([], $event->getMessages());

        $this->subject->providerAction($this->createRequest(['group' => 'failing']));
        $subject($event);
        self::assertCount(1, $event->getMessages());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $event->getMessages()[0]->getSeverity());
    }

    #[Test]
    public function providerActionRendersAndStoresErrorStatusForFailingProvider(): void
    {
        $response = $this->subject->providerAction($this->createRequest(['group' => 'failing']));
        $data = $this->decodeResponse($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-severity="' . ContextualFeedbackSeverity::ERROR->getCssClass() . '"', $data['html']);
        self::assertStringContainsString('Fixture &lt;failure&gt;', $data['html']);
        self::assertSame(ContextualFeedbackSeverity::ERROR->value, $this->statusService->getStoredHighestSeverity());
    }

    /**
     * @param StatusProviderInterface[] $providers
     */
    private function createStatusServiceForNewRequest(array $providers): StatusService
    {
        // The registry caches its entries for the duration of a request
        return new StatusService(
            new StatusRegistry($providers),
            new Registry($this->get(ConnectionPool::class), $this->get(DenyListDeserializer::class))
        );
    }

    /**
     * @param StatusProviderInterface[] $providers
     */
    private function createSubjectForNewRequest(array $providers): StatusReportController
    {
        return new StatusReportController(
            $this->get(ModuleTemplateFactory::class),
            $this->createStatusServiceForNewRequest($providers),
            $this->get(BackendViewFactory::class),
            $this->get(PageRenderer::class),
        );
    }

    /**
     * @return array{html: string, javaScriptItems: list<array{type: string, payload: array}>}
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function createRequest(array $queryParams): ServerRequestInterface
    {
        $request = new ServerRequest('https://example.com/typo3/module/system/reports/status')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/system/reports/status', ['packageName' => 'typo3/cms-reports']))
            ->withQueryParams($queryParams);
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
