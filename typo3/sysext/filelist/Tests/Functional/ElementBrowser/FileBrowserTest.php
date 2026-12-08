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

namespace TYPO3\CMS\Filelist\Tests\Functional\ElementBrowser;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\ElementBrowserController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FileBrowserTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['filelist'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function rememberedFolderOfNonExistingStorageIsIgnored(): void
    {
        $GLOBALS['BE_USER']->pushModuleData('browse_links.php', ['expandFolder' => '4711:/']);
        $request = (new ServerRequest('https://www.example.com/typo3/wizard/record/browse'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''))
            ->withAttribute('route', new Route('/wizard/record/browse', ['_identifier' => 'wizard_element_browser']))
            ->withQueryParams(['mode' => 'file']);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $content = (string)$this->get(ElementBrowserController::class)->mainAction($request)->getBody();

        self::assertStringContainsString('active-folder=""', $content);
    }
}
