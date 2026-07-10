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

import RegularEvent from '@typo3/core/event/regular-event';
import FormEngine from '@typo3/backend/form-engine';
import FormEngineValidation from '@typo3/backend/form-engine-validation';

export type CoordinateValue = { lat: number, lng: number };

/**
 * Module: @typo3/backend/form-engine/element/coordinate-element
 *
 * Holds the value of a type=coordinate field and keeps the latitude/longitude
 * inputs and the hidden JSON value in sync.
 */
export class CoordinateElement extends HTMLElement {
  private latInput!: HTMLInputElement;
  private lngInput!: HTMLInputElement;
  private hiddenInput!: HTMLInputElement;
  private initialized = false;

  public get value(): CoordinateValue | null {
    return CoordinateElement.parse(this.latInput.value, this.lngInput.value);
  }

  private get scale(): number {
    return Number(this.getAttribute('scale') ?? 6);
  }

  private static parse(lat: string, lng: string): CoordinateValue | null {
    if (lat.trim() === '' || lng.trim() === '') {
      return null;
    }
    const value = { lat: parseFloat(lat), lng: parseFloat(lng) };
    return Number.isFinite(value.lat) && Number.isFinite(value.lng) ? value : null;
  }

  public setValue(value: CoordinateValue | null): void {
    this.latInput.value = value === null ? '' : value.lat.toFixed(this.scale);
    this.lngInput.value = value === null ? '' : value.lng.toFixed(this.scale);
    this.update();
    this.validate();
  }

  public connectedCallback(): void {
    if (this.initialized) {
      // Moving the element, e.g. when sorting inline records, connects it again
      return;
    }
    const latInput = this.querySelector<HTMLInputElement>('.t3js-coordinate-lat');
    const lngInput = this.querySelector<HTMLInputElement>('.t3js-coordinate-lng');
    const hiddenInput = this.querySelector<HTMLInputElement>('.t3js-coordinate-value');
    if (latInput === null || lngInput === null || hiddenInput === null) {
      return;
    }
    this.latInput = latInput;
    this.lngInput = lngInput;
    this.hiddenInput = hiddenInput;
    this.initialized = true;
    for (const input of [this.latInput, this.lngInput]) {
      new RegularEvent('input', (): void => this.update()).bindTo(input);
      // Round typed values to the scale, as more decimal digits than the "step" allows make
      // the browser refuse to submit the form
      new RegularEvent('change', (): void => {
        const number = parseFloat(input.value);
        if (Number.isFinite(number)) {
          input.value = number.toFixed(this.scale);
          this.update();
        }
        this.validate();
      }).bindTo(input);
    }
  }

  private validate(): void {
    FormEngineValidation.validateField(this.latInput);
    FormEngineValidation.validateField(this.lngInput);
  }

  private update(): void {
    // A single value would be dropped silently, require the other one to block saving
    this.latInput.required = this.lngInput.required = (this.latInput.value === '') !== (this.lngInput.value === '');
    const value = this.value;
    const serialized = value === null ? '' : JSON.stringify(value);
    if (serialized === this.hiddenInput.value) {
      return;
    }
    this.hiddenInput.value = serialized;
    FormEngine.markFieldAsChanged(this.hiddenInput);
  }
}

window.customElements.define('typo3-formengine-element-coordinate', CoordinateElement);

declare global {
  interface HTMLElementTagNameMap {
    'typo3-formengine-element-coordinate': CoordinateElement;
  }
}

export default CoordinateElement;
