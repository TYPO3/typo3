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
use TYPO3\CMS\Backend\Controller\ContextualRecordEditController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ContextualRecordEditControllerTest extends FunctionalTestCase
{
    private ContextualRecordEditController $subject;

    private NormalizedParams $normalizedParams;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $this->subject = $this->get(ContextualRecordEditController::class);
        $this->normalizedParams = new NormalizedParams([], [], '', '');
    }

    #[Test]
    public function fieldsGivenAsArraysInColumnsOnlyAreSkipped(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $request = new ServerRequest('https://www.example.com/', 'GET');
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', $this->normalizedParams)
            ->withAttribute('route', new Route('path', ['packageName' => 'typo3/cms-backend']))
            ->withQueryParams([
                'edit' => ['pages' => [1 => 'edit']],
                'columnsOnly' => ['pages' => [['abstract'], 'slug']],
            ]);
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->subject->mainAction($request)->getBody();

        self::assertStringContainsString('name="data[pages][1][slug]"', $html);
        self::assertStringContainsString('name="data[pages][1][title]"', $html);
        self::assertStringNotContainsString('name="data[pages][1][abstract]"', $html);
    }
}
