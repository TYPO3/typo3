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
import { ProgressBarElement } from '@typo3/backend/element/progress-bar-element';
import '@typo3/backend/element/alert-element';
import '@typo3/backend/element/icon-element';
import '@typo3/backend/element/pagination';
import DeferredAction from '@typo3/backend/action-button/deferred-action';
import Modal from '@typo3/backend/modal';
import Notification from '@typo3/backend/notification';
import { SeverityEnum } from '@typo3/backend/enum/severity';
import RegularEvent from '@typo3/core/event/regular-event';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import { topDocument } from '@typo3/core/utility/top-window';
import coreCommonLabels from '~labels/core.common';
import type { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import labels from '~labels/recycler.messages';

enum Identifiers {
  searchForm = '#recycler-form',
  searchText = '#recycler-form [name=search-text]',
  searchSubmitBtn = '#recycler-form button[type=submit]',
  depthSelector = '#recycler-form [name=depth]',
  tableSelector = '#recycler-form [name=pages]',
  recyclerTable = '#itemsInRecycler',
  paginator = '#recycler-index nav',
  reloadAction = 'a[data-action=reload]',
  undo = 'button[data-action=undo]',
  delete = 'button[data-action=delete]',
  massUndo = 'button[data-multi-record-selection-action=massundo]',
  massDelete = 'button[data-multi-record-selection-action=massdelete]',
}

type RecordToDelete = string;

/**
 * Module: @typo3/recycler/recycler
 * JavaScript module for Recycler
 */
class Recycler {
  public paging: Record<string, number> = {
    currentPage: 1,
    totalPages: 1,
    totalItems: 0,
    itemsPerPage: parseInt(TYPO3.settings.Recycler.pagingSize, 10),
  };
  public markedRecordsForMassAction: RecordToDelete[] = [];
  private progressBar: ProgressBarElement | null = null;
  private currentDeletedElementsRequest: AjaxRequest | null = null;

  constructor() {
    DocumentService.ready().then((): void => {
      this.initialize();
    });
  }

  /**
   * Reloads the page tree
   */
  public static refreshPageTree(): void {
    topDocument.dispatchEvent(new CustomEvent('typo3:pagetree:refresh'));
  }

  private getProgress(): ProgressBarElement {
    if (!this.progressBar || !this.progressBar.isConnected) {
      this.progressBar = document.createElement('typo3-backend-progress-bar');
      document.querySelector(Identifiers.recyclerTable)?.prepend(this.progressBar);
    }
    return this.progressBar;
  }

  /**
   * Register events
   */
  private registerEvents(): void {
    new RegularEvent('submit', (event: SubmitEvent) => {
      event.preventDefault();

      const searchTextField = document.querySelector<HTMLInputElement>(Identifiers.searchText)!;
      if (searchTextField.value !== '') {
        this.loadDeletedElements();
      }
    }).delegateTo(document, Identifiers.searchForm);

    // changing the search field
    new RegularEvent('input', (event: Event, target: HTMLInputElement) => {
      const searchSubmitButton = document.querySelector<HTMLButtonElement>(Identifiers.searchSubmitBtn)!;

      if (target.value !== '') {
        searchSubmitButton.disabled = false;
      } else {
        searchSubmitButton.disabled = true;
        this.loadDeletedElements();
      }
    }).delegateTo(document, Identifiers.searchText);

    // changing "depth"
    new RegularEvent('change', () => {
      this.loadAvailableTables().then((): void => {
        this.loadDeletedElements();
      });
    }).delegateTo(document, Identifiers.depthSelector);

    // changing "table"
    new RegularEvent('change', () => {
      this.paging.currentPage = 1;
      this.loadDeletedElements();
    }).delegateTo(document, Identifiers.tableSelector);

    // clicking "recover" in single row
    new RegularEvent('click', this.undoRecord.bind(this)).delegateTo(document, Identifiers.undo);

    // clicking "delete" in single row
    new RegularEvent('click', this.deleteRecord.bind(this)).delegateTo(document, Identifiers.delete);

    new RegularEvent('click', (event: Event) => {
      event.preventDefault();
      this.loadAvailableTables().then((): void => {
        this.loadDeletedElements();
      });
    }).delegateTo(document, Identifiers.reloadAction);

    new RegularEvent('search', (_event: Event, target: HTMLInputElement) => {
      if (target.value === '') {
        const searchSubmitButton = document.querySelector<HTMLButtonElement>(Identifiers.searchSubmitBtn)!;
        searchSubmitButton.disabled = true;
        this.loadDeletedElements();
      }
    }).delegateTo(document, Identifiers.searchText);

    // clicking an action in the paginator
    new RegularEvent('click', (event: Event) => {
      event.preventDefault();

      const paginator = (event.target as HTMLElement).closest('button');

      if (!paginator) {
        return;
      }

      if (paginator.dataset.action === 'previous') {
        if (this.paging.currentPage > 1) {
          this.paging.currentPage--;
        }
      } else if (paginator.dataset.action === 'next') {
        if (this.paging.currentPage < this.paging.totalPages) {
          this.paging.currentPage++;
        }
      } else if (paginator.dataset.action === 'page') {
        this.paging.currentPage = parseInt(paginator.querySelector('span')?.textContent ?? '0', 10);
      }

      this.loadDeletedElements();
    }).delegateTo(document, Identifiers.paginator);

    // checkboxes in the table
    new RegularEvent('multiRecordSelection:checkbox:state:changed', this.handleCheckboxStateChanged.bind(this)).bindTo(document);
    new RegularEvent('multiRecordSelection:action:massundo', this.undoRecord.bind(this)).bindTo(document);
    new RegularEvent('multiRecordSelection:action:massdelete', this.deleteRecord.bind(this)).bindTo(document);
  }

  /**
   * Initialize the recycler module
   */
  private initialize(): void {
    this.registerEvents();

    const totalItems = TYPO3.settings.Recycler.totalItems ?? 0;
    this.buildPaginator(totalItems);
  }

  /**
   * Handles the clicks on checkboxes in the records table
   */
  private handleCheckboxStateChanged(event: Event): void {
    const checkbox = event.target as HTMLInputElement;
    const tableRow = checkbox.closest('tr')!;
    const table = tableRow.dataset.table;
    const uid = tableRow.dataset.uid;
    const record = table + ':' + uid;

    if (checkbox.checked) {
      this.markedRecordsForMassAction.push(record);
    } else {
      const index = this.markedRecordsForMassAction.indexOf(record);
      if (index > -1) {
        this.markedRecordsForMassAction.splice(index, 1);
      }
    }

    if (this.markedRecordsForMassAction.length > 0) {
      const massUndo = document.querySelector<HTMLButtonElement>(Identifiers.massUndo)!;

      massUndo.querySelector('span.text')!
        .textContent = labels.get('button.undoselected', { '0': this.markedRecordsForMassAction.length.toString(10) });

      if (!TYPO3.settings.Recycler.deleteDisable) {
        const massDelete = document.querySelector<HTMLButtonElement>(Identifiers.massDelete)!;
        massDelete.querySelector('span.text')!
          .textContent = labels.get('button.deleteselected', { '0': this.markedRecordsForMassAction.length.toString(10) });
      }
    } else {
      this.resetMassActionButtons();
    }
  }

  /**
   * Resets the mass action state
   */
  private resetMassActionButtons(): void {
    const massUndo = document.querySelector<HTMLButtonElement>(Identifiers.massUndo)!;

    this.markedRecordsForMassAction = [];
    massUndo.querySelector('span.text')!.textContent = labels.get('button.undo');

    if (!TYPO3.settings.Recycler.deleteDisable) {
      const massDelete = document.querySelector<HTMLButtonElement>(Identifiers.massDelete)!;
      massDelete.querySelector('span.text')!.textContent = labels.get('button.delete');
    }

    document.dispatchEvent(new CustomEvent('multiRecordSelection:actions:hide'));
  }

  /**
   * Loads all tables which contain deleted records.
   */
  private async loadAvailableTables(): Promise<AjaxResponse> {
    const tableSelector = document.querySelector<HTMLSelectElement>(Identifiers.tableSelector)!;
    const depthSelector = document.querySelector<HTMLSelectElement>(Identifiers.depthSelector)!;
    const currentTableSelection = tableSelector.options.length > 0 ? tableSelector.value : TYPO3.settings.Recycler.tableSelection;

    this.getProgress().start();
    tableSelector.value = '';
    this.paging.currentPage = 1;

    return new AjaxRequest(TYPO3.settings.ajaxUrls['recycler.getTables']).withQueryArguments({
      startUid: TYPO3.settings.Recycler.startUid,
      depth: depthSelector.value,
      depthSelection: depthSelector.value,
      // Keep the record counts in sync with the docHeader language filter.
      // An empty string represents "all languages".
      language: TYPO3.settings.Recycler.language ?? '',
    }).get().then(async (response: AjaxResponse): Promise<AjaxResponse> => {
      const data = await response.resolve();
      const tables: Array<HTMLOptionElement> = [];

      tableSelector.replaceChildren();
      for (const value of data) {
        const tableName = value[0];
        const deletedRecords = value[1];
        const tableDescription = value[2] ? value[2] : labels.get('label_allrecordtypes');
        const optionText = tableDescription + ' (' + deletedRecords + ')';

        const option = document.createElement('option');
        option.value = tableName;
        option.textContent = optionText;

        tables.push(option);
      }

      if (tables.length > 0) {
        tableSelector.append(...tables);
        if (currentTableSelection !== '') {
          tableSelector.value = currentTableSelection;
        }
      }

      return response;
    }).finally(() => {
      if (this.progressBar) {
        this.progressBar.done();
      }
    });
  }

  /**
   * Loads the deleted elements, based on the filters
   */
  private async loadDeletedElements(): Promise<AjaxResponse | void> {
    // Cancel any in-flight request to prevent overlapping responses
    // from re-rendering the table while the user interacts with it.
    this.currentDeletedElementsRequest?.abort();

    const depthSelector = document.querySelector<HTMLSelectElement>(Identifiers.depthSelector)!;
    const tableSelector = document.querySelector<HTMLSelectElement>(Identifiers.tableSelector)!;
    const searchTextField = document.querySelector<HTMLInputElement>(Identifiers.searchText)!;

    this.getProgress().start();
    this.resetMassActionButtons();

    const request = new AjaxRequest(TYPO3.settings.ajaxUrls['recycler.getDeletedRecords']);
    this.currentDeletedElementsRequest = request;

    return request.withQueryArguments({
      depth: depthSelector.value,
      startUid: TYPO3.settings.Recycler.startUid,
      table: tableSelector.value,
      filterTxt: searchTextField.value,
      start: (this.paging.currentPage - 1) * this.paging.itemsPerPage,
      limit: this.paging.itemsPerPage,
      depthSelection: depthSelector.value,
      tableSelection: tableSelector.value,
      // Keep the language filter in sync with the docHeader dropdown selection.
      // An empty string represents "all languages".
      language: TYPO3.settings.Recycler.language ?? '',
    }).get().then(async (response: AjaxResponse): Promise<AjaxResponse> => {
      const tableWrapper = document.querySelector(Identifiers.recyclerTable);
      if (tableWrapper === null || tableWrapper.parentElement === null) {
        return response;
      }
      const tableBody = tableWrapper.querySelector('tbody');
      const data = await response.resolve();

      if (data.totalItems === 0) {
        if (tableWrapper.parentElement.querySelector('#no-recycler-records') === null) {
          const alertElement = document.createElement('typo3-backend-alert');
          alertElement.id = 'no-recycler-records';
          alertElement.severity = SeverityEnum.info;
          alertElement.message = labels.get('alert.noDeletedRecords');
          alertElement.showIcon = true;
          tableWrapper.parentElement.insertBefore(alertElement, tableWrapper);
        }
      } else {
        tableWrapper.parentElement.querySelector('#no-recycler-records')?.remove();
        tableBody!.innerHTML = data.rows;
      }
      tableWrapper.toggleAttribute('hidden', data.totalItems === 0);
      this.buildPaginator(data.totalItems);

      return response;
    }).catch((error: Error) => {
      if (error instanceof DOMException && error.name === 'AbortError') {
        return;
      }
      throw error;
    }).finally(() => {
      if (this.progressBar) {
        this.progressBar.done();
      }
    });
  }

  private deleteRecord(event: Event, currentTarget: HTMLElement): void {
    if (TYPO3.settings.Recycler.deleteDisable) {
      return;
    }

    const target = currentTarget ? currentTarget : event.target as HTMLElement;
    const tableRow = target.closest('tr');
    const isMassDelete = tableRow === null || tableRow.parentElement?.tagName !== 'TBODY'; // deleteRecord() was invoked by the mass delete button
    let records: Array<string>;
    let message: string;

    if (isMassDelete) {
      records = this.markedRecordsForMassAction;
      message = labels.get('modal.massdelete.text');
    } else {
      const uid = tableRow.dataset.uid;
      const table = tableRow.dataset.table;
      const recordTitle = tableRow.dataset.recordtitle;
      records = [table + ':' + uid];
      const parameters = { '0': recordTitle ?? '', '1': '[' + records[0] + ']' } as const;
      message = table === 'pages'
        ? labels.get('modal.deletepage.text', parameters)
        : labels.get('modal.deletecontent.text', parameters);
    }

    Modal.advanced({
      title: labels.get('modal.delete.header'),
      content: message,
      severity: SeverityEnum.error,
      staticBackdrop: true,
      buttons: [
        {
          text: coreCommonLabels.get('cancel'),
          btnClass: 'btn-default',
          trigger: function(): void {
            Modal.dismiss();
          },
        }, {
          text: labels.get('button.delete'),
          btnClass: 'btn-danger',
          action: new DeferredAction(() => {
            this.callAjaxAction('delete', records, isMassDelete);
          }),
        },
      ]
    });
  }

  private undoRecord(event: Event, currentTarget: HTMLElement): void {
    const target = currentTarget ? currentTarget : event.target as HTMLElement;
    const tableRow = target.closest('tr');
    const isMassUndo = tableRow === null || tableRow.parentElement?.tagName !== 'TBODY'; // undoRecord() was invoked by the mass delete button
    let records: Array<string>;
    let messageText: string;
    let recoverPages: boolean;

    if (isMassUndo) {
      records = this.markedRecordsForMassAction;
      messageText = labels.get('modal.massundo.text');
      recoverPages = true;
    } else {
      const uid = tableRow.dataset.uid;
      const table = tableRow.dataset.table;
      const recordTitle = tableRow.dataset.recordtitle;

      records = [table + ':' + uid];
      recoverPages = table === 'pages';
      const parameters = { '0': recordTitle ?? '', '1': '[' + records[0] + ']' } as const;
      messageText = recoverPages
        ? labels.get('modal.undopage.text', parameters)
        : labels.get('modal.undocontent.text', parameters);

      if (recoverPages && tableRow.dataset.parentDeleted) {
        messageText += labels.get('modal.undo.parentpages');
      }
    }

    let message: Element | null = null;
    if (recoverPages) {
      const wrapper = document.createElement('div');

      const paragraph = document.createElement('p');
      paragraph.textContent = messageText;

      const checkboxWrapper = document.createElement('div');
      checkboxWrapper.classList.add('form-check');

      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.id = 'undo-recursive';
      checkbox.classList.add('form-check-input');

      const label = document.createElement('label');
      label.classList.add('form-check-label');
      label.htmlFor = 'undo-recursive';
      label.textContent = labels.get('modal.undo.recursive');

      checkboxWrapper.append(checkbox, label);
      wrapper.append(paragraph, checkboxWrapper);

      message = wrapper;
    } else {
      const paragraph = document.createElement('p');
      paragraph.textContent = messageText;
      message = paragraph;
    }

    Modal.advanced({
      title: labels.get('modal.undo.header'),
      content: message,
      severity: SeverityEnum.ok,
      staticBackdrop: true,
      buttons: [
        {
          text: coreCommonLabels.get('cancel'),
          btnClass: 'btn-default',
          trigger: function(): void {
            Modal.dismiss();
          },
        }, {
          text: labels.get('button.undo'),
          btnClass: 'btn-success',
          action: new DeferredAction(() => {
            this.callAjaxAction(
              'undo',
              typeof records === 'object' ? records : [records],
              isMassUndo,
              (message.querySelector<HTMLInputElement>('#undo-recursive'))?.checked,
            );
          }),
        },
      ]
    });
  }

  private async callAjaxAction(action: string, records: RecordToDelete[], isMassAction: boolean, recursive: boolean = false): Promise<AjaxResponse | null> {
    let ajaxUrl: string;
    const data: { records: RecordToDelete[], recursive?: number } = {
      records: records,
    };
    let reloadPageTree: boolean = false;
    if (action === 'undo') {
      ajaxUrl = TYPO3.settings.ajaxUrls['recycler.undoRecords'];
      data.recursive = recursive ? 1 : 0;
      reloadPageTree = true;
    } else if (action === 'delete') {
      ajaxUrl = TYPO3.settings.ajaxUrls['recycler.deleteRecords'];
    } else {
      return null;
    }

    this.getProgress().start();
    return new AjaxRequest(ajaxUrl).post(data).then(async (response: AjaxResponse): Promise<AjaxResponse> => {
      const responseData = await response.resolve();

      if (responseData.success) {
        Notification.success('', responseData.message);
        (responseData.warnings ?? []).forEach((warning: string): void => {
          Notification.warning('', warning);
        });
      } else {
        Notification.error('', responseData.message);
      }

      // reload recycler data
      this.paging.currentPage = 1;

      this.loadAvailableTables().then((): void => {
        this.loadDeletedElements();
        if (isMassAction) {
          this.resetMassActionButtons();
        }

        if (reloadPageTree) {
          Recycler.refreshPageTree();
        }
      });

      return response;
    });
  }

  /**
   * Build the paginator
   */
  private buildPaginator(totalItems: number): void {
    const paginator = document.querySelector(Identifiers.paginator);
    if (paginator === null) {
      return;
    }

    if (totalItems === 0) {
      paginator.replaceChildren();
      return;
    }

    this.paging.totalItems = totalItems;
    this.paging.totalPages = Math.ceil(totalItems / this.paging.itemsPerPage);

    if (this.paging.totalPages === 1) {
      // early abort if only one page is available
      paginator.replaceChildren();
      return;
    }

    const pagination = document.createElement('typo3-backend-pagination');
    pagination.paging = this.paging;

    paginator.replaceChildren(pagination);
  }
}

export default new Recycler();
