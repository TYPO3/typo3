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

namespace TYPO3\CMS\Frontend\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PreviewSimulatorTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
            ]
        );
    }

    public static function userGroupSimulationDataProvider(): array
    {
        return [
            'backend user without frontend user' => ['1', 0, PHP_INT_MAX, true],
            'frontend user without the simulated group' => ['1', 2, PHP_INT_MAX, true],
            'frontend user with the simulated group' => ['1', 1, 1, false],
            'frontend user with the simulated group as subgroup' => ['1', 3, 3, false],
            'frontend user with only one of the simulated groups' => ['1,2', 1, PHP_INT_MAX, true],
            'frontend user with all simulated groups' => ['1,2', 4, 4, false],
        ];
    }

    #[DataProvider('userGroupSimulationDataProvider')]
    #[Test]
    public function userGroupIsSimulatedOnlyIfFrontendUserIsNotMemberOfAllGroups(string $simulatedUserGroups, int $frontendUserId, int $expectedUserId, bool $expectedPreview): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorCases.csv');
        $context = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0);
        if ($frontendUserId > 0) {
            $context = $context->withFrontendUserId($frontendUserId);
        }

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('https://acme.com/protected'))->withQueryParameter('ADMCMD_simUser', $simulatedUserGroups),
            $context
        );
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('user=' . $expectedUserId . ';preview=' . ($expectedPreview ? '1' : '') . ';', $body);
        self::assertSame($expectedPreview, str_contains($body, 'id="typo3-preview-info"'));
    }

    public static function simulationGrantsAccessToRootlineDataProvider(): array
    {
        return [
            'simulated group grants access to group restricted page extending to subpages' => [
                '/restricted/subpage',
                ['ADMCMD_simUser' => '1'],
            ],
            'simulated time grants access to scheduled page extending to subpages' => [
                '/scheduled/subpage',
                ['ADMCMD_simTime' => '2000000060'],
            ],
            'simulated group and time show page if parent page needs a group and grandparent page starts in the future' => [
                '/scheduled/restricted/subpage',
                ['ADMCMD_simUser' => '1', 'ADMCMD_simTime' => '2000000060'],
            ],
            'simulated groups show page if parent and grandparent page need different groups' => [
                '/restricted/restricted-two/subpage',
                ['ADMCMD_simUser' => '1,2'],
            ],
        ];
    }

    #[DataProvider('simulationGrantsAccessToRootlineDataProvider')]
    #[Test]
    public function hiddenPagesAreNotIncludedIfSimulationGrantsAccessToRootline(string $path, array $queryParameters): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorCases.csv');
        $request = new InternalRequest('https://acme.com' . $path);
        foreach ($queryParameters as $name => $value) {
            $request = $request->withQueryParameter($name, $value);
        }

        $response = $this->executeFrontendSubRequest(
            $request,
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0)
        );
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('preview=1;hiddenPages=;', $body);
    }

    #[Test]
    public function loggedInFrontendUserSeesPageHiddenAtLoginIfHideAtLoginIsSimulated(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorCases.csv');
        $request = new InternalRequest('https://acme.com/hide-at-login');
        $context = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0)->withFrontendUserId(1);

        $response = $this->executeFrontendSubRequest($request, $context);
        $responseWithSimulation = $this->executeFrontendSubRequest($request->withQueryParameter('ADMCMD_simUser', '-1'), $context);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(200, $responseWithSimulation->getStatusCode());
    }

    public static function restrictedPageIsOnlyShownWithPreviewLinkOfBackendDataProvider(): array
    {
        return [
            'page needs a group' => [
                'pageId' => 2,
                'frontendUserId' => 0,
            ],
            'page allows two groups' => [
                'pageId' => 19,
                'frontendUserId' => 0,
            ],
            'page is shown at any login' => [
                'pageId' => 17,
                'frontendUserId' => 0,
            ],
            'page is hidden at login' => [
                'pageId' => 11,
                'frontendUserId' => 1,
            ],
            'page starts in the future' => [
                'pageId' => 5,
                'frontendUserId' => 0,
            ],
            'page has expired' => [
                'pageId' => 13,
                'frontendUserId' => 0,
            ],
            'parent page needs a group' => [
                'pageId' => 4,
                'frontendUserId' => 0,
            ],
            'parent page is shown at any login' => [
                'pageId' => 18,
                'frontendUserId' => 0,
            ],
            'parent page is hidden at login' => [
                'pageId' => 12,
                'frontendUserId' => 1,
            ],
            'parent page starts in the future' => [
                'pageId' => 6,
                'frontendUserId' => 0,
            ],
            'parent page has expired' => [
                'pageId' => 14,
                'frontendUserId' => 0,
            ],
            'parent and grandparent page need different groups' => [
                'pageId' => 10,
                'frontendUserId' => 0,
            ],
            'parent page needs a group, grandparent page starts in the future' => [
                'pageId' => 8,
                'frontendUserId' => 0,
            ],
            'grandparent page expired earlier than parent page' => [
                'pageId' => 16,
                'frontendUserId' => 0,
            ],
            'page and parent page need different groups' => [
                'pageId' => 20,
                'frontendUserId' => 0,
            ],
            'parent page extends no restriction, grandparent page needs a group' => [
                'pageId' => 22,
                'frontendUserId' => 0,
            ],
            'parent page needs a group, but does not extend it to subpages, grandparent page needs another group' => [
                'pageId' => 23,
                'frontendUserId' => 0,
            ],
            'parent, grandparent and great-grandparent page restrict' => [
                'pageId' => 25,
                'frontendUserId' => 0,
            ],
        ];
    }

    #[DataProvider('restrictedPageIsOnlyShownWithPreviewLinkOfBackendDataProvider')]
    #[Test]
    public function restrictedPageIsOnlyShownWithPreviewLinkOfBackend(int $pageId, int $frontendUserId): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorCases.csv');
        $this->setUpBackendUser(1);
        $previewUri = PreviewUriBuilder::create($pageId)->buildUri();
        $context = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0);
        if ($frontendUserId > 0) {
            $context = $context->withFrontendUserId($frontendUserId);
        }

        $responseWithoutSimulation = $this->executeFrontendSubRequest(new InternalRequest((string)$previewUri->withQuery('')), $context);
        $response = $this->executeFrontendSubRequest(new InternalRequest((string)$previewUri), $context);

        self::assertNotSame(200, $responseWithoutSimulation->getStatusCode());
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('page=' . $pageId . ';', (string)$response->getBody());
    }

    public static function subpageOfGroupRestrictedPageExtendingToSubpagesDataProvider(): array
    {
        return [
            'subpage of page which is not protected itself' => ['/protected/intermediate-one/page-a'],
            'subpage below a nearer page extending to subpages without restriction' => ['/protected/intermediate-two/page-b'],
        ];
    }

    #[Test]
    #[DataProvider('subpageOfGroupRestrictedPageExtendingToSubpagesDataProvider')]
    public function previewIsNotShownForSubpageOfGroupRestrictedPageIfFrontendUserHasAccess(string $path): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationSysTemplate.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationBeUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationExtendToSubpagesCases.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationFeGroupsFeUsers.csv');
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com' . $path),
            (new InternalRequestContext())->withFrontendUserId(1)->withBackendUserId(2)->withWorkspaceId(0)
        );
        self::assertEquals(200, $response->getStatusCode());
        self::assertStringNotContainsString('typo3-preview-info', (string)$response->getBody());
    }

    public static function subpageOfHiddenPageExtendingToSubpagesDataProvider(): array
    {
        return [
            'hidden page is nearest page extending to subpages' => ['/hidden/intermediate/page-c'],
            'hidden page is shadowed by nearer page extending to subpages' => ['/shadowed/intermediate/page-e'],
        ];
    }

    #[Test]
    #[DataProvider('subpageOfHiddenPageExtendingToSubpagesDataProvider')]
    public function previewIsShownForSubpageOfHiddenPageExtendingToSubpages(string $path): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationSysTemplate.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationBeUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorRootlineCases.csv');
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com' . $path),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0)
        );
        self::assertEquals(200, $response->getStatusCode());
        self::assertStringContainsString('typo3-preview-info', (string)$response->getBody());
    }

    #[Test]
    public function previewIsNotShownForSubpageOfPageExtendingToSubpagesWithPassedStarttime(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationSysTemplate.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/typoScriptFrontendInitializationBeUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/previewSimulatorRootlineCases.csv');
        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com/started/intermediate/page-d'),
            (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(0)
        );
        self::assertEquals(200, $response->getStatusCode());
        self::assertStringNotContainsString('typo3-preview-info', (string)$response->getBody());
    }
}
