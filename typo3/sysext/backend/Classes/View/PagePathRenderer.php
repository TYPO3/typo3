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

namespace TYPO3\CMS\Backend\View;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Domain\Page;
use TYPO3\CMS\Core\Domain\PagePath;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Renders the path of a page as text or HTML, for example "/Home/About us/", the way
 * the backend shows the location of a page or record in the page tree.
 *
 * Templates use the <be:pagePath> ViewHelper instead.
 *
 * @internal
 */
#[Autoconfigure(public: true)]
readonly class PagePathRenderer
{
    /**
     * Returns the path as plain text, which has to be escaped for HTML output.
     *
     * @param int $titleLimit Maximum number of characters of each page title, 0 for no limit
     */
    public function renderText(PagePath $path, int $titleLimit = 0): string
    {
        $output = '/';
        foreach ($path as $page) {
            $output .= $this->renderTitle($page, $titleLimit) . '/';
        }
        return $output;
    }

    /**
     * Returns the path as HTML, the page titles and the separator escaped.
     *
     * @param int $titleLimit Maximum number of characters of each page title, 0 for no limit
     */
    public function renderHtml(PagePath $path, int $titleLimit = 0, string $separator = '/'): string
    {
        $separator = htmlspecialchars($separator);
        $output = $separator;
        foreach ($path as $page) {
            $output .= htmlspecialchars($this->renderTitle($page, $titleLimit)) . $separator;
        }
        return $output;
    }

    private function renderTitle(Page $page, int $titleLimit): string
    {
        $title = strip_tags((string)($page->getRawRecord()->get('title') ?? ''));
        return $titleLimit > 0 ? GeneralUtility::fixed_lgd_cs($title, $titleLimit) : $title;
    }
}
