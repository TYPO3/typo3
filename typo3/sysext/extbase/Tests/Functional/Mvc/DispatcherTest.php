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

namespace TYPO3\CMS\Extbase\Tests\Functional\Mvc;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Mvc\Dispatcher;
use TYPO3\CMS\Extbase\Mvc\Exception\InvalidControllerNameException;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Tests\BlogExample\Controller\BlogController;

final class DispatcherTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3/sysext/extbase/Tests/Functional/Fixtures/Extensions/blog_example',
    ];

    #[Test]
    public function forwardToControllerUnknownToPluginThrowsInvalidControllerNameException(): void
    {
        // Given: a request to a plugin which only knows the controller "Blog"
        $extbaseRequestParameters = new ExtbaseRequestParameters();
        $extbaseRequestParameters->setPluginName('Blogs');
        $extbaseRequestParameters->setControllerExtensionName('BlogExample');
        $extbaseRequestParameters->setControllerAliasToClassNameMapping(['Blog' => BlogController::class]);
        $extbaseRequestParameters->setControllerName('Blog');
        $extbaseRequestParameters->setControllerActionName('testForwardToUnconfiguredController');
        $serverRequest = new ServerRequest()
            ->withAttribute('extbase', $extbaseRequestParameters)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->get(ConfigurationManagerInterface::class)->setRequest($serverRequest);
        $request = new Request($serverRequest);

        // Then: the unknown controller is reported
        $this->expectException(InvalidControllerNameException::class);
        $this->expectExceptionCode(1798016818);
        $this->expectExceptionMessage('Cannot forward to controller "BlogPostEditing": it is not configured for plugin "BlogExample_Blogs". Add it to ExtensionUtility::configurePlugin() to forward to it.');

        // When: the action forwards to another controller
        $this->get(Dispatcher::class)->dispatch($request);
    }
}
