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

namespace TYPO3\CMS\Core\Tests\Functional\Error\PageErrorHandler\Fixtures;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Frontend\Controller\ErrorController;

final readonly class PageContentErrorHandlerUserFuncs
{
    /**
     * A USER_INT method referenced in PageWithPropagatedNotFoundResponse.typoscript,
     * mimicking an uncached plugin that answers with the 404 page.
     */
    #[AsAllowedCallable]
    public function propagateNotFoundResponse($_, $__, ServerRequestInterface $request): string
    {
        throw new PropagateResponseException(
            GeneralUtility::makeInstance(ErrorController::class)->pageNotFoundAction($request, 'Content unavailable'),
            1756468231
        );
    }

    /**
     * Mimics an Extbase action passing its own $this->request to the ErrorController.
     */
    #[AsAllowedCallable]
    public function propagateNotFoundResponseFromExtbasePlugin($_, $__, ServerRequestInterface $request): string
    {
        $extbaseRequest = new Request(
            $request->withAttribute('extbase', (new ExtbaseRequestParameters())->setPluginName('Failing'))
        );
        throw new PropagateResponseException(
            GeneralUtility::makeInstance(ErrorController::class)->pageNotFoundAction($extbaseRequest, 'Content unavailable'),
            1790588114
        );
    }

    /**
     * Mimics a plugin or middleware answering the page with a redirect.
     */
    #[AsAllowedCallable]
    public function redirect($_, array $conf): string
    {
        throw new PropagateResponseException(new RedirectResponse($conf['location'], 307), 1793367517);
    }

    #[AsAllowedCallable]
    public function renderRequestType($_, $__, ServerRequestInterface $request): string
    {
        return $request instanceof RequestInterface || $request->getAttribute('extbase') !== null
            ? 'renderedWithExtbaseRequest'
            : 'renderedWithPlainRequest';
    }
}
