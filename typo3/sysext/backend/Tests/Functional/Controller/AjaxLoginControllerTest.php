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
use TYPO3\CMS\Backend\Controller\AjaxLoginController;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AjaxLoginControllerTest extends FunctionalTestCase
{
    #[Test]
    public function isTimedOutActionReportsRemainingSessionLifetime(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['sessionTimeout'] = 1000;
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->setUpBackendUser(1);
        $request = (new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $response = $this->get(AjaxLoginController::class)->isTimedOutAction($request);
        $login = json_decode((string)$response->getBody(), true)['login'];

        self::assertFalse($login['timed_out']);
        self::assertFalse($login['will_time_out']);
        self::assertEqualsWithDelta(1000, $login['expires_in'], 5);
    }
}
