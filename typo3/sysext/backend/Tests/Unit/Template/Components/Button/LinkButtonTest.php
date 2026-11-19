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

namespace TYPO3\CMS\Backend\Tests\Unit\Template\Components\Button;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Core\Imaging\Icon;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class LinkButtonTest extends UnitTestCase
{
    /**
     * Try validating an empty button
     */
    #[Test]
    public function isButtonValidBlankCallExpectFalse(): void
    {
        $button = new LinkButton();
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the Icon
     */
    #[Test]
    public function isButtonValidOmittedIconExpectFalse(): void
    {
        $button = new LinkButton();
        $button->setHref('#')->setTitle('huhu');
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the title
     */
    #[Test]
    public function isButtonValidOmittedTitleExpectFalse(): void
    {
        $button = new LinkButton();
        $icon = new Icon();
        $button->setHref('husel')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit Href
     */
    #[Test]
    public function isButtonValidOmittedHrefExpectFalse(): void
    {
        $button = new LinkButton();
        $icon = new Icon();
        $button->setTitle('husel')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Send a valid button
     */
    #[Test]
    public function isButtonValidAllValuesSetExpectTrue(): void
    {
        $button = new LinkButton();
        $icon = new Icon();
        $button->setTitle('husel')->setHref('husel')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertTrue($isValid);
    }

    #[Test]
    public function getLabelFallsBackToTitle(): void
    {
        $button = new LinkButton();
        $button->setTitle('Edit page properties');
        self::assertSame('Edit page properties', $button->getLabel());
        $button->setLabel('Edit');
        self::assertSame('Edit', $button->getLabel());
    }

    #[Test]
    public function renderShowsTitleAsLabelTextIfNoLabelIsSet(): void
    {
        $button = new LinkButton();
        $button->setTitle('Edit page properties')->setHref('/edit')->setShowLabelText(true);
        $html = $button->render();
        self::assertStringContainsString('title="Edit page properties"', $html);
        self::assertStringEndsWith('> Edit page properties</a>', $html);
    }

    #[Test]
    public function renderShowsLabelAsLabelTextAndKeepsTitle(): void
    {
        $button = new LinkButton();
        $button->setTitle('Edit page properties')->setLabel('Edit')->setHref('/edit')->setShowLabelText(true);
        $html = $button->render();
        self::assertStringContainsString('title="Edit page properties"', $html);
        self::assertStringEndsWith('> Edit</a>', $html);
    }

    #[Test]
    public function renderDoesNotShowLabelIfLabelTextIsDisabled(): void
    {
        $button = new LinkButton();
        $button->setTitle('Edit page properties')->setLabel('Edit')->setHref('/edit');
        $html = $button->render();
        self::assertStringContainsString('title="Edit page properties"', $html);
        self::assertStringEndsWith('></a>', $html);
    }
}
