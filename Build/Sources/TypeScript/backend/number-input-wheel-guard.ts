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

/**
 * Module: @typo3/backend/number-input-wheel-guard
 *
 * Browsers change the value of a focused number input when the mouse wheel
 * is used above it. The input loses focus instead, so the page scrolls and
 * the value stays untouched.
 */
class NumberInputWheelGuard {
  constructor() {
    document.addEventListener('wheel', this.handleWheel, { passive: true, capture: true });
  }

  private readonly handleWheel = (event: WheelEvent): void => {
    const target = event.composedPath()[0];
    if (target instanceof HTMLInputElement && target.type === 'number' && target.matches(':focus')) {
      target.blur();
    }
  };
}

export default new NumberInputWheelGuard();
