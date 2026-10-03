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

namespace TYPO3\CMS\Scheduler\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\RouteResult;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\GenericButton;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ReplaceAddNewButtonToFormEngineTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['scheduler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
    }

    #[Test]
    public function newButtonOfSchedulerTaskFormIsReplacedByWizardButton(): void
    {
        $route = new Route('/record/edit', ['_identifier' => 'record_edit']);
        $request = new ServerRequest('https://example.com/typo3/record/edit')
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $route)
            ->withAttribute('routing', new RouteResult($route))
            ->withQueryParams(['edit' => ['tx_scheduler_task' => [1 => 'edit']]]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $newButton = new LinkButton()
            ->setIdentifier('new')
            ->setHref('#new')
            ->setTitle('New')
            ->setIcon($this->get(IconFactory::class)->getIcon('actions-plus', IconSize::SMALL));
        $buttonBar = $this->get(ButtonBar::class);
        $buttonBar->addButton($newButton, ButtonBar::BUTTON_POSITION_LEFT, 4);

        $button = $buttonBar->getButtons($request)[ButtonBar::BUTTON_POSITION_LEFT][4][0];

        self::assertInstanceOf(GenericButton::class, $button);
        self::assertSame('typo3-scheduler-new-task-wizard-button', $button->getTag());
    }
}
