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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Context\PageContextFactory;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Tstemplate\Controller\ActiveTypoScriptController;
use TYPO3\CMS\Tstemplate\Controller\ConstantEditorController;
use TYPO3\CMS\Tstemplate\Controller\InfoModifyController;
use TYPO3\CMS\Tstemplate\Controller\TemplateAnalyzerController;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class InactiveTemplateRecordTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['tstemplate'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/sys_template.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    public static function modulesDataProvider(): array
    {
        return [
            'Edit TypoScript Record' => ['web_typoscript_infomodify', InfoModifyController::class, 'handleRequest', 'not used in the frontend'],
            'Constant Editor' => ['web_typoscript_constanteditor', ConstantEditorController::class, 'handleRequest', 'not taken into account'],
            'Active TypoScript' => ['typoscript_active', ActiveTypoScriptController::class, 'indexAction', 'not taken into account'],
            'Included TypoScript' => ['web_typoscript_analyzer', TemplateAnalyzerController::class, 'indexAction', 'not taken into account'],
        ];
    }

    public static function inactiveRecordsDataProvider(): \Generator
    {
        $records = [
            'hidden' => [2, 'Hidden record [disabled]', 'The selected TypoScript record is disabled'],
            'scheduled' => [3, 'Scheduled record [not active yet]', 'The selected TypoScript record is not active yet'],
            'expired' => [4, 'Expired record [expired]', 'The selected TypoScript record has expired'],
        ];
        foreach (self::modulesDataProvider() as $moduleLabel => [$moduleIdentifier, $controller, $action, $message]) {
            foreach ($records as $recordLabel => [$templateUid, $optionLabel, $title]) {
                yield $moduleLabel . ', ' . $recordLabel => [$moduleIdentifier, $controller, $action, $templateUid, $optionLabel, $title, $message];
            }
        }
    }

    #[DataProvider('inactiveRecordsDataProvider')]
    #[Test]
    public function inactiveSelectedTemplateRecordIsIndicated(string $moduleIdentifier, string $controller, string $action, int $templateUid, string $optionLabel, string $title, string $message): void
    {
        $content = $this->renderModule($moduleIdentifier, $controller, $action, $templateUid);

        self::assertStringContainsString($optionLabel, $content);
        self::assertStringContainsString($title, $content);
        self::assertStringContainsString($message, $content);
    }

    #[DataProvider('modulesDataProvider')]
    #[Test]
    public function activeSelectedTemplateRecordIsNotIndicatedAsInactive(string $moduleIdentifier, string $controller, string $action, string $message): void
    {
        $content = $this->renderModule($moduleIdentifier, $controller, $action, 1);

        self::assertStringContainsString('Hidden record [disabled]', $content);
        self::assertStringNotContainsString('The selected TypoScript record', $content);
        self::assertStringNotContainsString($message, $content);
    }

    public static function modulesLinkingToTheClosestTemplateRecordDataProvider(): array
    {
        return [
            'Edit TypoScript Record' => ['web_typoscript_infomodify', InfoModifyController::class],
            'Constant Editor' => ['web_typoscript_constanteditor', ConstantEditorController::class],
        ];
    }

    #[DataProvider('modulesLinkingToTheClosestTemplateRecordDataProvider')]
    #[Test]
    public function pageWithoutTemplateRecordLinksToTheClosestPageWithTemplateRecord(string $moduleIdentifier, string $controller): void
    {
        $content = $this->renderModule($moduleIdentifier, $controller, 'handleRequest', 0, 3);

        self::assertMatchesRegularExpression('/located on page (\'|&#039;)Root(\'|&#039;) \(uid 1\)/', $content);
        self::assertStringContainsString('id=1', $content);
    }

    private function renderModule(string $moduleIdentifier, string $controller, string $action, int $templateUid, int $pageId = 1): string
    {
        $module = $this->get(ModuleProvider::class)->getModule($moduleIdentifier, $GLOBALS['BE_USER']);
        $request = new ServerRequest('https://example.com/typo3' . $module->getPath(), 'POST')
            ->withQueryParams(['id' => $pageId])
            ->withParsedBody(['selectedTemplate' => $templateUid])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route($module->getPath(), [
                'packageName' => 'typo3/cms-tstemplate',
                '_identifier' => $moduleIdentifier,
            ]))
            ->withAttribute('module', $module)
            ->withAttribute('moduleData', new ModuleData($moduleIdentifier, $module->getDefaultModuleData()))
            ->withAttribute('site', new NullSite());
        $request = $request->withAttribute('pageContext', $this->get(PageContextFactory::class)->createFromRequest($request, $pageId, $GLOBALS['BE_USER']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        return (string)$this->get($controller)->$action($request)->getBody();
    }
}
