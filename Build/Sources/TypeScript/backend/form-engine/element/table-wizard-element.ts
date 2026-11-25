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

import { html, LitElement, type TemplateResult } from 'lit';
import { customElement, property } from 'lit/decorators.js';
import labels from '~labels/core.wizards';
import coreLabels from '~labels/core.core';
import '@typo3/backend/element/icon-element';
import Modal from '@typo3/backend/modal';

/**
 * Module: @typo3/backend/form-engine/element/table-wizard-element
 *
 * @example
 * <typo3-formengine-table-wizard table="[["quot;a"quot;,"quot;b"quot;],["quot;c"quot;,"quot;d"quot;]]">
 * </typo3-formengine-table-wizard>
 *
 * This is based on W3C custom elements ("web components") specification, see
 * https://developer.mozilla.org/en-US/docs/Web/Web_Components/Using_custom_elements
 */
@customElement('typo3-formengine-table-wizard')
export class TableWizardElement extends LitElement {
  @property({ type: String }) type: string = 'textarea';
  @property({ type: String }) selectorData: string = '';
  @property({ type: String }) delimiter: string = '|';
  @property({ type: String }) enclosure: string = '';
  @property({ type: Number, attribute: 'append-rows' }) appendRows: number = 1;
  @property({ type: String, attribute: 'delimiter-field' }) delimiterField: string = '';
  @property({ type: String, attribute: 'enclosure-field' }) enclosureField: string = '';

  private table: string[][] = [];

  private get firstRow(): string[] {
    return this.table[0] || [];
  }

  public override connectedCallback(): void {
    super.connectedCallback();

    this.selectorData = this.getAttribute('selector')!;
    this.delimiter = this.getAttribute('delimiter')!;
    this.enclosure = this.getAttribute('enclosure') || '';
    this.readTableFromTextarea();
    document.addEventListener('change', this.onFormFieldChange);
  }

  public override disconnectedCallback(): void {
    super.disconnectedCallback();
    document.removeEventListener('change', this.onFormFieldChange);
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected override render(): TemplateResult {
    return this.renderTemplate();
  }

  private readonly onFormFieldChange = (evt: Event): void => {
    const target = evt.target;
    if (!(target instanceof HTMLSelectElement) || target.name === '') {
      return;
    }
    const charCode = parseInt(target.value, 10);
    const character = charCode > 0 ? String.fromCharCode(charCode) : '';
    if (target.name === this.delimiterField) {
      this.delimiter = character || '|';
    } else if (target.name === this.enclosureField) {
      this.enclosure = character;
    } else {
      return;
    }
    // The table is kept as parsed, only its stored representation follows the new syntax
    if (document.querySelector<HTMLTextAreaElement>(this.selectorData)!.value !== '') {
      this.writeTableSyntaxToTextarea();
    }
  };

  private provideMinimalTable(): void {
    if (this.table.length === 0 || this.firstRow.length === 0) {
      // create a table with one row and one column
      this.table = [
        ['']
      ];
    }
  }

  private readTableFromTextarea(): void {
    // Note: We do not wait for `DocumentService.ready()` here, as the <textarea> is placed as a previous sibling before this element in DOM
    const textarea = document.querySelector<HTMLTextAreaElement>(this.selectorData)!;
    const table: string[][] = [];

    textarea.value.split('\n').forEach((row) => {
      if (row !== '') {
        table.push(this.parseRow(row));
      }
    });

    this.table = table;
  }

  /**
   * Splits a row like fgetcsv() does in the frontend: an enclosure only opens a value at its start,
   * and a doubled enclosure within an enclosed value stands for the enclosure character itself.
   */
  private parseRow(row: string): string[] {
    if (this.enclosure === '') {
      return row.split(this.delimiter);
    }
    const cells: string[] = [];
    let cell = '';
    let enclosed = false;
    let atCellStart = true;
    for (let position = 0; position < row.length; position++) {
      const character = row[position];
      if (enclosed) {
        if (character !== this.enclosure) {
          cell += character;
        } else if (row[position + 1] === this.enclosure) {
          cell += character;
          position++;
        } else {
          enclosed = false;
        }
      } else if (character === this.delimiter) {
        cells.push(cell);
        cell = '';
        atCellStart = true;
        continue;
      } else if (atCellStart && character === this.enclosure) {
        enclosed = true;
      } else {
        cell += character;
      }
      atCellStart = false;
    }
    cells.push(cell);
    return cells;
  }

  private writeTableSyntaxToTextarea(): void {
    const textarea = document.querySelector<HTMLTextAreaElement>(this.selectorData)!;
    let text = '';
    this.table.forEach((row) => {
      const count = row.length;
      text += row.reduce((result, word, index) => {
        // Do not add delimiter at the end of each row
        const delimiter = (count - 1) === index ? '' : this.delimiter;
        // Substitute newlines by `<br>`
        word = word.replace(/\r?\n/g, '<br>');
        if (this.enclosure !== '') {
          word = word.split(this.enclosure).join(this.enclosure + this.enclosure);
        }
        // Build enclosed representation of column value
        return result + this.enclosure + word + this.enclosure + delimiter;
      }, '') + '\n';
    });
    textarea.value = text;
    textarea.dispatchEvent(new CustomEvent('change', { bubbles: true }));
  }

  private modifyTable(evt: Event, rowIndex: number, colIndex: number): void {
    const target = evt.target as HTMLInputElement | HTMLTextAreaElement;
    this.table[rowIndex][colIndex] = target.value;
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private toggleType(): void {
    this.type = this.type === 'input' ? 'textarea' : 'input';
  }

  private moveColumn(col: number, target: number): void {
    this.table = this.table.map((row: string[]): string[] => {
      const temp = row.splice(col, 1);
      row.splice(target, 0, ...temp);
      return row;
    });
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private appendColumn(evt: Event, col: number): void {
    this.table = this.table.map((row: string[]): string[] => {
      row.splice(col + 1, 0, '');
      return row;
    });
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private removeColumn(evt: Event, col: number): void {
    this.table = this.table.map((row: string[]): string[] => {
      row.splice(col, 1);
      return row;
    });
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private moveRow(evt: Event, row: number, target: number): void {
    const temp = this.table.splice(row, 1);
    this.table.splice(target, 0, ...temp);
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private appendRow(evt: Event, row: number): void {
    const columns = this.firstRow.concat().fill('');
    const rows = (new Array(this.appendRows)).fill(columns);
    this.table.splice(row + 1, 0, ...rows);
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private removeRow(evt: Event, row: number): void {
    this.table.splice(row, 1);
    this.writeTableSyntaxToTextarea();
    this.requestUpdate();
  }

  private renderTemplate(): TemplateResult {
    this.provideMinimalTable();
    const colIndexes = Object.keys(this.firstRow).map((item) => parseInt(item, 10));
    const lastColIndex = colIndexes[colIndexes.length - 1];
    const lastRowIndex = this.table.length - 1;

    return html`
      <div class="table-fit table-fit-inline-block">
        <table class="table table-center">
          <thead>
            <th>${this.renderTypeButton()}</th>
            ${colIndexes.map((colIndex) => html`
            <th>${this.renderColButtons(colIndex, lastColIndex)}</th>
            `)}
          </thead>
          <tbody>
            ${this.table.map((row: string[], rowIndex: number) => html`
            <tr>
              <td>${this.renderRowButtons(rowIndex, lastRowIndex)}</td>
              ${row.map((value, colIndex) => html`
              <td>${this.renderDataElement(value, rowIndex, colIndex)}</td>
              `)}
            </tr>
            `)}
          </tbody>
        </table>
      </div>
    `;
  }

  private renderDataElement(value: string, rowIndex: number, colIndex: number): TemplateResult {
    const modifyTable = (evt: Event) => this.modifyTable(evt, rowIndex, colIndex);
    switch (this.type) {
      case 'input':
        return html`
          <input class="form-control" type="text" data-row="${rowIndex}" data-col="${colIndex}"
            @change="${modifyTable}" .value="${value.replace(/\n/g, '<br>')}">
        `;
      case 'textarea':
      default:
        return html`
          <textarea class="form-control" rows="6" data-row="${rowIndex}" data-col="${colIndex}"
            @change="${modifyTable}" .value="${value.replace(/<br[ ]*\/?>/g, '\n')}"></textarea>
        `;
    }
  }

  private renderTypeButton(): TemplateResult {
    return html`
      <span class="btn-group">
        <button class="btn btn-default" type="button" title="${labels.get('table_smallFields')}"
                @click="${() => this.toggleType()}">
          <typo3-backend-icon identifier="${this.type === 'input' ? 'actions-chevron-expand' : 'actions-chevron-contract'}" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_setCount')}"
                @click="${(evt: Event) => this.showTableConfigurationModal(evt)}">
          <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_showCode')}"
                @click="${() => this.showTableSyntax()}">
          <typo3-backend-icon identifier="actions-code" size="small"></typo3-backend-icon>
        </button>
      </span>
    `;
  }

  private renderColButtons(col: number, last: number): TemplateResult {
    const leftButton = {
      title: col === 0 ? labels.get('table_end') : labels.get('table_left'),
      class: col === 0 ? 'bar-right' : 'left',
      target: col === 0 ? last : col - 1,
    };
    const rightButton = {
      title: col === last ? labels.get('table_start') : labels.get('table_right'),
      class: col === last ? 'bar-left' : 'right',
      target: col === last ? 0 : col + 1,
    };
    return html`
      <span class="btn-group">
        <button class="btn btn-default" type="button" title="${leftButton.title}"
                @click="${() => this.moveColumn(col, leftButton.target)}">
          <typo3-backend-icon identifier="actions-chevron-${leftButton.class}" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${rightButton.title}"
                @click="${() => this.moveColumn(col, rightButton.target)}">
          <typo3-backend-icon identifier="actions-chevron-${rightButton.class}" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_removeColumn')}"
                @click="${(evt: Event) => this.removeColumn(evt, col)}">
          <typo3-backend-icon identifier="actions-delete" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_addColumn')}"
                @click="${(evt: Event) => this.appendColumn(evt, col)}">
          <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
        </button>
      </span>
    `;
  }

  private renderRowButtons(row: number, last: number): TemplateResult {
    const topButton = {
      title: row === 0 ? labels.get('table_bottom') : labels.get('table_up'),
      class: row === 0 ? 'bar-down' : 'up',
      target: row === 0 ? last : row - 1,
    };
    const bottomButton = {
      title: row === last ? labels.get('table_top') : labels.get('table_down'),
      class: row === last ? 'bar-up' : 'down',
      target: row === last ? 0 : row + 1,
    };
    return html`
      <span class="btn-group${this.type === 'input' ? '' : '-vertical'}">
        <button class="btn btn-default" type="button" title="${topButton.title}"
                @click="${(evt: Event) => this.moveRow(evt, row, topButton.target)}">
          <typo3-backend-icon identifier="actions-chevron-${topButton.class}" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${bottomButton.title}"
                @click="${(evt: Event) => this.moveRow(evt, row, bottomButton.target)}">
          <typo3-backend-icon identifier="actions-chevron-${bottomButton.class}" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_removeRow')}"
                @click="${(evt: Event) => this.removeRow(evt, row)}">
          <typo3-backend-icon identifier="actions-delete" size="small"></typo3-backend-icon>
        </button>
        <button class="btn btn-default" type="button" title="${labels.get('table_addRow')}"
                @click="${(evt: Event) => this.appendRow(evt, row)}">
          <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
        </button>
      </span>
    `;
  }

  private showTableConfigurationModal(evt: Event): void {
    const lastColIndex: number = this.firstRow.length;
    const lastRowIndex: number = this.table.length;
    const initRowValue: number = lastRowIndex || 1;
    const initTableValue: number = lastColIndex || 1;

    const modal = Modal.advanced({
      content: html`
        <div class="form-group">
          <label for="t3js-expand-rows" class="form-label">${labels.get('table_rowCount')}</label>
          <input id="t3js-expand-rows" class="form-control" type="number" min="1" required value="${initRowValue}">
        </div>
        <div class="form-group">
          <label for="t3js-expand-cols" class="form-label">${labels.get('table_colCount')}</label>
          <input id="t3js-expand-cols" class="form-control" type="number" min="1" required value="${initTableValue}">
        </div>
      `,
      title: labels.get('table_setCountHeadline'),
      size: Modal.sizes.small,
      buttons: [
        {
          text: coreLabels.get('labels.cancel'),
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (): void => modal.hideModal(),
        },
        {
          text: labels.get('table_buttonUpdate'),
          active: true,
          btnClass: 'btn-primary',
          name: 'apply',
          trigger: (): void => {
            const rows = modal.querySelector<HTMLInputElement>('#t3js-expand-rows')!;
            const cols = modal.querySelector<HTMLInputElement>('#t3js-expand-cols')!;

            if (rows === null || cols === null) {
              return;
            }

            if (rows.checkValidity() && cols.checkValidity()) {
              const modifyRows: number = Number(rows.value) - lastRowIndex;
              const modifyCols: number = Number(cols.value) - lastColIndex;
              this.setColAndRowCount(evt, modifyCols, modifyRows);
              modal.hideModal();
            } else {
              rows.reportValidity();
              cols.reportValidity();
            }
          }
        }
      ]
    });
  }

  private showTableSyntax(): void {
    const textarea = document.querySelector<HTMLTextAreaElement>(this.selectorData)!;
    const modal = Modal.advanced({
      content: html`
        <div class="form-group">
          <label for="table-wizard-textarea-raw" class="form-label">${labels.get('table_showCodeLabel')}</label>
          <textarea id="table-wizard-textarea-raw" rows="8" class="form-control">${textarea.value}</textarea>
        </div>
      `,
      title: labels.get('table_showCodeHeadline'),
      size: Modal.sizes.small,
      buttons: [
        {
          text: coreLabels.get('labels.cancel'),
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (): void => modal.hideModal(),
        },
        {
          text: labels.get('table_buttonUpdate'),
          active: true,
          btnClass: 'btn-primary',
          name: 'apply',
          trigger: (): void => {
            // Apply table changes
            textarea.value = modal.querySelector('textarea')!.value;
            textarea.dispatchEvent(new CustomEvent('change', { bubbles: true }));
            this.readTableFromTextarea();
            this.requestUpdate();

            modal.hideModal();
          }
        }
      ]
    });
  }

  /**
   * Allow user to set a specific row/col count
   *
   * @param evt
   * @param colCount
   * @param rowCount
   * @private
   */
  private setColAndRowCount(evt: Event, colCount: number, rowCount: number) {
    const lastRowIndex: number = this.table.length;

    if (rowCount > 0) {
      for (let count = 0; count < rowCount; count++) {
        this.appendRow(evt, lastRowIndex);
      }
    } else {
      for (let count = 0; count < Math.abs(rowCount); count++) {
        this.removeRow(evt, this.table.length - 1);
      }
    }

    if (colCount > 0) {
      for (let count = 0; count < colCount; count++) {
        this.appendColumn(evt, colCount);
      }
    } else {
      for (let count = 0; count < Math.abs(colCount); count++) {
        this.removeColumn(evt, this.firstRow.length - 1);
      }
    }
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-formengine-table-wizard': TableWizardElement;
  }
}
