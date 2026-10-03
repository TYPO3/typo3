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

namespace TYPO3\CMS\Backend\Template\Components;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface;
use TYPO3\CMS\Backend\Template\Components\Buttons\IdentifiableButtonInterface;

/**
 * PSR-14 event that allows listeners to modify the buttons in the backend module
 * document header button bar. This event is dispatched after all buttons have been
 * added to the button bar, but before they are rendered.
 *
 * Use cases:
 * - Add custom buttons to existing modules
 * - Remove or hide buttons based on conditions
 * - Modify button properties (labels, icons, etc.)
 * - Reorder buttons
 *
 * Example event listener:
 *
 * ```
 * use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
 * use TYPO3\CMS\Backend\Template\Components\ButtonBar;
 * use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
 * use TYPO3\CMS\Core\Attribute\AsEventListener;
 *
 * final class MyButtonBarListener
 * {
 *     public function __construct(
 *         protected readonly ComponentFactory $componentFactory,
 *     ) {}
 *
 *     #[AsEventListener]
 *     public function __invoke(ModifyButtonBarEvent $event): void
 *     {
 *         $myButton = $this->componentFactory->createLinkButton()
 *             ->setHref('/my-action')
 *             ->setTitle('My Action')
 *             ->setIcon($iconFactory->getIcon('actions-heart'));
 *
 *         if ($event->getRequest()->getAttribute('route')?->getOption('_identifier') !== 'record_edit') {
 *             return;
 *         }
 *         if ($event->hasButton('duplicate')) {
 *             $event->replaceButton('duplicate', $myButton);
 *         }
 *         $event->removeButton('delete');
 *     }
 * }
 * ```
 *
 * @phpstan-import-type Buttons from ButtonBar
 */
final class ModifyButtonBarEvent
{
    /**
     * @param Buttons $buttons
     */
    public function __construct(private array $buttons, private readonly ButtonBar $buttonBar, private readonly ServerRequestInterface $request) {}

    /**
     * @return Buttons
     */
    public function getButtons(): array
    {
        return $this->buttons;
    }

    /**
     * @param Buttons $buttons
     */
    public function setButtons(array $buttons): void
    {
        $this->buttons = $buttons;
    }

    /**
     * Whether a button with the given identifier exists
     */
    public function hasButton(string $identifier): bool
    {
        return $this->findButton($identifier) !== null;
    }

    /**
     * Get the first button with the given identifier
     */
    public function getButton(string $identifier): ?ButtonInterface
    {
        $location = $this->findButton($identifier);
        return $location === null ? null : $this->buttons[$location[0]][$location[1]][$location[2]];
    }

    /**
     * Remove all buttons with the given identifier
     */
    public function removeButton(string $identifier): void
    {
        while (($location = $this->findButton($identifier)) !== null) {
            unset($this->buttons[$location[0]][$location[1]][$location[2]]);
        }
    }

    /**
     * Replace the first button with the given identifier at its position
     * within its group. Like ButtonBar::addButton() the button must be valid
     * and is cloned, but a PositionInterface is ignored. The replacement
     * takes over the identifier.
     *
     * @throws \InvalidArgumentException In case no such button exists or the new button is not valid
     */
    public function replaceButton(string $identifier, ButtonInterface $button): void
    {
        $location = $this->findButton($identifier);
        if ($location === null) {
            throw new \InvalidArgumentException('No button with identifier "' . $identifier . '" found', 1793737300);
        }
        if (!$button->isValid()) {
            throw new \InvalidArgumentException('Button "' . $button->getType() . '" is not valid', 1793737301);
        }
        $button = clone $button;
        if ($button instanceof IdentifiableButtonInterface) {
            $button->setIdentifier($identifier);
        }
        $this->buttons[$location[0]][$location[1]][$location[2]] = $button;
    }

    /**
     * @return array{0: string, 1: int, 2: int|string}|null position, group and key of the button
     */
    private function findButton(string $identifier): ?array
    {
        if ($identifier === '') {
            return null;
        }
        foreach ($this->buttons as $position => $groups) {
            foreach ($groups as $group => $groupButtons) {
                foreach ($groupButtons as $key => $button) {
                    if ($button instanceof IdentifiableButtonInterface && $button->getIdentifier() === $identifier) {
                        return [$position, $group, $key];
                    }
                }
            }
        }
        return null;
    }

    public function getButtonBar(): ButtonBar
    {
        return $this->buttonBar;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }
}
