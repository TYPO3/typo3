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

import DocumentService from '@typo3/core/document-service';
import RegularEvent from '@typo3/core/event/regular-event';
import type flatpickr from 'flatpickr';

enum States {
  CUSTOM = 'custom',
}

interface DateTimePickerInputElement extends HTMLInputElement {
  _flatpickr?: flatpickr.Instance;
}

class LocalizationStateSelector {
  constructor(fieldName: string) {
    DocumentService.ready().then((): void => {
      this.registerEventHandler(fieldName);
    });
  }

  /**
   * @param {string} fieldName
   */
  private registerEventHandler(fieldName: string): void {
    new RegularEvent('change', (e: Event): void => {
      const target = e.target as HTMLInputElement;
      // Inline and file fields have no single input to toggle, a nested input would belong to a child record
      if (target.closest('.t3js-l10n-state-container')?.parentElement?.matches('typo3-formengine-container-inline')) {
        return;
      }
      const input = target.closest('.t3js-formengine-field-item')?.querySelector<DateTimePickerInputElement>('[data-formengine-input-name]');
      if (!input) {
        return;
      }

      const lastState = input.dataset.lastL10nState || false;
      const currentState = target.value;

      if (lastState && currentState === lastState) {
        return;
      }

      if (currentState === States.CUSTOM) {
        if (lastState) {
          target.dataset.originalLanguageValue = input.value;
        }
        input.disabled = false;
      } else {
        if (lastState === States.CUSTOM) {
          target.closest('.t3js-l10n-state-container')!
            .querySelector<HTMLElement>('.t3js-l10n-state-custom')!
            .dataset.originalLanguageValue = input.value;
        }
        input.disabled = true;
      }

      input.value = target.dataset.originalLanguageValue!;
      this.synchronizeDateTimePicker(input);
      input.dispatchEvent(new Event('change'));
      input.dataset.lastL10nState = target.value;
    }).delegateTo(document, '.t3js-l10n-state-container input[type="radio"][name="' + fieldName + '"]');
  }

  /**
   * The date time picker renders its own visible input, which needs to follow the state and value of the original input
   */
  private synchronizeDateTimePicker(input: DateTimePickerInputElement): void {
    const dateTimePicker = input._flatpickr;
    if (dateTimePicker === undefined) {
      return;
    }
    if (dateTimePicker.altInput instanceof HTMLInputElement) {
      dateTimePicker.altInput.disabled = input.disabled;
    }
    if (input.value === '') {
      dateTimePicker.clear(false);
    } else {
      dateTimePicker.setDate(input.value, false);
    }
  }
}

export default LocalizationStateSelector;
