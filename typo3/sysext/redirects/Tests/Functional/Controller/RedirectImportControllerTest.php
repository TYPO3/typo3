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

namespace TYPO3\CMS\Redirects\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Redirects\Controller\RedirectImportController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders the module for real, so a broken template or a missing label fails the build
 * instead of only showing up in the backend.
 */
final class RedirectImportControllerTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    protected array $coreExtensionsToLoad = ['redirects'];

    private RedirectImportController $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Import/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $this->writeSiteConfiguration(
            'website-local',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', 'https://example.com/')]
        );

        $this->subject = $this->get(RedirectImportController::class);
    }

    private function request(string $method, array $parsedBody = []): ServerRequestInterface
    {
        $request = new ServerRequest('https://example.com/typo3/module/link-management/redirects-import', $method)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-redirects']))
            ->withAttribute('moduleData', new ModuleData('redirects_import', []))
            ->withParsedBody($parsedBody === [] ? null : $parsedBody);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }

    #[Test]
    public function formIsRendered(): void
    {
        $response = $this->subject->handleRequest($this->request('GET'));
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('name="rawInput"', $body);
        self::assertStringContainsString('name="sourceHost"', $body);
        self::assertStringContainsString('name="targetStatusCode"', $body);
        self::assertStringContainsString('name="redirectType"', $body);
    }

    #[Test]
    public function previewShowsTheResolvedPage(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
            'targetStatusCode' => '301',
        ]));
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('t3://page?uid=4&amp;_language=0', $body);
        self::assertStringContainsString('Ready to import', $body);
        self::assertStringContainsString('Import redirects', $body);
    }

    #[Test]
    public function previewWithoutASingleImportableLineOffersNoImport(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old;https://example.com/there-is-no-such-page',
            'sourceHost' => 'example.com',
        ]));
        $body = (string)$response->getBody();

        self::assertStringContainsString('Nothing to import', $body);
        self::assertStringNotContainsString('Import redirects', $body);
        // A target on one of our own domains that does not resolve is an error, never an
        // external target - showing it as external would hide a broken line.
        self::assertStringContainsString('Target cannot be resolved', $body);
        self::assertStringNotContainsString('External target', $body);
    }

    #[Test]
    public function targetOfAForeignDomainIsShownAsExternal(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/campaign;https://other-domain.example/landingpage',
            'sourceHost' => 'example.com',
        ]));

        self::assertStringContainsString('External target', (string)$response->getBody());
    }

    #[Test]
    public function goingBackFromThePreviewKeepsTheInput(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
            'back' => '1',
        ]));
        $body = (string)$response->getBody();

        self::assertStringContainsString('name="rawInput"', $body);
        self::assertStringContainsString('/old-shoes;https://example.com/products/shoes', $body);
    }

    #[Test]
    public function goingBackFromThePreviewKeepsTheSelectedOptions(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
            'targetStatusCode' => '301',
            'redirectType' => 'short_url',
            'back' => '1',
        ]));
        $body = (string)$response->getBody();

        self::assertMatchesRegularExpression('#<option value="example\.com"\s+selected="selected">#', $body);
        self::assertMatchesRegularExpression('#<option value="301"\s+selected="selected">#', $body);
        self::assertMatchesRegularExpression('#<option value="short_url"\s+selected="selected">#', $body);
        self::assertSame(3, substr_count($body, 'selected="selected"'));
    }

    #[Test]
    public function formPreselectsTheDefaultStatusCode(): void
    {
        $body = (string)$this->subject->handleRequest($this->request('GET'))->getBody();

        self::assertMatchesRegularExpression('#<option value="307"\s+selected="selected">#', $body);
    }

    #[Test]
    public function redirectTypesAreShownWithTheirLabels(): void
    {
        $body = (string)$this->subject->handleRequest($this->request('GET'))->getBody();

        self::assertMatchesRegularExpression('#<option value="qrcode"[^>]*>QR Code</option>#', $body);
        self::assertMatchesRegularExpression('#<option value="short_url"[^>]*>Short URL</option>#', $body);
    }

    #[Test]
    public function formHintsAtSplittingLargeImports(): void
    {
        $body = (string)$this->subject->handleRequest($this->request('GET'))->getBody();

        self::assertStringContainsString('split the list into several imports', $body);
    }

    #[Test]
    public function importOfMoreThanAThousandLinesWritesEveryLine(): void
    {
        $rawInput = implode("\n", array_map(
            static fn(int $i): string => '/old-' . $i . ';https://example.com/products/shoes',
            range(1, 1001)
        ));

        $this->subject->importAction($this->request('POST', ['rawInput' => $rawInput]));

        self::assertSame(
            1001,
            $this->getConnectionPool()->getConnectionForTable('sys_redirect')->count('uid', 'sys_redirect', [])
        );
    }

    #[Test]
    public function emptyInputIsReported(): void
    {
        $response = $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '   ',
        ]));

        self::assertStringContainsString('the list is empty', (string)$response->getBody());
    }

    #[Test]
    public function importWritesEveryImportableLineAndRendersTheResult(): void
    {
        $response = $this->subject->importAction($this->request('POST', [
            'rawInput' => implode("\n", [
                '/old-shoes;https://example.com/products/shoes',
                '/broken;https://example.com/there-is-no-such-page',
                '/old-contact;https://example.com/contact',
            ]),
            'sourceHost' => 'example.com',
            'targetStatusCode' => '301',
        ]));
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Imported', $body);
        self::assertStringContainsString('Target cannot be resolved', $body);

        $rows = $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select(['*'], 'sys_redirect', [], [], ['source_path' => 'ASC'])
            ->fetchAllAssociative();

        // The unresolvable line is reported, the other two are written.
        self::assertCount(2, $rows);
        self::assertSame('/old-contact', $rows[0]['source_path']);
        self::assertSame('/old-shoes', $rows[1]['source_path']);
        self::assertSame(301, (int)$rows[0]['target_statuscode']);
    }

    /**
     * The preview is the dry run of this module - reaching it must never write anything.
     */
    #[Test]
    public function previewWritesNothing(): void
    {
        $this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
        ]));

        self::assertSame(
            0,
            (int)$this->getConnectionPool()->getConnectionForTable('sys_redirect')->count('uid', 'sys_redirect', [])
        );
    }

    #[Test]
    public function editorWithoutPermissionForStatusCodeIsNotOfferedAnyStatusCode(): void
    {
        $this->setUpEditor('sys_redirect:respect_query_parameters');

        $body = (string)$this->subject->handleRequest($this->request('GET'))->getBody();

        self::assertStringContainsString('The default status code is used', $body);
        self::assertStringNotContainsString('name="targetStatusCode"', $body);
        self::assertStringNotContainsString('<option value="307"', $body);
        self::assertStringNotContainsString('<option value="301"', $body);
    }

    #[Test]
    public function editorWithoutPermissionForQueryParametersCannotImportSourceWithQuery(): void
    {
        $this->setUpEditor('sys_redirect:target_statuscode');
        $parsedBody = [
            'rawInput' => "/old-shoes;https://example.com/products/shoes\n/old-page?id=5;https://example.com/contact",
            'sourceHost' => 'example.com',
            'targetStatusCode' => '301',
        ];

        $preview = (string)$this->subject->handleRequest($this->request('POST', $parsedBody))->getBody();
        $this->subject->importAction($this->request('POST', $parsedBody));

        self::assertSame(1, substr_count($preview, 'Ready to import'));
        self::assertSame(1, substr_count($preview, 'Not allowed for your user'));
        self::assertStringContainsString('A source with query parameters needs the field &quot;Respect GET Parameters&quot;', $preview);
        self::assertSame([['source_path' => '/old-shoes', 'target_statuscode' => 301]], $this->getRedirects('source_path', 'target_statuscode'));
    }

    #[Test]
    public function editorWithFieldPermissionsCanImportStatusCodeAndSourceWithQuery(): void
    {
        $this->setUpEditor('sys_redirect:target_statuscode,sys_redirect:respect_query_parameters');

        $this->subject->importAction($this->request('POST', [
            'rawInput' => '/old-page?id=5;https://example.com/contact',
            'sourceHost' => 'example.com',
            'targetStatusCode' => '301',
        ]));

        self::assertSame(
            [['source_path' => '/old-page?id=5', 'target_statuscode' => 301, 'respect_query_parameters' => 1]],
            $this->getRedirects('source_path', 'target_statuscode', 'respect_query_parameters')
        );
    }

    public static function defaultsOfRespectQueryParametersDataProvider(): \Generator
    {
        $enabled = 'TCAdefaults.sys_redirect.respect_query_parameters = 1';
        $disabled = 'TCAdefaults.sys_redirect.respect_query_parameters = 0';
        $enabledForType = 'TCAdefaults.sys_redirect.respect_query_parameters.types.default = 1';

        yield 'enabled in user TSconfig' => [$enabled, '', '/old-page?id=5', 1];
        yield 'enabled in page TSconfig of the storage page' => ['', $enabled, '/old-page?id=5', 1];
        yield 'enabled for the redirect type' => ['', $enabledForType, '/old-page?id=5', 1];
        yield 'page TSconfig wins over user TSconfig' => [$enabled, $disabled, '/old-shoes', 0];
    }

    #[Test]
    #[DataProvider('defaultsOfRespectQueryParametersDataProvider')]
    public function editorWithoutPermissionForQueryParametersCanImportSourcesMatchingTheDefault(
        string $userTsConfig,
        string $pageTsConfig,
        string $expectedSourcePath,
        int $expectedRespectQueryParameters
    ): void {
        $this->setUpEditor('sys_redirect:target_statuscode', $userTsConfig, $pageTsConfig);
        $parsedBody = [
            'rawInput' => "/old-shoes;https://example.com/products/shoes\n/old-page?id=5;https://example.org/contact",
            'sourceHost' => 'example.com',
        ];

        $preview = (string)$this->subject->handleRequest($this->request('POST', $parsedBody))->getBody();
        $this->subject->importAction($this->request('POST', $parsedBody));

        self::assertSame(1, substr_count($preview, 'Ready to import'));
        self::assertSame(1, substr_count($preview, 'Not allowed for your user'));
        self::assertSame(
            [['source_path' => $expectedSourcePath, 'respect_query_parameters' => $expectedRespectQueryParameters]],
            $this->getRedirects('source_path', 'respect_query_parameters')
        );
    }

    #[Test]
    public function editorIsToldThatSourceWithoutQueryNeverMatchesWithTheDefault(): void
    {
        $this->setUpEditor('', 'TCAdefaults.sys_redirect.respect_query_parameters = 1');

        $preview = (string)$this->subject->handleRequest($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
        ]))->getBody();

        self::assertStringContainsString('A source without query parameters never matches', $preview);
        self::assertStringContainsString('Nothing to import', $preview);
    }

    #[Test]
    public function defaultOfRespectQueryParametersIsIgnoredForEditorWithPermission(): void
    {
        $this->setUpEditor('sys_redirect:respect_query_parameters', 'TCAdefaults.sys_redirect.respect_query_parameters = 1');

        $this->subject->importAction($this->request('POST', [
            'rawInput' => '/old-shoes;https://example.com/products/shoes',
            'sourceHost' => 'example.com',
        ]));

        self::assertSame(
            [['source_path' => '/old-shoes', 'respect_query_parameters' => 0]],
            $this->getRedirects('source_path', 'respect_query_parameters')
        );
    }

    private function setUpEditor(string $nonExcludeFields, string $userTsConfig = '', string $pageTsConfig = ''): void
    {
        $connectionPool = $this->getConnectionPool();
        $connectionPool->getConnectionForTable('pages')->update('pages', ['perms_everybody' => Permission::ALL], ['deleted' => 0]);
        $connectionPool->getConnectionForTable('pages')->update('pages', ['TSconfig' => $pageTsConfig], ['uid' => 1]);
        $connectionPool->getConnectionForTable('be_groups')->insert('be_groups', [
            'uid' => 1,
            'title' => 'Redirect editors',
            'tables_modify' => 'sys_redirect',
            'non_exclude_fields' => $nonExcludeFields,
        ]);
        $connectionPool->getConnectionForTable('be_users')->update('be_users', ['usergroup' => '1', 'db_mountpoints' => '1', 'TSconfig' => $userTsConfig], ['uid' => 2]);
        $this->setUpBackendUser(2);
    }

    private function getRedirects(string ...$fields): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('sys_redirect')
            ->select($fields, 'sys_redirect', [], [], ['source_path' => 'ASC'])
            ->fetchAllAssociative();
    }
}
