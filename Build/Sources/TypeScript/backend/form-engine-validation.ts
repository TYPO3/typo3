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
 * Module: @typo3/backend/form-engine-validation
 * Contains all JS functions related to TYPO3 TCEforms/FormEngineValidation
 * @internal
 */
import { DateTime } from 'luxon';
import Md5 from '@typo3/backend/hashing/md5';
import Modal from '@typo3/backend/modal';
import Severity from '@typo3/backend/severity';
import Utility from './utility';
import RegularEvent from '@typo3/core/event/regular-event';
import ThrottleEvent from '@typo3/core/event/throttle-event';
import DomHelper from '@typo3/backend/utility/dom-helper';
import { selector } from '@typo3/core/literals';
import SubmitInterceptor from '@typo3/backend/form/submit-interceptor';
import { FormEngineReview } from '@typo3/backend/form-engine-review';
import type FormEngine from '@typo3/backend/form-engine';
import type { FormEngineFieldElement } from '@typo3/backend/form-engine';
import coreCoreLabels from '~labels/core.core';

type CustomEvaluationCallback = (value: string) => string;
type FormEngineInputParams = { field: string, evalList?: string, is_in?: string, scale?: number };

export interface PostValidationEvent {
  field: FormEngineFieldElement,
  isValid: boolean,
}

let formEngineInstance: typeof FormEngine;
let validationSuspended = false;

const customEvaluations: Map<string, CustomEvaluationCallback> = new Map();

/**
 * The main FormEngineValidation object
 *
 * @exports @typo3/backend/form-engine-validation
 */
export default class FormEngineValidation {

  public static rulesSelector: string = '[data-formengine-validation-rules]';
  public static inputSelector: string = '[data-formengine-input-params]';
  public static markerSelector: string = '.t3js-formengine-validation-marker';
  public static labelSelector: string = '.t3js-formengine-label';
  public static errorClass: string = 'has-error';
  public static changeClass: string = 'has-change';
  public static validationErrorClass: string = 'has-validation-error';
  public static validationHintClass: string = 't3js-validation-hint';
  public static deletedSelector: string = '.t3-flex-section--deleted, .t3js-inline-record-deleted, .t3js-file-reference-deleted';

  /**
   * Initialize validation for the first time
   */
  public static initialize(formEngine: typeof FormEngine): void {
    formEngineInstance = formEngine;
    formEngineInstance.formElement.querySelectorAll<HTMLElement>('.' + FormEngineValidation.errorClass).forEach((e) => e.classList.remove(FormEngineValidation.errorClass));

    // Initialize input fields
    FormEngineValidation.initializeInputFields();

    new FormEngineReview(formEngineInstance.formElement);

    // Bind to field changes
    new RegularEvent('change', (e: Event, target: FormEngineFieldElement): void => {
      FormEngineValidation.validateField(target);
      formEngineInstance.markFieldAsChanged(target);
    }).delegateTo(formEngineInstance.formElement, FormEngineValidation.rulesSelector);

    new ThrottleEvent('input', (e: Event, target: FormEngineFieldElement): void => {
      FormEngineValidation.validateField(target);
    }, 100).delegateTo(formEngineInstance.formElement, FormEngineValidation.rulesSelector);

    FormEngineValidation.registerSubmitCallback();

    FormEngineValidation.validate();
  }

  /**
   * Initialize all input fields
   */
  public static initializeInputFields(): void {
    formEngineInstance.formElement.querySelectorAll<FormEngineFieldElement>(FormEngineValidation.inputSelector).forEach((visibleField): void => {
      // ignore fields which already have been initialized
      if ('formengineInputInitialized' in visibleField.dataset) {
        return;
      }

      const config = JSON.parse(visibleField.dataset.formengineInputParams ?? '');
      const fieldName = config.field;
      const actualValueField = formEngineInstance.formElement.querySelector<HTMLInputElement>(selector`[name="${fieldName}"]`)!;

      actualValueField.dataset.config = visibleField.dataset.formengineInputParams;
      FormEngineValidation.initializeInputField(fieldName);
    });
  }

  /**
   * Initialize field by name
   */
  public static initializeInputField(fieldName: string): void {
    const field = formEngineInstance.formElement.querySelector<HTMLInputElement>(selector`[name="${fieldName}"]`)!;
    const humanReadableField = formEngineInstance.formElement.querySelector<FormEngineFieldElement>(selector`[data-formengine-input-name="${fieldName}"]`)!;

    if (field.dataset.config !== undefined) {
      const config = JSON.parse(field.dataset.config);
      const value = FormEngineValidation.formatByEvals(config, field.value);
      if (value.length) {
        humanReadableField.value = value;
      }
    }

    new RegularEvent('change', (): void => {
      FormEngineValidation.updateInputField(humanReadableField.dataset.formengineInputName ?? '');
    }).bindTo(humanReadableField);

    // add the attribute so that acceptance tests can know when the field initialization has completed
    humanReadableField.dataset.formengineInputInitialized = 'true';
    /* @internal `formengine:input:initialized` is an internal event and may vanish at any time, do not rely on it in custom code */
    humanReadableField.dispatchEvent(new Event('formengine:input:initialized'));
  }

  public static registerCustomEvaluation(name: string, handler: CustomEvaluationCallback): void {
    if (!customEvaluations.has(name)) {
      customEvaluations.set(name, handler);
    }
  }

  public static formatByEvals(config: FormEngineInputParams, value: string): string {
    if (config.evalList !== undefined) {
      const evalList = Utility.trimExplode(',', config.evalList);
      for (const evalInstruction of evalList) {
        value = FormEngineValidation.formatValue(evalInstruction, value);
      }
    }
    return value;
  }

  /**
   * Format field value
   */
  public static formatValue(type: string, value: string|number): string {
    switch (type) {
      case 'date':
      case 'datetime':
      case 'time':
      case 'timesec':
      case 'datetimesec':
        if (value === '') {
          return '';
        }
        const isoDt = DateTime.fromISO(String(value));
        if (!isoDt.isValid) {
          throw new Error('Invalid ISO8601 DateTime string: ' + value);
        }
        return isoDt.toISO({ suppressMilliseconds: true, includeOffset: false });
      default:
        return value.toString();
    }
  }

  /**
   * Update input field after change
   */
  public static updateInputField(fieldName: string): void {
    const field = formEngineInstance.formElement.querySelector<HTMLInputElement>(selector`[name="${fieldName}"]`)!;
    const humanReadableField = formEngineInstance.formElement.querySelector<FormEngineFieldElement>(selector`[data-formengine-input-name="${fieldName}"]`)!;

    if (field.dataset.config !== undefined) {
      const config = JSON.parse(field.dataset.config);
      const newValue = FormEngineValidation.processByEvals(config, humanReadableField.value);
      const formattedValue = FormEngineValidation.formatByEvals(config, newValue);

      // Only update value field if value actually changed
      if (field.value !== newValue) {
        if (field.disabled && field.dataset.enableOnModification) {
          field.disabled = false;
        }
        field.value = newValue;
        // After updating the value of the main field, dispatch a "change" event to inform e.g. the "RequestUpdate"
        // component, which always listens to the main field instead of the "human readable field", about it.
        field.dispatchEvent(new Event('change'));
      }

      // Synchronize the "human-readable field" as the data normalization may have cleared invalid characters
      if (humanReadableField.value !== formattedValue) {
        humanReadableField.value = formattedValue;
      }
    }
  }

  /**
   * The state of a field is visualized with an icon in front of its label, which is
   * rendered via CSS and therefore has no text of its own. Explain it with a title.
   */
  public static updateLabelTitle(label: HTMLElement): void {
    let title: string = '';
    if (label.classList.contains(FormEngineValidation.errorClass)) {
      title = coreCoreLabels.get('labels.fieldNotCorrectlyFilledIn');
    } else if (label.classList.contains(FormEngineValidation.changeClass)) {
      title = coreCoreLabels.get('labels.fieldHasUnsavedChanges');
    }

    if (title === '') {
      label.removeAttribute('title');
    } else {
      label.setAttribute('title', title);
    }
  }

  /**
   * Run validation for field
   */
  public static validateField(field: FormEngineFieldElement): void {
    if (field.dataset.formengineValidationRules === undefined) {
      return;
    }

    let value = field.value || '';

    // Fields of a deleted record are not saved, so their former errors must not block the form
    const isDeleted = field.closest(FormEngineValidation.deletedSelector) !== null;
    const rules: any = isDeleted ? [] : JSON.parse(field.dataset.formengineValidationRules);
    let markParent = false;
    let selected = 0;
    let relatedField: FormEngineFieldElement;
    let minItems: number;
    let maxItems: number;

    if (!Array.isArray(value)) {
      value = value.trimStart();
    }

    for (const rule of rules) {
      if (markParent) {
        // abort any further validation as validating the field already failed
        break;
      }
      switch (rule.type) {
        case 'required':
          if (value === '') {
            markParent = true;
            field.classList.add(FormEngineValidation.errorClass);
            field.closest(FormEngineValidation.markerSelector)?.querySelector(FormEngineValidation.labelSelector)?.classList.add(FormEngineValidation.errorClass);
          }
          break;
        case 'range':
          if (value !== '') {
            if (rule.minItems || rule.maxItems) {
              relatedField = formEngineInstance.formElement.querySelector<FormEngineFieldElement>(selector`[name="${field.dataset.relatedfieldname ?? ''}"]`)!;
              if (relatedField !== null) {
                selected = Utility.trimExplode(',', relatedField.value).length;
              } else {
                selected = parseInt(field.value, 10);
              }
              if (rule.minItems !== undefined) {
                minItems = rule.minItems * 1;
                if (!isNaN(minItems) && selected < minItems) {
                  markParent = true;
                }
              }
              if (rule.maxItems !== undefined) {
                maxItems = rule.maxItems * 1;
                if (!isNaN(maxItems) && selected > maxItems) {
                  markParent = true;
                }
              }
            }
            if (rule.lower !== undefined) {
              if (field.dataset.inputType === 'datetimepicker') {
                // HEADS up: value and range.lower are both fake UTC-0 ISO8601 strings (they are not UTC-0, but actually server localtime!)
                // But it's fine to compare them in UTC for this comparison and not map to localtime as in date-time-picker parseDate.
                const dt = DateTime.fromISO(value, { zone: 'utc' });
                const lower = DateTime.fromISO(rule.lower, { zone: 'utc' });
                if (!dt.isValid || dt < lower.minus(lower.second * 1000)) {
                  markParent = true;
                }
              } else {
                const minValue = rule.lower * 1;
                if (!isNaN(minValue) && parseInt(value, 10) < minValue) {
                  markParent = true;
                }
              }
            }
            if (rule.upper !== undefined) {
              if (field.dataset.inputType === 'datetimepicker') {
                // HEADS up: value and range.upper are both fake UTC-0 ISO8601 strings (they are not UTC-0, but actually server localtime!)
                // But it's fine to compare them in UTC-0 for this comparison and not map to localtime as in date-time-picker parseDate.
                const dt = DateTime.fromISO(value, { zone: 'utc' });
                const upper = DateTime.fromISO(rule.upper, { zone: 'utc' });
                if (!dt.isValid || dt > upper.plus((59 - upper.second) * 1000)) {
                  markParent = true;
                }
              } else {
                const maxValue = rule.upper * 1;
                if (!isNaN(maxValue) && parseInt(value, 10) > maxValue) {
                  markParent = true;
                }
              }
            }
          }
          break;
        case 'select':
        case 'category':
          if (rule.minItems || rule.maxItems) {
            relatedField = formEngineInstance.formElement.querySelector<FormEngineFieldElement>(selector`[name="${field.dataset.relatedfieldname ?? ''}"]`)!;
            if (relatedField !== null) {
              selected = Utility.trimExplode(',', relatedField.value).length;
            } else if (field instanceof HTMLSelectElement) {
              selected = field.querySelectorAll('option:checked').length;
            } else {
              selected = field.querySelectorAll('input[value]:checked').length;
            }

            if (rule.minItems !== undefined) {
              minItems = rule.minItems * 1;
              if (!isNaN(minItems) && selected < minItems) {
                markParent = true;
              }
            }
            if (rule.maxItems !== undefined) {
              maxItems = rule.maxItems * 1;
              if (!isNaN(maxItems) && selected > maxItems) {
                markParent = true;
              }
            }
          }
          break;
        case 'group':
        case 'folder':
          if (rule.minItems || rule.maxItems) {
            selected = Utility.trimExplode(',', field.value).length;
            if (rule.minItems !== undefined) {
              minItems = rule.minItems * 1;
              if (!isNaN(minItems) && selected < minItems) {
                markParent = true;
              }
            }
            if (rule.maxItems !== undefined) {
              maxItems = rule.maxItems * 1;
              if (!isNaN(maxItems) && selected > maxItems) {
                markParent = true;
              }
            }
          }
          break;
        case 'inline':
          if (rule.minItems || rule.maxItems) {
            selected = Utility.trimExplode(',', field.value).length;
            if (rule.minItems !== undefined) {
              minItems = rule.minItems * 1;
              if (!isNaN(minItems) && selected < minItems) {
                markParent = true;
              }
            }
            if (rule.maxItems !== undefined) {
              maxItems = rule.maxItems * 1;
              if (!isNaN(maxItems) && selected > maxItems) {
                markParent = true;
              }
            }
          }
          break;
        case 'min':
          if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
            if (field.value.length > 0 && field.value.length < field.minLength) {
              markParent = true;
            }
          }
          break;
        case 'null':
          // unknown type null, we ignore it
          break;
        default:
          break;
      }
    }

    if (!markParent && !isDeleted && field.willValidate && !field.validity.valid) {
      markParent = true;
    }

    const isValid = !markParent;
    field.classList.toggle(FormEngineValidation.errorClass, !isValid);
    field.setAttribute('aria-invalid', markParent.toString());
    const label = field.closest(FormEngineValidation.markerSelector)?.querySelector<HTMLElement>(FormEngineValidation.labelSelector);
    if (label) {
      label.classList.toggle(FormEngineValidation.errorClass, !isValid);
      FormEngineValidation.updateLabelTitle(label);
    }

    FormEngineValidation.markParentTab(field, isValid);
    formEngineInstance.formElement.dispatchEvent(new CustomEvent<PostValidationEvent>('t3-formengine-postfieldvalidation', { detail: { field: field, isValid: isValid }, cancelable: false, bubbles: true }));
  }

  public static processByEvals(config: FormEngineInputParams, value: string): string {
    if (config.evalList !== undefined) {
      const evalList = Utility.trimExplode(',', config.evalList);
      for (const evalInstruction of evalList) {
        value = FormEngineValidation.processValue(evalInstruction, value, config);
      }
    }
    return value;
  }

  /**
   * Process a value by given command and config
   */
  public static processValue(command: string, value: string, config: FormEngineInputParams): string {
    let newString = '';
    let theValue = '';
    let a = 0;
    let returnValue = value;
    switch (command) {
      case 'alpha':
      case 'num':
      case 'alphanum':
      case 'alphanum_x':
        newString = '';
        for (a = 0; a < value.length; a++) {
          const theChar = value.substr(a, 1);
          let special = (theChar === '_' || theChar === '-');
          let alpha = (theChar >= 'a' && theChar <= 'z') || (theChar >= 'A' && theChar <= 'Z');
          let num = (theChar >= '0' && theChar <= '9');
          switch (command) {
            case 'alphanum':
              special = false;
              break;
            case 'alpha':
              num = false;
              special = false;
              break;
            case 'num':
              alpha = false;
              special = false;
              break;
            default:
              break;
          }
          if (alpha || num || special) {
            newString += theChar;
          }
        }
        if (newString !== value) {
          returnValue = newString;
        }
        break;
      case 'is_in':
        if (config.is_in) {
          theValue = '' + value;
          // Escape special characters, see https://stackoverflow.com/a/6969486/4828813
          config.is_in = config.is_in.replace(/[-[\]{}()*+?.,\\^$|#\s]/g, '\\$&');
          const re = new RegExp('[^' + config.is_in + ']+', 'g');
          newString = theValue.replace(re, '');
        } else {
          newString = theValue;
        }
        returnValue = newString;
        break;
      case 'nospace':
        returnValue = ('' + value).replace(/ /g, '');
        break;
      case 'md5':
        if (value !== '') {
          returnValue = Md5.hash(value);
        }
        break;
      case 'upper':
        returnValue = value.toUpperCase();
        break;
      case 'lower':
        returnValue = value.toLowerCase();
        break;
      case 'integer':
        if (value !== '') {
          returnValue = FormEngineValidation.parseInt(value).toString();
        }
        break;
      case 'decimal':
        if (value !== '') {
          returnValue = FormEngineValidation.parseDouble(value, config.scale);
        }
        break;
      case 'trim':
        returnValue = String(value).trim();
        break;
      case 'time':
      case 'timesec':
        if (value !== '') {
          const dt = DateTime.fromISO(value).set({
            year: 1970,
            month: 1,
            day: 1
          });
          returnValue = dt.toISO({ suppressMilliseconds: true, includeOffset: false })!;
        }
        break;
      case 'null':
        // unknown type null, we ignore it
        break;
      case 'password':
        // password is only a display evaluation, we ignore it
        break;
      default:
        if (customEvaluations.has(command)) {
          returnValue = customEvaluations.get(command)!.call(null, value);
        } else if (typeof TBE_EDITOR === 'object' && TBE_EDITOR.customEvalFunctions !== undefined && typeof TBE_EDITOR.customEvalFunctions[command] === 'function') {
          returnValue = TBE_EDITOR.customEvalFunctions[command](value);
        }
    }
    return returnValue;
  }

  /**
   * Validate the complete form
   */
  public static validate(section?: Element): void {
    if (typeof section === 'undefined' || section instanceof Document) {
      formEngineInstance.formElement.querySelectorAll<HTMLElement>(FormEngineValidation.markerSelector + ', [role="tablist"] > .nav-item').forEach((tabMenuItem): void => {
        tabMenuItem.classList.remove(FormEngineValidation.validationErrorClass);
        tabMenuItem.querySelector('.' + FormEngineValidation.validationHintClass)?.remove();
      });
    }

    const sectionElement = section || document;
    for (const field of sectionElement.querySelectorAll<FormEngineFieldElement>(FormEngineValidation.rulesSelector)) {
      FormEngineValidation.validateField(field);
    }
  }

  /**
   * Parse value to integer
   */
  public static parseInt(value: number|string|boolean): number {
    const theVal = '' + value;

    if (!value) {
      return 0;
    }

    const returnValue = parseInt(theVal, 10);
    if (isNaN(returnValue)) {
      return 0;
    }
    return returnValue;
  }

  /**
   * Parse value to double
   *
   * The value is rounded on its digits and not as a number, since a number can not hold
   * the precision of values with a high scale: (2.000000001).toFixed(30) would return
   * "2.000000001000000082740370999090".
   */
  public static parseDouble(value: number|string|boolean, scale: number = 2): string {
    let theVal = '' + value;
    theVal = theVal.replace(/[^0-9,.-]/g, '');
    const negative = theVal.startsWith('-');
    theVal = theVal.replace(/-/g, '');
    theVal = theVal.replace(/,/g, '.');
    if (theVal.indexOf('.') === -1) {
      theVal += '.0';
    }
    const parts = theVal.split('.');
    let decimalDigits = parts.pop()!;
    let integerDigits = parts.join('');

    if (decimalDigits.length > scale) {
      const roundUp = Number(decimalDigits.charAt(scale)) >= 5;
      decimalDigits = decimalDigits.substring(0, scale);
      if (roundUp) {
        const rounded = (BigInt(integerDigits + decimalDigits) + 1n).toString().padStart(integerDigits.length + scale, '0');
        integerDigits = rounded.substring(0, rounded.length - scale);
        decimalDigits = rounded.substring(rounded.length - scale);
      }
    }
    decimalDigits = decimalDigits.padEnd(scale, '0');
    integerDigits = integerDigits.replace(/^0+(?=\d)/, '') || '0';
    theVal = integerDigits + '.' + decimalDigits;

    return (negative && /[1-9]/.test(theVal) ? '-' : '') + theVal;
  }

  /**
   * Find tab by field and mark it as has-validation-error
   */
  public static markParentTab(element: FormEngineFieldElement, isValid: boolean): void {
    const panes = DomHelper.parents<HTMLElement>(element, '.tab-pane');
    panes.forEach((pane): void => {
      if (isValid) {
        // If incoming element is valid, check for errors in the same sheet
        isValid = pane.querySelector('.has-error') === null;
      }

      const id = pane.id;
      const tabLink = formEngineInstance.formElement
        .querySelector<HTMLElement>(selector`[data-typo3-tab="${'#' + id}"]`)!;
      tabLink
        .closest('.nav-item')!
        .classList.toggle(FormEngineValidation.validationErrorClass, !isValid);
      FormEngineValidation.updateTabValidationState(tabLink, isValid);
    });
  }

  /**
   * The error state of a tab is visualized with an icon, which is rendered via CSS
   * and is therefore not exposed to assistive technology. Add a hidden text to the
   * tab instead, which extends the visible label rather than overriding it.
   */
  public static updateTabValidationState(tabLink: HTMLElement, isValid: boolean): void {
    const hint = tabLink.querySelector('.' + FormEngineValidation.validationHintClass);
    if (isValid) {
      hint?.remove();
    } else if (hint === null) {
      const element = document.createElement('span');
      element.classList.add(FormEngineValidation.validationHintClass, 'visually-hidden');
      element.textContent = ' ' + coreCoreLabels.get('labels.tabContainsInvalidEntries');
      tabLink.append(element);
    }
  }

  /**
   * @internal
   */
  public static suspend() {
    validationSuspended = true;
    formEngineInstance.formElement.noValidate = true;
  }

  /**
   * @internal
   */
  public static resume() {
    validationSuspended = false;
    formEngineInstance.formElement.noValidate = false;
  }

  public static isValid(): boolean {
    return document.querySelector('.' + FormEngineValidation.errorClass) === null;
  }

  public static getInvalidFields(form: HTMLElement): InvalidField[] {
    return Array.from(form.querySelectorAll<HTMLElement>(FormEngineValidation.rulesSelector + '.' + FormEngineValidation.errorClass)).map((field): InvalidField => {
      const container = field.closest(FormEngineValidation.markerSelector) ?? field;
      const tabs = DomHelper.parents<HTMLElement>(field, '[id][role="tabpanel"]').reverse().map((tabPanel): string => {
        const tab = form.querySelector(selector`[aria-controls="${tabPanel.id}"]`);
        const text = Array.from(tab?.childNodes ?? [])
          .filter((node): boolean => !(node instanceof Element && node.matches('.t3js-validation-hint')))
          .map((node): string => node.textContent ?? '')
          .join('');
        return text.replace(/\s+/g, ' ').trim();
      });
      const label = container.querySelector(FormEngineValidation.labelSelector)?.textContent ?? '';
      return { field, container, label: label.replace(/\s+/g, ' ').trim(), tabs };
    });
  }

  public static showErrorModal(): void {
    const invalidFields = FormEngineValidation.getInvalidFields(formEngineInstance.formElement);
    let fieldToFocus: InvalidField | null = null;

    const content = document.createElement('div');
    const message = document.createElement('p');
    message.textContent = coreCoreLabels.get('labels.invalidFields', { count: invalidFields.length });
    const list = document.createElement('div');
    list.classList.add('list-group');
    for (const invalidField of invalidFields) {
      const link = document.createElement('a');
      link.href = '#';
      link.classList.add('list-group-item', 'list-group-item-action', 'd-flex', 'justify-content-between', 'gap-3');
      const label = document.createElement('span');
      label.textContent = invalidField.label;
      const tabs = document.createElement('span');
      tabs.classList.add('text-variant');
      tabs.textContent = invalidField.tabs.join(' › ');
      link.append(label, tabs);
      link.addEventListener('click', (e: Event): void => {
        e.preventDefault();
        fieldToFocus = invalidField;
        modal.hideModal();
      });
      list.append(link);
    }
    list.querySelector('a')?.setAttribute('autofocus', '');
    content.append(message, list);

    const modal = Modal.confirm(
      coreCoreLabels.get('labels.invalidFields.title'),
      content,
      Severity.error,
      [
        {
          text: coreCoreLabels.get('labels.close'),
          active: true,
          btnClass: 'btn-default',
          name: 'close',
        },
      ]
    );
    modal.addEventListener('button.clicked', () => modal.hideModal());
    // Runs after the modal returned the focus to the save button
    modal.addEventListener('typo3-modal-hidden', (): void => {
      if (fieldToFocus !== null) {
        FormEngineReview.focusField(fieldToFocus.container, fieldToFocus.field);
      }
    });
  }

  public static registerSubmitCallback() {
    // The browser's constraint validation (e.g. of `type="email"`) cancels the submit before any submit
    // handler runs, and cannot report a field located in an inactive tab. Report it the FormEngine way instead.
    let errorModalPending = false;
    formEngineInstance.formElement.addEventListener('invalid', (e: Event): void => {
      const field = e.target as FormEngineFieldElement;
      if (!field.matches(FormEngineValidation.rulesSelector)) {
        return;
      }
      e.preventDefault();
      FormEngineValidation.validateField(field);
      if (!errorModalPending) {
        errorModalPending = true;
        window.setTimeout((): void => {
          errorModalPending = false;
          FormEngineValidation.showErrorModal();
        });
      }
    }, true);

    const submitInterceptor = new SubmitInterceptor(formEngineInstance.formElement);
    submitInterceptor.addPreSubmitCallback((): boolean => {
      if (validationSuspended || FormEngineValidation.isValid()) {
        return true;
      }

      FormEngineValidation.showErrorModal();

      return false;
    });
  }
}

export interface InvalidField {
  field: HTMLElement;
  container: Element;
  label: string;
  tabs: string[];
}

declare global {
  interface HTMLElementEventMap {
    't3-formengine-postfieldvalidation': CustomEvent<PostValidationEvent>;
  }
}
