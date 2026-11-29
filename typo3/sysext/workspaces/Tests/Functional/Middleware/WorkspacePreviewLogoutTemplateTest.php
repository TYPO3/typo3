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

namespace TYPO3\CMS\Workspaces\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WorkspacePreviewLogoutTemplateTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en-US'],
    ];

    /**
     * The percent-encoded file name is read as conversion specifiers if a
     * message is formatted a second time after the file name is inserted.
     */
    private const TEMPLATE_FILE = 'typo3temp/logout-%E3%81%8A.html';

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $configurationToUseInTestInstance = [
        'FE' => [
            'workspacePreviewLogoutTemplate' => self::TEMPLATE_FILE,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/WorkspacePreview.csv');
        $this->writeSiteConfiguration(
            'test',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
    }

    #[Test]
    public function logoutTemplateReceivesPercentEncodedUrl(): void
    {
        file_put_contents($this->instancePath . '/' . self::TEMPLATE_FILE, '<a href="%1$s">Go back</a>');

        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com/%E3%81%8A%E5%AE%A2/?ADMCMD_prev=LOGOUT')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('<a href="https://acme.com/%E3%81%8A%E5%AE%A2/">Go back</a>', (string)$response->getBody());
    }

    #[Test]
    public function missingLogoutTemplateIsNamedInErrorMessage(): void
    {
        @unlink($this->instancePath . '/' . self::TEMPLATE_FILE);

        $response = $this->executeFrontendSubRequest(
            new InternalRequest('https://acme.com/%E3%81%8A%E5%AE%A2/?ADMCMD_prev=LOGOUT')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(
            'Template File &quot;' . $this->instancePath . '/' . self::TEMPLATE_FILE . '&quot;',
            (string)$response->getBody()
        );
    }
}
