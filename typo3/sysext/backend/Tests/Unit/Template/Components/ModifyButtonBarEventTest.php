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

namespace TYPO3\CMS\Backend\Tests\Unit\Template\Components;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\FullyRenderedButton;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ModifyButtonBarEventTest extends UnitTestCase
{
    private function createButton(string $html, string $identifier = ''): FullyRenderedButton
    {
        return new FullyRenderedButton()->setHtmlSource($html)->setIdentifier($identifier);
    }

    private function createEvent(): ModifyButtonBarEvent
    {
        $buttons = [
            ButtonBar::BUTTON_POSITION_LEFT => [
                1 => [$this->createButton('Close', 'close')],
                2 => [$this->createButton('Save', 'save'), $this->createButton('Unnamed')],
            ],
            ButtonBar::BUTTON_POSITION_RIGHT => [
                1 => [$this->createButton('Shortcut', 'shortcut')],
            ],
        ];
        $buttonBar = new ButtonBar(new class implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                return $event;
            }
        });
        return new ModifyButtonBarEvent($buttons, $buttonBar, new ServerRequest());
    }

    #[Test]
    public function hasButtonFindsButtonByIdentifier(): void
    {
        $event = $this->createEvent();
        self::assertTrue($event->hasButton('save'));
        self::assertTrue($event->hasButton('shortcut'));
        self::assertFalse($event->hasButton('delete'));
        self::assertFalse($event->hasButton(''));
    }

    #[Test]
    public function getButtonReturnsButtonByIdentifier(): void
    {
        $event = $this->createEvent();
        self::assertEquals($this->createButton('Shortcut', 'shortcut'), $event->getButton('shortcut'));
        self::assertNull($event->getButton('delete'));
    }

    #[Test]
    public function removeButtonRemovesAllMatchingButtons(): void
    {
        $event = $this->createEvent();
        $event->removeButton('close');
        $event->removeButton('delete');

        self::assertFalse($event->hasButton('close'));
        self::assertCount(2, $event->getButtons()[ButtonBar::BUTTON_POSITION_LEFT][2]);
    }

    #[Test]
    public function replaceButtonReplacesInPlaceAndKeepsIdentifier(): void
    {
        $event = $this->createEvent();
        $event->replaceButton('save', $this->createButton('Save and close'));

        $group = $event->getButtons()[ButtonBar::BUTTON_POSITION_LEFT][2];
        self::assertEquals($this->createButton('Save and close', 'save'), $group[0]);
        self::assertEquals($this->createButton('Unnamed'), $group[1]);
    }

    #[Test]
    public function replaceButtonThrowsExceptionForUnknownIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1793737300);
        $this->createEvent()->replaceButton('delete', $this->createButton('Delete'));
    }

    #[Test]
    public function replaceButtonThrowsExceptionForInvalidButton(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1793737301);
        $this->createEvent()->replaceButton('save', new LinkButton());
    }
}
