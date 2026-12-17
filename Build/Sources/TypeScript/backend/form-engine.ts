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
 * contains all JS functions related to TYPO3 TCEforms/FormEngine
 *
 * there are separate issues in this main object
 *   - functions, related to Element Browser ("Popup Window") and select fields
 *   - filling select fields (by wizard etc) from outside, formerly known via "setFormValueFromBrowseWin"
 *   - select fields: move selected items up and down via buttons, remove items etc
 */

import DocumentService from '@typo3/core/document-service';
import FormEngineValidation from '@typo3/backend/form-engine-validation';
import Notification from '@typo3/backend/notification';
import { default as Modal, type ModalElement } from '@typo3/backend/modal';
import * as MessageUtility from '@typo3/backend/utility/message-utility';
import Severity from '@typo3/backend/severity';
import * as BackendExceptionModule from '@typo3/backend/backend-exception';
import InteractionRequestMap from '@typo3/backend/event/interaction-request-map';
import type InteractionRequest from '@typo3/backend/event/interaction-request';
import type TriggerRequest from '@typo3/backend/event/trigger-request';
import Utility from '@typo3/backend/utility';
import { selector } from '@typo3/core/literals';
import '@typo3/backend/form-engine/element/extra/char-counter';
import '@typo3/backend/number-input-wheel-guard';
import Hotkeys, { ModifierKeys } from '@typo3/backend/hotkeys';
import RegularEvent from '@typo3/core/event/regular-event';
import backendAltDocLabels from '~labels/backend.alt_doc';
import coreCoreLabels from '~labels/core.core';
import { parseItemCountLimits } from '@typo3/backend/form-engine/element/extra/item-count';
import type { ElementBrowserMessage, ElementBrowserElementAddedMessage } from '@typo3/backend/element-browser';
import { topWindow } from '@typo3/core/utility/top-window';

export interface OnFieldChangeItem {
  name: string;
  data: {[key: string]: string|number|boolean|null}
}

type FormEngineType = {
  [functionName: string]: any,
  consumeTypes: string[],
  Validation: typeof FormEngineValidation,
  interactionRequestMap: typeof InteractionRequestMap,
  formName: string,
  formElement: HTMLFormElement,
  openedPopupWindow: Window | null,
  browserUrl: string,
};

const enum FormAction {
  save = '_savedok',
  saveAndClose = '_saveandclosedok',
  saveAndView = '_savedokview',
  saveAndNew = '_savedoknew',
  duplicate = '_duplicatedoc',
  saveAndAddRecord = '_savedokaddrecord',
}

type OnChangeFieldHandlerCallback = (data: never, e?: Event) => void;
type PreviewActionCallback = (targetName: string, previewUrl: string, actionElement: HTMLInputElement, modal: ModalElement) => void;
type NewActionCallback = (targetName: string, actionElement: HTMLInputElement) => void;
type DuplicateActionCallback = (targetName: string, actionElement: HTMLInputElement) => void;
type DeleteActionCallback = (targetName: string, anchorElement: HTMLAnchorElement) => void;
export type FormEngineFieldElement = HTMLInputElement|HTMLTextAreaElement|HTMLSelectElement;

/**
 * Module: @typo3/backend/form-engine
 */
export default (function() {

  function handleConsumeResponse(interactionRequest: InteractionRequest, response: boolean): void {
    if (response) {
      FormEngine.interactionRequestMap.resolveFor(interactionRequest);
    } else {
      FormEngine.interactionRequestMap.rejectFor(interactionRequest);
    }
  }

  const onFieldChangeHandlers: Map<string, OnChangeFieldHandlerCallback> = new Map();

  // @see \TYPO3\CMS\Backend\Form\Behavior\UpdateValueOnFieldChange
  onFieldChangeHandlers.set('typo3-backend-form-update-value', (data: {elementName: string}) => {
    const valueField = document.querySelector(selector`[name="${data.elementName}"]`);
    const humanReadableField = document.querySelector(selector`[data-formengine-input-name="${data.elementName}"]`);
    FormEngine.Validation.updateInputField(data.elementName);
    if (valueField !== null) {
      FormEngine.markFieldAsChanged(valueField as HTMLInputElement);
      FormEngine.Validation.validateField(valueField as HTMLInputElement);
    }
    if (humanReadableField !== null && humanReadableField !== valueField) {
      FormEngine.Validation.validateField(humanReadableField as HTMLTextAreaElement);
    }
  });
  // @see \TYPO3\CMS\Backend\Form\Behavior\ReloadOnFieldChange
  onFieldChangeHandlers.set('typo3-backend-form-reload', (data: {confirmation: boolean}, evt?: Event) => {
    const saveDocumentWithoutValidation = (): void => {
      // Shortcut method to suspend FormEngine validation on purpose as user attempts to switch to another document type
      // and fields may become irrelevant after switching the type (e.g. the "URL" field when switching a page's doktype from "External URL" to "Standard").
      // This is a workaround! FormEngine must be able to determine on a field basis whether the field is still relevant or not.
      FormEngine.Validation.suspend();
      FormEngine.saveDocument();
      FormEngine.Validation.resume();
    };

    // Without a reload the form keeps its rendering, so a radio group must keep the option it was rendered with
    const restoreRenderedState = (): void => {
      const field = evt?.target as HTMLInputElement | undefined;
      if (field?.type !== 'radio') {
        return;
      }
      field.ownerDocument.querySelectorAll<HTMLInputElement>('input[type="radio"][name="' + CSS.escape(field.name) + '"]').forEach((radio: HTMLInputElement): void => {
        radio.checked = radio.defaultChecked;
      });
    };

    if (!data.confirmation) {
      saveDocumentWithoutValidation();
      return;
    }
    let confirmed = false;
    const modal = Modal.advanced({
      title: coreCoreLabels.get('mess.refreshRequired.title'),
      content: coreCoreLabels.get('mess.refreshRequired.content'),
      severity: Severity.warning,
      staticBackdrop: true,
      buttons: [
        {
          text: coreCoreLabels.get('mess.refreshRequired.cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: () => {
            modal.hideModal();
          }
        },
        {
          text: coreCoreLabels.get('mess.refreshRequired.confirm'),
          btnClass: 'btn-' + Severity.getCssClass(Severity.warning),
          name: 'ok',
          trigger: () => {
            confirmed = true;
            modal.hideModal();
            saveDocumentWithoutValidation();
          }
        }
      ]
    });
    // Covers "Keep editing" as well as closing the modal by Escape or its close button
    modal.addEventListener('typo3-modal-hide', (): void => {
      if (!confirmed) {
        restoreRenderedState();
      }
    });
  });
  // @see \TYPO3\CMS\Backend\Form\Behavior\UpdateBitmaskOnFieldChange
  onFieldChangeHandlers.set('typo3-backend-form-update-bitmask', (data: {position: number, total: number, invert: boolean, elementName: string }, evt?: Event) => {
    const targetRef = evt?.target; // clicked element
    if (!(targetRef instanceof HTMLInputElement)) {
      return;
    }
    const elementRef = FormEngine.formElement[data.elementName]; // (hidden) element holding value
    const active = targetRef.checked !== data.invert; // `xor` either checked or inverted
    const mask = Math.pow(2, data.position);
    const unmask = Math.pow(2, data.total) - mask - 1;
    elementRef.value = active ? (elementRef.value | mask) : (elementRef.value & unmask);
    targetRef.closest('.form-check')?.classList.add(FormEngineValidation.changeClass);
    elementRef.dispatchEvent(new Event('change', { bubbles: true, cancelable: true }));
  });

  let formEngineIsReady: boolean = false;
  let formEngineReadyPromise: Promise<void> | null = null;

  /**
   * @exports @typo3/backend/form-engine
   */
  const FormEngine: FormEngineType = {
    consumeTypes: ['typo3.setUrl', 'typo3.beforeSetUrl', 'typo3.refresh'],
    Validation: FormEngineValidation,
    interactionRequestMap: InteractionRequestMap,
    formName: 'editform',
    formElement: undefined as unknown as HTMLFormElement,
    openedPopupWindow: null,
    browserUrl: '',
  };

  Object.defineProperty(
    FormEngine,
    'formElement',
    {
      get: () => document.forms.namedItem(FormEngine.formName),
      enumerable: true,
      configurable: false,
    }
  );

  FormEngine.ready = async function(): Promise<void> {
    const createReadyPromise = async function(): Promise<void> {
      if (formEngineIsReady) {
        return;
      }

      await new Promise<void>(resolve => FormEngine.formElement.addEventListener('typo3:form-engine:ready', () => resolve(), { once: true }));
    };

    return formEngineReadyPromise ?? (formEngineReadyPromise = createReadyPromise());
  };

  /**
   * Opens a popup window with the element browser (browser.php)
   *
   * @param {string} mode can be "db" or "file"
   * @param {string} fieldReference form field name reference
   * @param {string} allowedTypes allowed tables or file extensions
   * @param {string} disallowedTypes disallowed file extensions (for file mode)
   * @param {string} irreObjectId IRRE object identifier
   * @param {string} entryPoint the entry point, which should be expanded by default
   * @param {string} recordType record type of the record the field belongs to
   */
  FormEngine.openPopupWindow = function(
    mode: string,
    fieldReference: string,
    allowedTypes: string,
    disallowedTypes: string,
    irreObjectId: string,
    entryPoint: string,
    useEvents: false,
    recordType: string = '',
  ): ModalElement {
    const queryParams: Record<string, string> = {
      mode: mode,
    };
    if (fieldReference) {
      queryParams.fieldReference = fieldReference;
    }
    if (allowedTypes) {
      queryParams.allowedTypes = allowedTypes;
    }
    if (disallowedTypes) {
      queryParams.disallowedFileExtensions = disallowedTypes;
    }
    if (irreObjectId) {
      queryParams.irreObjectId = irreObjectId;
    }
    if (entryPoint) {
      if (mode === 'db') {
        queryParams.expandPage = entryPoint;
      } else {
        queryParams.expandFolder = entryPoint;
      }
    }
    if (recordType) {
      queryParams.recordType = recordType;
    }
    queryParams.useEvents = useEvents ? '1' : '0';
    return Modal.advanced({
      type: Modal.types.iframe,
      content: FormEngine.browserUrl + '&' + (new URLSearchParams(queryParams)).toString(),
      size: Modal.sizes.full
    });
  };

  /**
   * properly fills the select field from the popup window (element browser, link browser)
   * or from a multi-select (two selects side-by-side)
   * previously known as "setFormValueFromBrowseWin"
   *
   * @param {string} fieldName Formerly known as "fsetFormValueFromBrowseWinName" name of the field, like [tt_content][2387][header]
   * @param {string|number} value The value to fill in (could be an integer)
   * @param {string} label The visible name in the selector
   * @param {string} title The title when hovering over it
   * @param {string} exclusiveValues If the select field has exclusive options that are not combine-able
   * @param {HTMLOptionElement} optionEl The HTMLOptionElement object of the selected <option> tag
   */
  FormEngine.setSelectOptionFromExternalSource = function(
    fieldName: string,
    value: string,
    label: string,
    title: string,
    exclusiveValues: string[] = [],
    optionEl: HTMLOptionElement | undefined = undefined,
  ): void {
    let isMultiple = false;
    let isList = false;

    let fieldEl = FormEngine.getFieldElement(fieldName) as HTMLSelectElement | null;
    const originalFieldEl = fieldEl;

    if (originalFieldEl === null || value === '--div--' || originalFieldEl instanceof HTMLOptGroupElement) {
      return;
    }

    // Check if the form object has a "_list" element
    // The "_list" element exists for multiple selection select types
    const listFieldEl = FormEngine.getFieldElement(fieldName, '_list', true) as HTMLSelectElement | null;
    if (listFieldEl !== null) {
      fieldEl = listFieldEl;

      isMultiple = fieldEl.multiple && fieldEl.size !== 1;
      isList = true;
    }

    if (isMultiple || isList) {
      const availableFieldEl = FormEngine.getFieldElement(fieldName, '_avail') as HTMLSelectElement | null;
      if (availableFieldEl === null) {
        return;
      }

      // If multiple values are not allowed, clear anything that is in the control already
      if (!isMultiple) {
        for (const el of fieldEl!.querySelectorAll('option')) {
          const option: HTMLOptionElement | null = availableFieldEl.querySelector(selector`option[value="${el.value}"]`);
          if (option !== null) {
            option.classList.remove('hidden');
            option.disabled = false;
            FormEngine.enableOptGroup(option);
          }
        }
        fieldEl!.replaceChildren();
      }

      // Clear elements if exclusive values are found
      if (exclusiveValues.length > 0) {
        let reenableOptions = false;

        const currentOptions = fieldEl!.querySelectorAll('option');
        if (exclusiveValues.includes(value)) {
          // the new value is exclusive => remove all existing values
          fieldEl!.replaceChildren();
          reenableOptions = true;
        } else if (currentOptions.length === 1 && exclusiveValues.includes(currentOptions[0].value)) {
          // there is an old value, and it was exclusive => it has to be removed
          fieldEl!.replaceChildren();
          reenableOptions = true;
        }

        if (reenableOptions && typeof optionEl !== 'undefined') {
          optionEl.closest('select')!.querySelectorAll<HTMLOptionElement>('[disabled]').forEach(function (disabledOption) {
            disabledOption.classList.remove('hidden');
            disabledOption.disabled = false;
            FormEngine.enableOptGroup(disabledOption);
          });
        }
      }

      // Inserting the new element
      let addNewValue = true;

      // check if there is a "_mul" field (a field on the right) and if the field was already added
      const multipleFieldEl = FormEngine.getFieldElement(fieldName, '_mul', true) as HTMLInputElement | null;
      if (multipleFieldEl === null || Number(multipleFieldEl.value) === 0) {
        for (const existingOptionEl of fieldEl!.querySelectorAll('option')) {
          if (existingOptionEl.value === value) {
            addNewValue = false;
            break;
          }
        }

        // Respect TCA maxitems for list-like fields and prevent inserting
        // additional values once the client-side limit is reached.
        const maxItems = Number(fieldEl!.dataset.maxitems ?? 0);
        if (addNewValue && Number.isFinite(maxItems) && maxItems > 0 && fieldEl!.querySelectorAll('option').length >= maxItems) {
          addNewValue = false;
        }

        if (addNewValue && typeof optionEl !== 'undefined') {
          optionEl.classList.add('hidden');
          optionEl.disabled = true;
          // In case the disabled option was the last active option and is in an optGroup, also disable the optGroup
          const optGroup = <HTMLOptGroupElement>optionEl.parentElement;
          if (optGroup instanceof HTMLOptGroupElement
            && optGroup.querySelectorAll('option:not([disabled]):not([hidden]):not(.hidden)').length === 0
          ) {
            optGroup.disabled = true;
            optGroup.classList.add('hidden');
          }
        }
      }

      // element can be added
      if (addNewValue) {
        // finally add the option
        const option = document.createElement('option');
        option.value = value;
        option.title = title;
        option.text = label;
        fieldEl!.append(option);

        // set the hidden field
        FormEngine.updateHiddenFieldValueFromSelect(fieldEl, originalFieldEl);

        FormEngine.markFieldAsChanged(originalFieldEl);
        FormEngine.Validation.validateField(fieldEl!);
        FormEngine.Validation.validateField(availableFieldEl);
      }
      if (!addNewValue && Number(fieldEl!.dataset.maxitems ?? 0) > 0) {
        FormEngine.showMaxItemsReachedNotice(fieldEl);
      }

    } else {

      // The incoming value consists of the table name, an underscore and the uid
      // or just the uid
      // For a single selection field we need only the uid, so we extract it
      const pattern = /_(\d+)$/
        , result = value.toString().match(pattern);

      if (result != null) {
        value = result[1];
      }

      // Change the selected value
      fieldEl!.value = value;
      FormEngine.Validation.validateField(fieldEl!);
    }
  };

  /**
   * sets the value of the hidden field, from the select list, always executed after the select field was updated
   * previously known as global function setHiddenFromList()
   *
   * @param {HTMLElement} selectFieldEl the select field
   * @param {HTMLElement} originalFieldEl the hidden form field
   */
  FormEngine.updateHiddenFieldValueFromSelect = function(selectFieldEl: HTMLSelectElement, originalFieldEl: HTMLSelectElement): void {
    const selectedValues: string[] = Array.from(selectFieldEl.options).map((el) => el.value);

    // make a comma separated list, if it is a multi-select
    // set the values to the final hidden field
    originalFieldEl.value = selectedValues.join(',');
    originalFieldEl.dispatchEvent(new Event('change', { bubbles: true, cancelable: true }));

    // Allow the max-items notice to be shown again once the selection drops below the limit.
    const maxItems = Number(selectFieldEl.dataset.maxitems ?? 0);
    if (maxItems > 0 && selectFieldEl.options.length < maxItems) {
      selectFieldEl.dataset.maxitemsNoticeShown = '0';
    }
  };

  FormEngine.showMaxItemsReachedNotice = function(selectFieldEl: HTMLSelectElement): void {
    const maxItems = Number(selectFieldEl.dataset.maxitems ?? 0);
    if (!Number.isFinite(maxItems) || maxItems <= 0) {
      return;
    }
    if (selectFieldEl.dataset.maxitemsNoticeShown === '1') {
      return;
    }

    const message = maxItems === 1
      ? coreCoreLabels.get('labels.maxItemsReached.single')
      : coreCoreLabels.get('labels.maxItemsReached.multiple', {
        '0': maxItems.toString(),
      });
    Notification.info(coreCoreLabels.get('labels.maxItemsReached.title'), message);
    selectFieldEl.dataset.maxitemsNoticeShown = '1';
  };

  /**
   * Attaches an item count badge web component to a field that carries item
   * count validation rules (minitems/maxitems). This works generically for all
   * field types emitting `data-formengine-validation-rules`, including custom
   * fields provided by extensions.
   */
  FormEngine.attachItemCountBadge = function(fieldEl: HTMLElement): void {
    if (fieldEl.dataset.itemcountBadgeInitialized === '1') {
      return;
    }

    const { minItems, maxItems } = parseItemCountLimits(fieldEl);
    if (minItems <= 0 && maxItems <= 0) {
      return;
    }

    const container = (fieldEl.closest('.t3js-formengine-field-item') ?? fieldEl.closest('fieldset'));
    if (container === null) {
      return;
    }

    fieldEl.dataset.itemcountBadgeInitialized = '1';
    const badge = document.createElement('typo3-backend-formengine-item-count');
    badge.field = fieldEl;
    container.appendChild(badge);
  };

  FormEngine.initializeItemCountBadges = function(): void {
    FormEngine.formElement.querySelectorAll('[data-formengine-validation-rules]').forEach((fieldEl: Element): void => {
      FormEngine.attachItemCountBadge(fieldEl as HTMLElement);
    });
  };

  /**
   * Returns the field DOM element of the current form, can also be used to
   * request an alternative field like "_list", "_avail" or "_mul"
   *
   * @param {String} fieldName the name of the field (<input name="fieldName">)
   * @param {String} appendix optional
   * @param {Boolean} noFallback if set, then the appendix element is returned no matter if it exists or not
   */
  FormEngine.getFieldElement = function(fieldName: string, appendix?: string, noFallback?: boolean): HTMLElement | null {
    // if an appendix is set, return the field with the appendix (like _mul or _list)
    if (appendix) {
      let appendixFieldEl: HTMLElement | null;
      switch (appendix) {
        case '_list':
          appendixFieldEl = FormEngine.formElement.querySelector(selector`:is(input, select, textarea)[data-formengine-input-name="${fieldName}"]:not([type=hidden])`);
          break;
        case '_avail':
          appendixFieldEl = FormEngine.formElement.querySelector(selector`:is(input, select, textarea)[data-relatedfieldname="${fieldName}"]`);
          break;
        case '_mul':
          appendixFieldEl = FormEngine.formElement.querySelector(selector`input[type=hidden][data-formengine-input-name="${fieldName}"]`);
          break;
        default:
          appendixFieldEl = null;
          break;
      }
      if (appendixFieldEl !== null || noFallback === true) {
        return appendixFieldEl;
      }
    }

    const fieldEl = FormEngine.formElement.elements.namedItem(fieldName);
    return fieldEl instanceof HTMLElement ? fieldEl : null;
  };

  FormEngine.delegatesInitialized = false;

  /**
   * Initialize global event delegates for all form engine relevant tasks.
   * This function only needs to be called once on page load,
   * as it using deferrer methods only
   */
  FormEngine.initializeDelegates = function() {
    if (FormEngine.delegatesInitialized) {
      return;
    }
    new RegularEvent('click', (e: Event): void => {
      e.preventDefault();
      FormEngine.preventExitIfNotSaved(
        FormEngine.preventExitIfNotSavedCallback
      );
    }).delegateTo(document, '.t3js-editform-close');

    new RegularEvent('click', (e: Event): void => {
      e.preventDefault();
      FormEngine.previewAction(e, FormEngine.previewActionCallback);
    }).delegateTo(document, '.t3js-editform-view');

    new RegularEvent('click', (e: Event): void => {
      e.preventDefault();
      FormEngine.newAction(e, FormEngine.newActionCallback);
    }).delegateTo(document, '.t3js-editform-new');

    new RegularEvent('click', (e: Event): void => {
      e.preventDefault();
      FormEngine.duplicateAction(e, FormEngine.duplicateActionCallback);
    }).delegateTo(document, '.t3js-editform-duplicate');

    new RegularEvent('click', (e: Event): void => {
      e.preventDefault();
      FormEngine.deleteAction(e, FormEngine.deleteActionCallback);
    }).delegateTo(document, '.t3js-editform-delete-record');

    new RegularEvent('change', (event: Event, target: HTMLInputElement): void => {
      target.closest('.t3js-formengine-field-item')!.classList.toggle('disabled');
    }).delegateTo(document, '.t3-form-field-eval-null-checkbox input[type="checkbox"]');

    new RegularEvent('change', (event: Event, target: HTMLInputElement): void => {
      FormEngine.toggleCheckboxField(target);
      FormEngine.markFieldAsChanged(target);
    }).delegateTo(document, '.t3js-form-field-eval-null-placeholder-checkbox input[type="checkbox"]');

    new RegularEvent('click', (e: Event, target: HTMLElement): void => {
      e.preventDefault();
      e.stopPropagation();

      const mode = target.dataset.mode;
      const fieldReference = target.dataset.fieldReference ?? '';
      const allowedTypes = target.dataset.allowedTypes ?? '';
      const disallowedTypes = target.dataset.disallowedTypes ?? '';
      const irreObjectId = target.dataset.irreObjectId ?? '';
      const entryPoint = target.dataset.entryPoint;
      const useEvents = target.dataset.useEvents === 'true';
      const recordType = target.dataset.recordType ?? '';

      const modal = FormEngine.openPopupWindow(mode, fieldReference, allowedTypes, disallowedTypes, irreObjectId, entryPoint, useEvents, recordType);

      if (useEvents) {
        modal.addEventListener('typo3:element-browser:message', (e: CustomEvent<ElementBrowserMessage>) => {
          const { actionName, close } = e.detail;
          if (actionName === 'typo3:elementBrowser:elementAdded') {
            const { fieldName, value, label } = e.detail as ElementBrowserElementAddedMessage;
            FormEngine.setSelectOptionFromExternalSource(fieldName, value, label || value, label || value);
          }
          if (close) {
            modal.hideModal();
            target.focus();
          }
        });
      }
    }).delegateTo(document, '.t3js-element-browser');

    new RegularEvent('click', (evt: Event, target: HTMLElement): void => {
      const items = JSON.parse(target.dataset.formengineFieldChangeItems ?? '');
      FormEngine.processOnFieldChange(items, evt);
    }).delegateTo(document, '[data-formengine-field-change-event="click"]');

    new RegularEvent('change', (evt: Event, target: HTMLElement): void => {
      const items = JSON.parse(target.dataset.formengineFieldChangeItems ?? '');
      FormEngine.processOnFieldChange(items, evt);
    }).delegateTo(document, '[data-formengine-field-change-event="change"]');

    window.addEventListener('message', FormEngine.handlePostMessage);

    FormEngine.delegatesInitialized = true;
  };

  /**
   * Initialize events for all form engine relevant tasks.
   */
  FormEngine.initializeEvents = function() {
    if (topWindow.TYPO3 && typeof topWindow.TYPO3.Backend !== 'undefined') {
      // @todo: The consumer scope attachment is actually not needed
      // in page wizard and context panel (which currently uses it own handling).
      // This needs to be streamlined.
      topWindow.TYPO3.Backend.consumerScope.attach(FormEngine);
      window.addEventListener('pagehide', () => topWindow.TYPO3.Backend.consumerScope.detach(FormEngine), { once: true });
    }
  };

  FormEngine.consume = function(interactionRequest: TriggerRequest): Promise<void> {
    if (!interactionRequest) {
      // @todo better return a rejected promise
      throw new BackendExceptionModule.BackendException('No interaction request given', 1496589980);
    }

    const isConcerned = interactionRequest.concernsTypes(FormEngine.consumeTypes);
    const outerMostRequest = interactionRequest.outerMostRequest;
    const promise = new Promise<void>((resolve, reject) => {
      if (isConcerned) {
        FormEngine.interactionRequestMap.attachFor(outerMostRequest, { resolve, reject });
      }
    });

    if (isConcerned) {
      // resolve or reject with previous user choice
      if (outerMostRequest.isProcessed()) {
        handleConsumeResponse(
          outerMostRequest,
          outerMostRequest.getProcessedData().response
        );
      // show confirmation dialog
      } else if (FormEngine.hasChange() || FormEngine.isNew()) {
        FormEngine.preventExitIfNotSaved(function(response: boolean) {
          outerMostRequest.setProcessedData(
            { response: response }
          );
          handleConsumeResponse(outerMostRequest, response);
        });
      // resolve directly
      } else {
        FormEngine.interactionRequestMap.resolveFor(outerMostRequest);
      }
    }

    return promise;
  };

  FormEngine.handlePostMessage = function (e: MessageEvent) {
    if (!MessageUtility.MessageUtility.verifyOrigin(e.origin)) {
      throw new Error('Denied message sent by ' + e.origin);
    }

    if (e.data.actionName === 'typo3:elementBrowser:elementAdded') {
      if (typeof e.data.fieldName === 'undefined') {
        throw new Error('fieldName not defined in message');
      }

      if (typeof e.data.value === 'undefined') {
        throw new Error('value not defined in message');
      }

      const label = e.data.label || e.data.value;
      const title = e.data.title || label;
      const exclusiveValues = Utility.trimExplode(',', e.data?.exclusiveValues ?? '');

      FormEngine.setSelectOptionFromExternalSource(e.data.fieldName, e.data.value, label, title, exclusiveValues);
    }
  };

  /**
   * Initializes the remaining character views based on the fields' maxlength attribute
   */
  FormEngine.initializeRemainingCharacterViews = function() {
    // all fields with a "maxlength" attribute
    const elementsWithMaxLengths: NodeListOf<HTMLInputElement|HTMLTextAreaElement> = document.querySelectorAll('[maxlength]:not([data-input-type="datetimepicker"]):not(.t3js-color-picker)');
    elementsWithMaxLengths.forEach((element): void => {
      const fieldItem = element.closest('.t3js-formengine-field-item');
      if (fieldItem !== null && fieldItem.querySelector('typo3-backend-formengine-char-counter') === null) {
        const charCounterElement = document.createElement('typo3-backend-formengine-char-counter');
        charCounterElement.setAttribute('target', `[data-formengine-input-name="${selector`${element.dataset.formengineInputName ?? ''}`}"]`);
        fieldItem.append(charCounterElement);
      }
    });
  };

  /**
   * Initializes the left character count needed to reach the minimum value based on the field's minlength attribute
   */
  FormEngine.initializeMinimumCharactersLeftViews = function () {
    const addOrUpdateCounter = (minCharacterCountLeft: string, event: Event) => {
      const parent = (event.currentTarget as HTMLInputElement).closest('.t3js-formengine-field-item')!;
      const counter = parent.querySelector('.t3js-charcounter-min');
      const labelValue = coreCoreLabels.get('labels.remainingCharacters', {
        '0': minCharacterCountLeft
      });
      if (counter) {
        counter.querySelector('span')!.innerHTML = labelValue;
      } else {
        const counter = document.createElement('div');
        counter.classList.add('t3js-charcounter-min');
        const label = document.createElement('span');
        label.classList.add('badge', 'badge-danger');
        label.innerHTML = labelValue;
        counter.append(label);
        let wrapper = parent.querySelector('.t3js-charcounter-wrapper');
        if (!wrapper) {
          wrapper = document.createElement('div');
          wrapper.classList.add('t3js-charcounter-wrapper');
          parent.append(wrapper);
        }
        wrapper.prepend(counter);
      }
    };
    const removeCounter = (event: Event) => {
      const parent = (event.currentTarget as HTMLInputElement).closest('.t3js-formengine-field-item');
      const counter = parent!.querySelector('.t3js-charcounter-min');
      if (counter) {
        counter.remove();
      }
    };

    const minlengthElements = document.querySelectorAll<HTMLInputElement|HTMLTextAreaElement>('[minlength]:not([data-input-type="datetimepicker"]):not(.t3js-charcounter-min-initialized)');
    minlengthElements.forEach((field) => {
      field.addEventListener('focus', (event) => {
        const minCharacterCountLeft = FormEngine.getMinCharacterLeftCount(field);
        if (minCharacterCountLeft > 0) {
          addOrUpdateCounter(minCharacterCountLeft, event);
        }
      });

      field.addEventListener('blur', removeCounter);

      field.addEventListener('keyup', (event) => {
        const minCharacterCountLeft = FormEngine.getMinCharacterLeftCount(field);
        if (minCharacterCountLeft > 0) {
          addOrUpdateCounter(minCharacterCountLeft, event);
        } else {
          removeCounter(event);
        }
      });
    });
  };

  /**
   * Get the properties required for proper rendering of the character counter
   *
   * @param {HTMLElement} field
   * @returns number
   */
  FormEngine.getMinCharacterLeftCount = function (field: HTMLInputElement|HTMLTextAreaElement) {
    const text = field.value;
    const minlength = field.minLength;
    const currentFieldLength = text.length;

    // minLength doesn't care about empty fields.
    if (currentFieldLength === 0) {
      return 0;
    }

    const numberOfLineBreaks = (text.match(/\n/g) || []).length; // count line breaks
    const minimumCharactersLeft = minlength - currentFieldLength - numberOfLineBreaks;

    return minimumCharactersLeft;
  };

  /**
   * Initialize input / text field "null" checkbox CSS overlay if no placeholder is set.
   */
  FormEngine.initializeNullNoPlaceholderCheckboxes = function(): void {
    document.querySelectorAll<HTMLElement>('.t3-form-field-eval-null-checkbox').forEach((el) => {
      // Add disabled class to "t3js-formengine-field-item" if the null checkbox is NOT set,
      // This activates a CSS overlay "disabling" the input field and everything around.
      const checkbox = el.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
      const fieldItem = el.closest('.t3js-formengine-field-item')!;
      if (!checkbox.checked) {
        fieldItem.classList.add('disabled');
      }
    });
  };

  /**
   * Initialize input / text field "null" checkbox placeholder / real field if placeholder is set.
   */
  FormEngine.initializeNullWithPlaceholderCheckboxes = function(): void {
    document.querySelectorAll<HTMLElement>('.t3js-form-field-eval-null-placeholder-checkbox').forEach((el) => {
      FormEngine.toggleCheckboxField(el.querySelector('input[type="checkbox"]'), false);
    });
  };

  /**
   * Set initial state of both div's (one containing actual field, other containing placeholder field)
   * depending on whether checkbox is checked or not
   */
  FormEngine.toggleCheckboxField = function(checkbox: HTMLInputElement, triggerFocusWhenChecked: boolean = true): void {
    const item = checkbox.closest('.t3js-formengine-field-item')!;
    const placeholder = item.querySelector<HTMLElement>('.t3js-formengine-placeholder-placeholder')!;
    const formFieldWrapper = item.querySelector<HTMLElement>('.t3js-formengine-placeholder-formfield')!;

    if (checkbox.checked) {
      placeholder.hidden = true;
      formFieldWrapper.hidden = false;
      if (triggerFocusWhenChecked) {
        (formFieldWrapper.querySelector<HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement>('input,select,textarea'))?.focus();
      }
    } else {
      placeholder.hidden = false;
      formFieldWrapper.hidden = true;
    }
  };

  /**
   * This is the main function that is called on page load, but also after elements are asynchronously
   * called e.g. after inline elements are loaded, or a new flexform section is added.
   * Use this function in your extension like this "TYPO3.FormEngine.initialize()"
   * if you add new fields dynamically.
   */
  FormEngine.reinitialize = function(): void {
    // Apply "close" button to all input / datetime fields
    const clearables = document.querySelectorAll<HTMLInputElement>('.t3js-clearable');
    if (clearables.length > 0) {
      import('@typo3/backend/input/clearable').then(function() {
        clearables.forEach(clearableField => clearableField.clearable());
      });
    }

    FormEngine.initializeNullNoPlaceholderCheckboxes();
    FormEngine.initializeNullWithPlaceholderCheckboxes();
    FormEngine.initializeLocalizationStateSelector();
    FormEngine.initializeMinimumCharactersLeftViews();
    FormEngine.initializeRemainingCharacterViews();
    FormEngine.initializeItemCountBadges();
  };

  /**
   * Disable the input field on load if localization state selector is set to "parent" or "source"
   */
  FormEngine.initializeLocalizationStateSelector = function(): void {
    document.querySelectorAll<HTMLElement>('.t3js-l10n-state-container').forEach((el) => {
      const input = el.closest('.t3js-formengine-field-item')?.querySelector<HTMLInputElement>('[data-formengine-input-name]');
      if (input === undefined || input === null) {
        return;
      }
      const currentState = (el.querySelector<HTMLInputElement>('input[type="radio"]:checked'))?.value;
      if (currentState === undefined) {
        console.warn('The localization state of the field ' + input.dataset.formengineInputName + ' cannot be determined. This smells like a DataHandler bug.');
      }
      if (currentState === 'parent' || currentState === 'source') {
        input.disabled = true;
      }
    });
  };

  /**
   * @return {boolean}
   */
  FormEngine.hasChange = function(): boolean {
    const formElementChanges = document.querySelector(selector`form[name="${FormEngine.formName}"] .has-change`) !== null;
    const inlineRecordChanges = document.querySelector('[name^="data["].has-change') !== null;
    return formElementChanges || inlineRecordChanges;
  };

  /**
   * @return {boolean}
   */
  FormEngine.isNew = function(): boolean {
    return (document.querySelector('form[name="' + FormEngine.formName + '"] .typo3-TCEforms.is-new') !== null);
  };

  /**
   * Helper function to mark a field as changed.
   */
  FormEngine.markFieldAsChanged = function (field: FormEngineFieldElement): void {
    field.classList.add(FormEngineValidation.changeClass);
    const fieldLabel = field.closest('.t3js-formengine-palette-field')?.querySelector<HTMLElement>('.t3js-formengine-label');
    if (fieldLabel !== null && fieldLabel !== undefined) {
      fieldLabel.classList.add(FormEngineValidation.changeClass);
      FormEngineValidation.updateLabelTitle(fieldLabel);
    }
  };

  /**
   * @param {boolean} response
   */
  FormEngine.preventExitIfNotSavedCallback = (): void => {
    FormEngine.closeDocument();
  };

  /**
   * Show modal to confirm following a clicked link to confirm leaving the document without saving
   *
   * @param {String} href
   * @returns {Boolean}
   */
  FormEngine.preventFollowLinkIfNotSaved = function(href: string): boolean {
    FormEngine.preventExitIfNotSaved(
      function () {
        window.location.href = href;
      }
    );
    return false;
  };

  /**
   * Show modal to confirm closing the document without saving.
   *
   * @param {Function} callback
   */
  FormEngine.preventExitIfNotSaved = function(callback: (response: boolean) => void): void {
    callback = callback || FormEngine.preventExitIfNotSavedCallback;

    if (FormEngine.hasChange() || FormEngine.isNew()) {
      const title = backendAltDocLabels.get('label.confirm.close_without_save.title');
      const content = backendAltDocLabels.get('label.confirm.close_without_save.content');
      const buttons: Array<{text: string, btnClass: string, name: string, active?: boolean}> = [
        {
          text: backendAltDocLabels.get('buttons.confirm.close_without_save.no'),
          btnClass: 'btn-default',
          name: 'no'
        },
        {
          text: backendAltDocLabels.get('buttons.confirm.close_without_save.yes'),
          btnClass: 'btn-default',
          name: 'yes'
        }
      ];
      if (document.querySelector('.has-error') === null) {
        buttons.push({
          text: backendAltDocLabels.get('buttons.confirm.save_and_close'),
          btnClass: 'btn-primary',
          name: 'save',
          active: true
        });
      }

      const modal = Modal.confirm(title, content, Severity.warning, buttons);
      modal.addEventListener('button.clicked', function(e: Event) {
        if ((e.target as HTMLButtonElement).name === 'no') {
          modal.hideModal();
        } else if ((e.target as HTMLButtonElement).name === 'yes') {
          modal.hideModal();
          callback.call(null, true);
        } else if ((e.target as HTMLButtonElement).name === 'save') {
          modal.hideModal();
          FormEngine.saveAndCloseDocument();
        }
      });
    } else {
      callback.call(null, true);
    }
  };

  /**
   * Show modal to confirm following a "+ add related record" (fieldControl.addRecord)
   * link whose OWN record is itself still new/unsaved. Since Wizard/AddController
   * can only link a newly created record back into an already-persisted uid,
   * discarding here means abandoning the whole attempt (closing the document,
   * same as preventExitIfNotSavedCallback) rather than following through to
   * create an orphaned record that could never be linked back anyway. The
   * only way to actually continue to the add-record wizard is "save first".
   *
   * @param {Object.<string, string>} addRecordParams
   * @returns {Boolean}
   */
  FormEngine.preventFollowAddRecordLinkIfNotSaved = function(addRecordParams: {[key: string]: string}): boolean {
    const title = backendAltDocLabels.get('label.confirm.add_record_unsaved_parent.title');
    const content = backendAltDocLabels.get('label.confirm.add_record_unsaved_parent.content');
    const buttons: Array<{text: string, btnClass: string, name: string, active?: boolean}> = [
      {
        text: backendAltDocLabels.get('buttons.confirm.close_without_save.no'),
        btnClass: 'btn-default',
        name: 'no'
      },
      {
        text: backendAltDocLabels.get('buttons.confirm.close_without_save.yes'),
        btnClass: 'btn-default',
        name: 'yes'
      }
    ];
    if (document.querySelector('.has-error') === null) {
      buttons.push({
        text: backendAltDocLabels.get('buttons.confirm.add_record_unsaved_parent.save'),
        btnClass: 'btn-primary',
        name: 'save',
        active: true
      });
    }

    const modal = Modal.confirm(title, content, Severity.warning, buttons);
    modal.addEventListener('button.clicked', function(e: Event) {
      modal.hideModal();
      const name = (e.target as HTMLButtonElement).name;
      if (name === 'yes') {
        FormEngine.closeDocument();
      } else if (name === 'save') {
        FormEngine.saveAndContinueToAddRecord(addRecordParams);
      }
    });
    return false;
  };

  /**
   * Saves the current document, then (server-side, once the record this
   * addRecordParams.originalUid placeholder was saved under is known)
   * redirects on to Wizard/AddController for the field identified by
   * addRecordParams, see FormAction::savedokaddrecord() /
   * EditDocumentController::processData().
   *
   * @param {Object.<string, string>} addRecordParams
   */
  FormEngine.saveAndContinueToAddRecord = function(addRecordParams: {[key: string]: string}): void {
    Object.keys(addRecordParams).forEach((key: string): void => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'addRecordAfterSave[' + key + ']';
      input.value = addRecordParams[key];
      FormEngine.formElement.append(input);
    });
    FormEngine.formElement.append(createActionInput(FormAction.saveAndAddRecord));
    // Submitted as a regular save on top: "_savedokaddrecord" is only understood by
    // EditDocumentController, while other hosts of FormEngine forms (site configuration,
    // constant editor, ...) test "_savedok" literally. Without it, such a form would
    // neither save nor create anything and silently discard the submitted data.
    submitFormWithAction(FormAction.save);
  };

  /**
   * Show modal to confirm closing the document without saving
   */
  FormEngine.preventSaveIfHasErrors = function(): boolean {
    if (document.querySelector('.has-error') !== null) {
      const title = backendAltDocLabels.get('label.alert.save_with_error.title');
      const content = backendAltDocLabels.get('label.alert.save_with_error.content');
      const modal = Modal.confirm(title, content, Severity.error, [
        {
          text: backendAltDocLabels.get('buttons.alert.save_with_error.ok'),
          btnClass: 'btn-danger',
          name: 'ok'
        }
      ]);
      modal.addEventListener('button.clicked', function(e: Event) {
        if ((e.target as HTMLButtonElement).name === 'ok') {
          modal.hideModal();
        }
      });
      return false;
    }
    return true;
  };

  /**
   * @param {OnFieldChangeItem[]} items
   * @param {Event|null|undefined} evt
   */
  FormEngine.processOnFieldChange = function(items: Array<OnFieldChangeItem>, evt?: Event|null) {
    items.forEach((item) => {
      const handler = onFieldChangeHandlers.get(item.name);
      if (handler instanceof Function) {
        handler.call(null, (item.data || null) as never, evt ?? undefined);
      }
    });
  };

  FormEngine.registerOnFieldChangeHandler = function(name: string, handler: OnChangeFieldHandlerCallback): void {
    if (onFieldChangeHandlers.has(name)) {
      console.warn('Handler for onFieldChange name `' + name + '` has been overridden.');
    }
    onFieldChangeHandlers.set(name, handler);
  };

  FormEngine.closeModalsRecursive = function() {
    if (typeof Modal.currentModal !== 'undefined' && Modal.currentModal !== null) {
      Modal.currentModal.addEventListener('typo3-modal-hidden', function () {
        FormEngine.closeModalsRecursive();
      });
      Modal.currentModal.hideModal();
    }
  };

  /**
   * Releases the doc header button bar, which is rendered "inert" as long as the
   * ui block is shown, to prevent unintended operations while FormEngine is loading.
   * Called after FormEngine initialization is complete.
   *
   * The block is applied to the button bar as a whole, never to the single buttons,
   * so that the disabled state of individual buttons remains untouched.
   */
  FormEngine.enableDocHeaderButtons = function(): void {
    const docHeaderBar = document.querySelector('.t3js-module-docheader-buttons');
    if (!docHeaderBar) {
      return;
    }

    docHeaderBar.removeAttribute('inert');
    docHeaderBar.removeAttribute('aria-busy');
  };

  const createActionInput = (name: string): HTMLInputElement => {
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = name;
    actionInput.value = '1';
    return actionInput;
  };

  /**
   * Preview action
   *
   * When there are changes:
   * Will take action based on local storage preset
   * If preset is not available, a modal will open
   *
   * @param {Event} event
   * @param {Function} callback
   */
  FormEngine.previewAction = function(event: Event, callback: PreviewActionCallback): void {
    callback = callback || FormEngine.previewActionCallback;

    const previewUrl = (event.target as HTMLAnchorElement).href;
    const isNew = ('isNew' in (event.target as HTMLAnchorElement).dataset);
    const actionElement = createActionInput(FormAction.saveAndView);
    if (FormEngine.hasChange() || FormEngine.isNew()) {
      FormEngine.showPreviewModal(previewUrl, isNew, actionElement, callback);
    } else {
      FormEngine.formElement.append(actionElement);
      window.open('', 'newTYPO3frontendWindow');
      FormEngine.formElement.submit();
    }
  };

  /**
   * The callback for the preview action
   *
   * @param {string} modalButtonName
   * @param {string} previewUrl
   * @param {HTMLInputElement} actionElement
   */
  FormEngine.previewActionCallback = function(modalButtonName: string, previewUrl: string, actionElement: HTMLInputElement): void {
    Modal.dismiss();
    switch(modalButtonName) {
      case 'discard':
        const previewWin = window.open(previewUrl, 'newTYPO3frontendWindow');
        previewWin!.focus();

        if (Utility.urlsPointToSameServerSideResource(previewWin!.location.href, previewUrl)) {
          previewWin!.location.reload();
        }
        break;
      case 'save':
        FormEngine.formElement.append(actionElement);
        window.open('', 'newTYPO3frontendWindow');
        FormEngine.saveDocument();
        break;
      default:
        break;
    }
  };

  /**
   * Show the preview modal
   *
   * @param {string} previewUrl
   * @param {bool} isNew
   * @param {HTMLInputElement} actionElement
   * @param {Function} callback
   */
  FormEngine.showPreviewModal = function(previewUrl: string, isNew: boolean, actionElement: HTMLInputElement, callback: PreviewActionCallback): void {
    const title = backendAltDocLabels.get('label.confirm.view_record_changed.title');
    const modalCancelButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.view_record_changed.cancel'),
      btnClass: 'btn-default',
      name: 'cancel'
    };
    const modaldismissViewButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.view_record_changed.no-save'),
      btnClass: 'btn-default',
      name: 'discard'
    };
    const modalsaveViewButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.view_record_changed.save'),
      btnClass: 'btn-primary',
      name: 'save',
      active: true
    };
    let modalButtons = [];
    let contentStrings = [];
    if (isNew) {
      if (!FormEngine.Validation.isValid()) {
        FormEngine.Validation.showErrorModal();
        return;
      }
      modalButtons = [
        modalCancelButtonConfiguration,
        modalsaveViewButtonConfiguration
      ];
      contentStrings = [
        backendAltDocLabels.get('label.confirm.view_record_changed.content.is-new-page')
      ];
    } else {
      modalButtons = [
        modalCancelButtonConfiguration,
        modaldismissViewButtonConfiguration,
      ];
      contentStrings = [
        backendAltDocLabels.get('label.confirm.view_record_changed.content')
      ];
      if (FormEngine.Validation.isValid()) {
        modalButtons.push(modalsaveViewButtonConfiguration);
      } else {
        contentStrings.push(
          backendAltDocLabels.get('label.confirm.view_record_changed.invalid_form')
        );
      }
    }
    const contentElement = document.createElement('p');
    contentStrings.forEach((item, i): void => {
      contentElement.append(item);
      if (i !== contentStrings.length - 1) {
        contentElement.append(document.createElement('br'));
      }
    });
    const modal = Modal.confirm(title, contentElement, Severity.info, modalButtons);
    modal.addEventListener('button.clicked', function (event: Event) {
      callback((event.target as HTMLButtonElement).name, previewUrl, actionElement, modal);
    });
  };

  /**
   * New action
   *
   * When there are changes:
   * Will take action based on local storage preset
   * If preset is not available, a modal will open
   *
   * @param {Event} event
   * @param {Function} callback
   */
  FormEngine.newAction = function(event: Event, callback: NewActionCallback): void {
    callback = callback || FormEngine.newActionCallback;

    const actionElement = createActionInput(FormAction.saveAndNew);
    const isNew = ('isNew' in (event.target as HTMLElement).dataset);
    if (FormEngine.hasChange() || FormEngine.isNew()) {
      FormEngine.showNewModal(isNew, actionElement, callback);
    } else {
      FormEngine.formElement.append(actionElement);
      FormEngine.formElement.submit();
    }
  };

  /**
   * The callback for the preview action
   *
   * @param {string} modalButtonName
   * @param {HTMLInputElement} actionElement
   */
  FormEngine.newActionCallback = function(modalButtonName: string, actionElement: HTMLInputElement): void {
    Modal.dismiss();
    switch(modalButtonName) {
      case 'no':
        FormEngine.formElement.append(actionElement);
        FormEngine.formElement.submit();
        break;
      case 'yes':
        FormEngine.formElement.append(actionElement);
        FormEngine.saveDocument();
        break;
      default:
        break;
    }
  };

  /**
   * Show the new modal
   *
   * @param {bool} isNew
   * @param {HTMLInputElement} actionElement
   * @param {Function} callback
   */
  FormEngine.showNewModal = function(isNew: boolean, actionElement: HTMLInputElement, callback: NewActionCallback): void {
    const title = backendAltDocLabels.get('label.confirm.new_record_changed.title');
    const content = backendAltDocLabels.get('label.confirm.new_record_changed.content');
    let modalButtons = [];
    const modalCancelButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.new_record_changed.cancel'),
      btnClass: 'btn-default',
      name: 'cancel'
    };
    const modalNoButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.new_record_changed.no'),
      btnClass: 'btn-default',
      name: 'no'
    };
    const modalYesButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.new_record_changed.yes'),
      btnClass: 'btn-primary',
      name: 'yes',
      active: true
    };
    if (isNew) {
      modalButtons = [
        modalCancelButtonConfiguration,
        modalYesButtonConfiguration
      ];
    } else {
      modalButtons = [
        modalCancelButtonConfiguration,
        modalNoButtonConfiguration,
        modalYesButtonConfiguration
      ];
    }
    const modal = Modal.confirm(title, content, Severity.info, modalButtons);
    modal.addEventListener('button.clicked', function (event: Event) {
      callback((event.target as HTMLButtonElement).name, actionElement);
    });
  };

  /**
   * Duplicate action
   *
   * When there are changes:
   * Will take action based on local storage preset
   * If preset is not available, a modal will open
   */
  FormEngine.duplicateAction = function(event: Event, callback: DuplicateActionCallback): void {
    callback = callback || FormEngine.duplicateActionCallback;

    const actionElement = createActionInput(FormAction.duplicate);
    const isNew = ('isNew' in (event.target as HTMLElement).dataset);
    if (FormEngine.hasChange() || FormEngine.isNew()) {
      FormEngine.showDuplicateModal(isNew, actionElement, callback);
    } else {
      FormEngine.formElement.append(actionElement);
      FormEngine.formElement.submit();
    }
  };

  /**
   * The callback for the duplicate action
   *
   * @param {string} modalButtonName
   * @param {HTMLInputElement} actionElement
   */
  FormEngine.duplicateActionCallback = function(modalButtonName: string, actionElement: HTMLInputElement): void {
    Modal.dismiss();
    switch(modalButtonName) {
      case 'no':
        FormEngine.formElement.append(actionElement);
        FormEngine.formElement.submit();
        break;
      case 'yes':
        FormEngine.formElement.append(actionElement);
        FormEngine.saveDocument();
        break;
      default:
        break;
    }
  };

  FormEngine.showDuplicateModal = function(isNew: boolean, actionElement: HTMLInputElement, callback: DuplicateActionCallback): void {
    const title = backendAltDocLabels.get('label.confirm.duplicate_record_changed.title');
    const content = (
      backendAltDocLabels.get('label.confirm.duplicate_record_changed.content')
    );
    let modalButtons = [];
    const modalCancelButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.duplicate_record_changed.cancel'),
      btnClass: 'btn-default',
      name: 'cancel'
    };
    const modalDismissDuplicateButtonConfiguration = {
      text: backendAltDocLabels.get('button.confirm.duplicate_record_changed.no'),
      btnClass: 'btn-default',
      name: 'no'
    };
    const modalSaveDuplicateButtonConfiguration = {
      text: backendAltDocLabels.get('buttons.confirm.duplicate_record_changed.yes'),
      btnClass: 'btn-primary',
      name: 'yes',
      active: true
    };
    if (isNew) {
      modalButtons = [
        modalCancelButtonConfiguration,
        modalSaveDuplicateButtonConfiguration
      ];
    } else {
      modalButtons = [
        modalCancelButtonConfiguration,
        modalDismissDuplicateButtonConfiguration,
        modalSaveDuplicateButtonConfiguration
      ];
    }
    const modal = Modal.confirm(title, content, Severity.info, modalButtons);
    modal.addEventListener('button.clicked', function (event: Event) {
      callback((event.target as HTMLButtonElement).name, actionElement);
    });
  };

  /**
   * Delete action
   *
   * When there are changes:
   * Will take action based on local storage preset
   * If preset is not available, a modal will open
   */
  FormEngine.deleteAction = function(event: Event, callback: DeleteActionCallback): void {
    callback = callback || FormEngine.deleteActionCallback;

    const anchorElement = (event.target as HTMLElement).closest('.t3js-editform-delete-record');

    FormEngine.showDeleteModal(anchorElement, callback);
  };

  /**
   * The callback for the delete action
   *
   * @param {string} modalButtonName
   * @param {HTMLAnchorElement} anchorElement
   */
  FormEngine.deleteActionCallback = function(modalButtonName: string, anchorElement: HTMLAnchorElement): void {
    Modal.dismiss();
    if (modalButtonName === 'yes') {
      FormEngine.invokeRecordDeletion(anchorElement);
    }
  };

  /**
   * Show the delete modal
   *
   * @param {HTMLAnchorElement} anchorElement
   * @param {Function} callback
   */
  FormEngine.showDeleteModal = function(anchorElement: HTMLAnchorElement, callback: DeleteActionCallback): void {
    const title = backendAltDocLabels.get('label.confirm.delete_record.title');
    let content = backendAltDocLabels.get('label.confirm.delete_record.content', [anchorElement.dataset.recordInfo ?? '']);

    if (anchorElement.dataset.referenceCountMessage) {
      content += '\n' + anchorElement.dataset.referenceCountMessage;
    }

    if (anchorElement.dataset.translationCountMessage) {
      content += '\n' + anchorElement.dataset.translationCountMessage;
    }

    const severity = Severity.fromValue(anchorElement.dataset.severity);
    const modal = Modal.confirm(title, content, severity, [
      {
        text: backendAltDocLabels.get('buttons.confirm.delete_record.no'),
        btnClass: 'btn-default',
        name: 'no'
      },
      {
        text: backendAltDocLabels.get('buttons.confirm.delete_record.yes'),
        btnClass: 'btn-' + Severity.getCssClass(severity),
        name: 'yes',
        active: true
      }
    ]);
    modal.addEventListener('button.clicked', function (event: Event) {
      callback((event.target as HTMLButtonElement).name, anchorElement);
    });
  };

  /**
   * In case the given option is a child of a disabled optGroup, enable the optGroup
   */
  FormEngine.enableOptGroup = function (option: HTMLOptionElement): void {
    const optGroup = <HTMLOptGroupElement>option.parentElement;
    if (optGroup instanceof HTMLOptGroupElement && optGroup.querySelectorAll('option:not([hidden]):not([disabled]):not(.hidden)').length) {
      optGroup.hidden = false;
      optGroup.disabled = false;
      optGroup.classList.remove('hidden');
    }
  };

  /**
   * Close current open document
   */
  FormEngine.closeDocument = function(): void {
    FormEngine.formElement.closeDoc.value = 1;
    FormEngine.formElement.submit();
  };

  const submitFormWithAction = (name: string): void => {
    const currentlyFocussed = document.activeElement;
    if (currentlyFocussed instanceof HTMLInputElement || currentlyFocussed instanceof HTMLSelectElement || currentlyFocussed instanceof HTMLTextAreaElement) {
      // Blur currently focussed :input element to trigger FormEngine's internal data normalization
      currentlyFocussed.blur();
    }

    // Try to find a matching submit button so the SubmitInterceptor can handle spinner
    // and disable state. If no button exists, fall back to a hidden input to carry the action value.
    const submitter = document.querySelector<HTMLButtonElement>(selector`button[name="${name}"][form="${FormEngine.formElement.id}"]`);
    if (submitter !== null) {
      FormEngine.formElement.requestSubmit(submitter);
    } else {
      FormEngine.formElement.append(createActionInput(name));
      FormEngine.formElement.requestSubmit();
    }
  };

  FormEngine.saveDocument = function(): void {
    submitFormWithAction(FormAction.save);
  };

  FormEngine.saveAndCloseDocument = function(): void {
    submitFormWithAction(FormAction.saveAndClose);
  };

  /**
   * Main init function called from outside
   *
   * Sets some options and registers the DOMready handler to initialize further things
   *
   * @param {String} browserUrl
   */
  FormEngine.initialize = function(browserUrl: string): void {
    FormEngine.browserUrl = browserUrl;

    FormEngine.initializeDelegates();
    DocumentService.ready().then((): void => {
      FormEngine.initializeEvents();
      FormEngine.Validation.initialize(this);
      FormEngine.reinitialize();
      document.getElementById('t3js-ui-block')?.remove();
      FormEngine.enableDocHeaderButtons();

      FormEngine.formElement.dispatchEvent(new Event('typo3:form-engine:ready'));
      formEngineIsReady = true;

      Hotkeys.setScope('backend/form-engine');
      Hotkeys.register([Hotkeys.normalizedCtrlModifierKey, 's'], (e: KeyboardEvent): void => {
        e.preventDefault();

        FormEngine.saveDocument();
      }, { scope: 'backend/form-engine', allowOnEditables: true });
      Hotkeys.register([Hotkeys.normalizedCtrlModifierKey, ModifierKeys.SHIFT, 's'], (e: KeyboardEvent): void => {
        e.preventDefault();

        FormEngine.saveAndCloseDocument();
      }, { scope: 'backend/form-engine', allowOnEditables: true });
    });
  };

  FormEngine.invokeRecordDeletion = function (anchorElement: HTMLAnchorElement) {
    window.location.href = anchorElement.href;
  };

  // make the form engine object publicly visible for other objects in the TYPO3 namespace
  TYPO3.FormEngine = FormEngine;

  // return the object in the global space
  return FormEngine;
})();
