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

namespace TYPO3\CMS\Backend\ViewHelpers;

use TYPO3\CMS\Backend\View\PagePathRenderer;
use TYPO3\CMS\Core\Domain\PagePath;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * ViewHelper to render the path of a page, for example "/Home/About us/".
 *
 * ```
 *   <be:pagePath path="{pagePath}" titleLimit="20" separator=" / " />
 * ```
 *
 * @see https://docs.typo3.org/permalink/t3viewhelper:typo3-backend-pagepath
 */
final class PagePathViewHelper extends AbstractViewHelper
{
    /**
     * As this ViewHelper renders HTML, the output must not be escaped.
     *
     * @var bool
     */
    protected $escapeOutput = false;

    public function __construct(
        private readonly PagePathRenderer $pagePathRenderer,
    ) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('path', PagePath::class, 'The path of the page', true);
        $this->registerArgument('titleLimit', 'int', 'Maximum number of characters of each page title, 0 for no limit', false, 0);
        $this->registerArgument('separator', 'string', 'The separator between the page titles', false, '/');
    }

    public function render(): string
    {
        return $this->pagePathRenderer->renderHtml($this->arguments['path'], (int)$this->arguments['titleLimit'], (string)$this->arguments['separator']);
    }
}
