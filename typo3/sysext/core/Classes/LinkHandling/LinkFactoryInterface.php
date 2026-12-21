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

namespace TYPO3\CMS\Core\LinkHandling;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\LinkHandling\Exception\UnableToLinkException;

/**
 * Creates links from typolink configuration in the context of a request.
 *
 * EXT:frontend provides the default implementation. Other frontends, such as
 * a headless frontend, can provide their own implementation to create custom links.
 */
interface LinkFactoryInterface
{
    /**
     * @param array $linkConfiguration typolink configuration, e.g. ['parameter' => 't3://page?uid=13']
     * @throws UnableToLinkException
     */
    public function createLink(string $linkText, array $linkConfiguration, ServerRequestInterface $request): LinkResultInterface;

    /**
     * @param array $linkConfiguration typolink configuration, e.g. ['parameter' => 't3://page?uid=13']
     * @return string the URL, or an empty string if no link could be created
     */
    public function createUrl(array $linkConfiguration, ServerRequestInterface $request): string;
}
