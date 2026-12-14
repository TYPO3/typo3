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

namespace TYPO3\CMS\Frontend\Tests\Functional\SiteHandling\Fixtures;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\Internal\ArrayValueInstruction;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Test case for frontend requests having site handling configured
 */
class LinkHandlingController
{
    protected ?ContentObjectRenderer $cObj = null;

    /**
     * This is called from UserContentObject via ContentObjectRenderer->callUserFunction().
     */
    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    #[AsAllowedCallable]
    public function mainAction(mixed $_, array $__, ServerRequestInterface $request): string
    {
        if (!$request instanceof InternalRequest) {
            throw new \RuntimeException(
                'LinkHandlingController test fixture must receive a testing framework InternalRequest',
                1664968186
            );
        }
        $instruction = $request->getInstruction(LinkHandlingController::class);
        if (!$instruction instanceof ArrayValueInstruction) {
            return '';
        }
        $configuration = $instruction->getArray();
        if (isset($configuration['links'])) {
            $links = [];
            foreach ($configuration['links'] as $targetPageId => $link) {
                $links[$targetPageId] = $this->cObj->cObjGet($link);
            }
            return json_encode($links, JSON_THROW_ON_ERROR);
        }
        return $this->cObj->cObjGet($configuration);
    }

    /**
     * @param array|null $configuration
     */
    #[AsAllowedCallable]
    public function dumpPageArgumentsAction(?string $content, ?array $configuration = null): string
    {
        /** @var ServerRequestInterface $request */
        $request = $GLOBALS['TYPO3_REQUEST'];
        /** @var PageArguments $pageArguments */
        $pageArguments = $request->getAttribute('routing');
        /** @var SiteLanguage $language */
        $language = $request->getAttribute('language');
        $flags = 0;
        if ($configuration['userFunc.']['prettyPrint'] ?? true) {
            $flags += JSON_PRETTY_PRINT;
        }
        return json_encode([
            'pageId' => $pageArguments->getPageId(),
            'pageType' => $pageArguments->getPageType(),
            'languageId' => $language->getLanguageId(),
            'staticArguments' => $pageArguments->getStaticArguments(),
            'routeArguments' => $pageArguments->getRouteArguments(),
            'dynamicArguments' => $pageArguments->getDynamicArguments(),
            'queryArguments' => $pageArguments->getQueryArguments(),
            'requestQueryParams' => $request->getQueryParams(),
        ], $flags);
    }
}
