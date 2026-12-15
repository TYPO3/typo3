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

namespace TYPO3\CMS\Backend\Tests\Functional\Controller\ContentElement;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Controller\ContentElement\ElementInformationController;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ElementInformationControllerTest extends FunctionalTestCase
{
    protected array $additionalFoldersToCreate = [
        '/fileadmin/user_upload',
    ];

    #[Test]
    public function folderOfFileMountRootIsShownWithoutParentFolder(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ElementInformation/FileMountEditor.csv');
        $backendUser = $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $body = $this->renderInformationOfFile('1:/user_upload/');

        self::assertStringContainsString('<th class="col-fieldname">Storage</th>', $body);
        self::assertStringNotContainsString('<th class="col-fieldname">Folder</th>', $body);
    }

    private function renderInformationOfFile(string $combinedIdentifier): string
    {
        $request = (new ServerRequest('https://example.com/typo3/record/info', 'GET'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $this->get(Router::class)->getRoute('show_item'))
            ->withQueryParams(['table' => '_FILE', 'uid' => $combinedIdentifier]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(ElementInformationController::class)->mainAction($request)->getBody();
    }
}
