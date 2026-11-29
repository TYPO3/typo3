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

namespace TYPO3\CMS\Tstemplate\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Tstemplate\Controller\ActiveTypoScriptController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ActiveTypoScriptSiteRecordTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const array LANGUAGE_PRESETS = [
        'EN' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF8'],
    ];

    private const string SITE_RECORD_UID = '-1';

    protected array $coreExtensionsToLoad = ['tstemplate'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ActiveTypoScriptSiteRecord.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, 'https://example.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        GeneralUtility::writeFile(Environment::getConfigPath() . '/sites/main/setup.typoscript', "lib.fromSite = TEXT\nlib.fromSite.value = foo\n");
    }

    #[Test]
    public function editViewOfSiteTypoScriptDoesNotOfferToUpdateValues(): void
    {
        $content = $this->renderEditAction();

        self::assertStringContainsString('The TypoScript of the site cannot be edited here', $content);
        self::assertStringContainsString('create an extension TypoScript record in &quot;Edit TypoScript Record&quot;', $content);
        self::assertStringNotContainsString('name="updateValue"', $content);
        self::assertStringNotContainsString('name="addChild"', $content);
        self::assertStringNotContainsString('name="clear"', $content);
    }

    #[Test]
    public function editViewOfTypoScriptRecordOffersToUpdateValues(): void
    {
        $content = $this->renderEditAction('1');

        self::assertStringNotContainsString('The TypoScript of the site cannot be edited here', $content);
        self::assertStringContainsString('name="updateValue"', $content);
    }

    private function renderEditAction(string $selectedTemplate = self::SITE_RECORD_UID): string
    {
        $module = $this->get(ModuleProvider::class)->getModule('typoscript_active', $GLOBALS['BE_USER']);
        $moduleData = new ModuleData('typoscript_active', $module->getDefaultModuleData());
        $controller = $this->get(ActiveTypoScriptController::class);

        $indexResponse = $controller->indexAction($this->createRequest($module, $moduleData, ['id' => 1])->withParsedBody(['selectedTemplate' => $selectedTemplate]));
        preg_match('/nodeIdentifier=([a-f0-9]+)/', (string)$indexResponse->getBody(), $matches);
        self::assertNotEmpty($matches, 'No editable node found in the active TypoScript');

        $editRequest = $this->createRequest($module, $moduleData, ['id' => 1, 'type' => 'setup', 'nodeIdentifier' => $matches[1]]);
        return (string)$controller->editAction($editRequest)->getBody();
    }

    private function createRequest(ModuleInterface $module, ModuleData $moduleData, array $queryParams): ServerRequest
    {
        $request = new ServerRequest('https://example.com/typo3' . $module->getPath(), 'GET')
            ->withQueryParams($queryParams)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route($module->getPath(), [
                'packageName' => 'typo3/cms-tstemplate',
                '_identifier' => 'typoscript_active',
            ]))
            ->withAttribute('module', $module)
            ->withAttribute('moduleData', $moduleData)
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByRootPageId(1));
        $request = $request->withAttribute('pageContext', $this->get(PageContextFactory::class)->createFromRequest($request, (int)$queryParams['id'], $GLOBALS['BE_USER']));
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
