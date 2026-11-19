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
use TYPO3\CMS\Backend\Template\Components\Buttons\InputButton;
use TYPO3\CMS\Core\Imaging\Icon;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class InputButtonTest extends UnitTestCase
{
    /**
     * Try to validate an empty button
     */
    #[Test]
    public function isButtonValidBlankCallExpectFalse(): void
    {
        $button = new InputButton();
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the Icon
     */
    #[Test]
    public function isButtonValidOmittedIconExpectFalse(): void
    {
        $button = new InputButton();
        $button->setName('husel')->setValue('1')->setTitle('huhu');
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the title
     */
    #[Test]
    public function isButtonValidOmittedTitleExpectFalse(): void
    {
        $button = new InputButton();
        $icon = new Icon();
        $button->setName('husel')->setValue('1')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the name
     */
    #[Test]
    public function isButtonValidOmittedNameExpectFalse(): void
    {
        $button = new InputButton();
        $icon = new Icon();
        $button->setTitle('husel')->setValue('1')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Omit the Value
     */
    #[Test]
    public function isButtonValidOmittedValueExpectFalse(): void
    {
        $button = new InputButton();
        $icon = new Icon();
        $button->setTitle('husel')->setName('husel')->setIcon($icon);
        $isValid = $button->isValid();
        self::assertFalse($isValid);
    }

    /**
     * Set a 100% valid button
     */
    #[Test]
    public function isButtonValidAllValuesSetExpectTrue(): void
    {
        $button = new InputButton();
        $icon = new Icon();
        $button->setTitle('husel')->setName('husel')->setIcon($icon)->setValue('1');
        $isValid = $button->isValid();
        self::assertTrue($isValid);
    }

    #[Test]
    public function getLabelFallsBackToTitle(): void
    {
        $button = new InputButton();
        $button->setTitle('Save and close the record');
        self::assertSame('Save and close the record', $button->getLabel());
        $button->setLabel('Save');
        self::assertSame('Save', $button->getLabel());
    }

    #[Test]
    public function renderShowsTitleAsLabelTextIfNoLabelIsSet(): void
    {
        $button = new InputButton();
        $button->setTitle('Save and close the record')->setName('save')->setValue('1')->setShowLabelText(true);
        $html = $button->render();
        self::assertStringContainsString('title="Save and close the record"', $html);
        self::assertStringEndsWith('> Save and close the record</button>', $html);
    }

    #[Test]
    public function renderShowsLabelAsLabelTextAndKeepsTitle(): void
    {
        $button = new InputButton();
        $button->setTitle('Save and close the record')->setLabel('Save')->setName('save')->setValue('1')->setShowLabelText(true);
        $html = $button->render();
        self::assertStringContainsString('title="Save and close the record"', $html);
        self::assertStringEndsWith('> Save</button>', $html);
    }

    #[Test]
    public function renderDoesNotShowLabelIfLabelTextIsDisabled(): void
    {
        $button = new InputButton();
        $button->setTitle('Save and close the record')->setLabel('Save')->setName('save')->setValue('1');
        $html = $button->render();
        self::assertStringContainsString('title="Save and close the record"', $html);
        self::assertStringEndsWith('></button>', $html);
    }
}
