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

namespace TYPO3\CMS\Backend\Tests\Functional\ViewHelpers;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Domain\PageAncestryResolver;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;

final class PagePathViewHelperTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/PagePathViewHelper/pages.csv');
    }

    #[Test]
    public function pagePathIsRenderedEscaped(): void
    {
        self::assertSame('/Root/News &amp; more/Archive of the year/', $this->render('<be:pagePath path="{path}" />'));
    }

    #[Test]
    public function titlesOfPagePathAreLimited(): void
    {
        self::assertSame('/Root/News &amp; .../Archive.../', $this->render('<be:pagePath path="{path}" titleLimit="7" />'));
    }

    #[Test]
    public function pagePathIsRenderedWithEscapedSeparator(): void
    {
        self::assertSame(' &gt; Root &gt; News &amp; more &gt; Archive of the year &gt; ', $this->render('<be:pagePath path="{path}" separator=" > " />'));
    }

    private function render(string $template): string
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getViewHelperResolver()->addNamespace('be', 'TYPO3\\CMS\\Backend\\ViewHelpers');
        $context->getTemplatePaths()->setTemplateSource($template);
        $context->getVariableProvider()->add('path', $this->get(PageAncestryResolver::class)->resolvePath(3, 0));
        return new TemplateView($context)->render();
    }
}
