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
use TYPO3\CMS\Backend\Controller\SiteSettingsController;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class SiteSettingsControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/core/Tests/Functional/Fixtures/Extensions/test_site_settings',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->get(SiteWriter::class)->write('settings-site', [
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'dependencies' => ['typo3tests/site-settings-placeholders'],
        ]);
    }

    #[Test]
    public function saveActionShowsReasonWhenIntroducingPlaceholderIsDenied(): void
    {
        $response = $this->get(SiteSettingsController::class)->saveAction(
            $this->createSaveRequest(['placeholder.string' => '%env(SITE_SETTINGS_PLACEHOLDER_TEST)%'])
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('/module/site/configuration/editSettings', $response->getHeaderLine('Location'));
        $flashMessages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();
        self::assertCount(1, $flashMessages);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $flashMessages[0]->getSeverity());
        self::assertSame(
            'Unable to save site settings for site \'settings-site\'. Introducing placeholder %env(SITE_SETTINGS_PLACEHOLDER_TEST)% for placeholder.string is not allowed',
            $flashMessages[0]->getMessage()
        );
    }

    #[Test]
    public function saveActionDoesNotWriteUnchangedSettings(): void
    {
        $response = $this->get(SiteSettingsController::class)->saveAction($this->createSaveRequest([]));

        self::assertSame(302, $response->getStatusCode());
        self::assertFileDoesNotExist($this->instancePath . '/typo3conf/sites/settings-site/settings.yaml');
        $flashMessages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();
        self::assertCount(1, $flashMessages);
        self::assertSame(ContextualFeedbackSeverity::INFO, $flashMessages[0]->getSeverity());
        self::assertSame('No changes detected. Your settings are already up to date.', $flashMessages[0]->getMessage());
    }

    #[Test]
    public function saveActionWritesChangedSettings(): void
    {
        $this->get(SiteSettingsController::class)->saveAction($this->createSaveRequest(['placeholder.string' => 'changed']));

        self::assertStringContainsString('changed', file_get_contents($this->instancePath . '/typo3conf/sites/settings-site/settings.yaml'));
        $flashMessages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();
        self::assertCount(1, $flashMessages);
        self::assertSame(ContextualFeedbackSeverity::OK, $flashMessages[0]->getSeverity());
    }

    private function createSaveRequest(array $settings): ServerRequest
    {
        $request = (new ServerRequest('https://example.com/typo3/', 'POST'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'example.com', 'HTTPS' => 'on']))
            ->withQueryParams(['site' => 'settings-site']);
        $formToken = $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('site_configuration', 'saveSettings');
        return $request->withParsedBody([
            'formToken' => $formToken,
            'CMD' => 'save',
            'settings' => $settings,
        ]);
    }
}
