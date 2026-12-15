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
import Notification from '@typo3/backend/notification';
import InfoWindow from '@typo3/backend/info-window';
import { FileListActionEvent, type FileListActionDetail, FileListActionSelector, FileListActionUtility } from '@typo3/filelist/file-list-actions';
import Icons from '@typo3/backend/icons';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import type { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import RegularEvent from '@typo3/core/event/regular-event';
import { ModuleStateStorage } from '@typo3/backend/storage/module-state-storage';
import { default as Modal, type ModalElement } from '@typo3/backend/modal';
import { SeverityEnum } from '@typo3/backend/enum/severity';
import Severity from '@typo3/backend/severity';
import { MultiRecordSelectionSelectors } from '@typo3/backend/multi-record-selection';
import ContextMenu from '@typo3/backend/context-menu';
import labels from '~labels/core.core';
import commonLabels from '~labels/core.common';
import type { ActionConfiguration, ActionEventDetails } from '@typo3/backend/multi-record-selection-action';
import type { ResourceInterface } from '@typo3/backend/resource/resource';
import { ProgressBarElement } from '@typo3/backend/element/progress-bar-element';
import { topWindow } from '@typo3/core/utility/top-window';

type QueryParameters = Record<string, string>;

interface EditFileMetadataConfiguration extends ActionConfiguration {
  table: string;
  columnsOnly: Array<string>;
  returnUrl: string;
}
interface DownloadConfiguration extends ActionConfiguration {
  downloadUrl: string;
}

interface DeleteFileMetadataConfiguration {
  ok: string;
  title: string;
  content: string;
}

enum Selectors {
  fileListFormSelector = 'form[name="fileListForm"]',
  commandSelector = 'input[name="cmd"]',
  searchFieldSelector = 'input[name="searchTerm"]',
  pointerFieldSelector = 'input[name="pointer"]',
}

/**
 * @internal
 */
export const fileListOpenElementBrowser = 'typo3:filelist:openElementBrowser';

/**
 * Module: @typo3/filelist/filelist
 * @exports @typo3/filelist/filelist
 */
export default class Filelist {
  private progressBar: ProgressBarElement | null = null;

  constructor() {
    new RegularEvent(fileListOpenElementBrowser, (event: CustomEvent): void => {
      const url = new URL(event.detail.actionUrl, window.location.origin);

      url.searchParams.set('expandFolder', event.detail.identifier);
      url.searchParams.set('mode', event.detail.mode);

      const modal = Modal.advanced({
        type: Modal.types.iframe,
        content: url.toString(),
        size: Modal.sizes.large
      });
      modal.addEventListener('typo3-modal-hidden', (): void => {
        // @todo: this needs to be done when a folder was created. Apparently, backend user signals are not parsed in
        //        the modal's context. The best solution is probably to reload the "document space" via AJAX.
        topWindow.list_frame.document.location.reload();
      });
    }).bindTo(document);

    // Media module resource events
    new RegularEvent(FileListActionEvent.primary, (event: CustomEvent): void => {
      const detail: FileListActionDetail = event.detail;
      const resource = detail.resources[0];
      const resourceElement = detail.trigger?.closest<HTMLElement>('[data-default-language-access]') ?? null;
      if (resource.type === 'file' && resourceElement !== null) {
        const formEngineUrl = new URL(topWindow.TYPO3.settings.FormEngine.moduleUrl, window.location.origin);
        if (resource.metaUid !== null && resource.metaUid > 0) {
          formEngineUrl.searchParams.set('edit[sys_file_metadata][' + resource.metaUid + ']', 'edit');
        } else {
          formEngineUrl.searchParams.set('edit[sys_file_metadata][0]', 'new');
          formEngineUrl.searchParams.set('defVals[sys_file_metadata][file]', String(resource.uid));
        }
        formEngineUrl.searchParams.set('module', topWindow.TYPO3.ModuleMenu.App.getCurrentModule() ?? '');
        formEngineUrl.searchParams.set('returnUrl', Filelist.getReturnUrl('', resource.uid));
        window.location.href = formEngineUrl.toString();
      }
      if (resource.type === 'folder') {
        const parameters = Filelist.parseQueryParameters(document.location);
        parameters.id = resource.identifier;
        const url = new URL(window.location.pathname, window.location.origin);
        for (const [key, value] of Object.entries(parameters)) {
          url.searchParams.set(key, value);
        }
        window.location.href = url.toString();
      }
    }).bindTo(document);

    new RegularEvent(FileListActionEvent.primaryContextmenu, (event: CustomEvent): void => {
      const detail: FileListActionDetail = event.detail;
      const resource = detail.resources[0];
      ContextMenu.show('sys_file', resource.identifier, '', '', '', detail.trigger, detail.event as PointerEvent);
    }).bindTo(document);

    new RegularEvent(FileListActionEvent.show, (event: CustomEvent): void => {
      const detail: FileListActionDetail = event.detail;
      const resource = detail.resources[0];
      Filelist.openInfoPopup('_' + resource.type.toUpperCase(), resource.identifier);
    }).bindTo(document);

    new RegularEvent(FileListActionEvent.download, (event: CustomEvent): void => {
      const detail: FileListActionDetail = event.detail;
      const resource = detail.resources[0];
      this.triggerDownload([resource], detail.url ?? '', detail.trigger);
    }).bindTo(document);

    new RegularEvent(FileListActionEvent.updateOnlineMedia, (event: CustomEvent): void => {
      const detail: FileListActionDetail = event.detail;
      const resource = detail.resources[0];
      this.updateOnlineMedia(resource, detail.url ?? '');
    }).bindTo(document);

    DocumentService.ready().then((): void => {
      Filelist.processTriggers();
      this.registerPaginationEvents();

      new RegularEvent('click', (e: Event, trigger: HTMLAnchorElement): void => {
        e.preventDefault();

        document.dispatchEvent(new CustomEvent(fileListOpenElementBrowser, {
          detail: {
            actionUrl: trigger.href,
            identifier: trigger.dataset.identifier,
            mode: trigger.dataset.mode,
          }
        }));
      }).delegateTo(document, '.t3js-element-browser');
    });

    // Respond to multi record selection action events
    new RegularEvent('multiRecordSelection:action:edit', this.editFileMetadata).bindTo(document);
    new RegularEvent('multiRecordSelection:action:delete', this.deleteMultiple).bindTo(document);
    new RegularEvent('multiRecordSelection:action:download', this.downloadFilesAndFolders).bindTo(document);
    new RegularEvent('multiRecordSelection:action:copyMarked', (event: CustomEvent): void => {
      Filelist.submitClipboardFormWithCommand('copyMarked', event.target as HTMLButtonElement);
    }).bindTo(document);
    new RegularEvent('multiRecordSelection:action:removeMarked', (event: CustomEvent): void => {
      Filelist.submitClipboardFormWithCommand('removeMarked', event.target as HTMLButtonElement);
    }).bindTo(document);

    // Respond to browser related clearable event
    const activeSearch = (document.querySelector<HTMLInputElement>([Selectors.fileListFormSelector, Selectors.searchFieldSelector].join(' ')))?.value !== '';
    new RegularEvent('search', (event: Event): void => {
      const searchField: HTMLInputElement = event.target as HTMLInputElement;
      if (searchField.value === '' && activeSearch) {
        (searchField.closest<HTMLFormElement>(Selectors.fileListFormSelector))?.submit();
      }
    }).delegateTo(document, Selectors.searchFieldSelector);
  }

  public static submitClipboardFormWithCommand(cmd: string, target: HTMLButtonElement): void {
    const fileListForm = target.closest<HTMLFormElement>(Selectors.fileListFormSelector);
    if (!fileListForm) {
      return;
    }
    const commandField = fileListForm.querySelector<HTMLInputElement>(Selectors.commandSelector);
    if (!commandField) {
      return;
    }
    commandField.value = cmd;
    // In case we just change elements on the clipboard, we try to fetch a possible pointer from the query
    // parameters, so after the form submit, we get to the same view as before. This is not done for delete
    // commands, since this may lead to empty sites, in case all elements from the current site are deleted.
    if (cmd === 'copyMarked' || cmd === 'removeMarked') {
      const pointerField = fileListForm.querySelector<HTMLInputElement>(Selectors.pointerFieldSelector);
      const pointerValue: string = Filelist.parseQueryParameters(document.location).pointer;
      if (pointerField && pointerValue) {
        pointerField.value = pointerValue;
      }
    }
    fileListForm.submit();
  }

  protected static openInfoPopup(type: string, identifier: string): void {
    InfoWindow.showItem(type, identifier);
  }

  private static processTriggers(): void {
    const mainElement = document.querySelector<HTMLElement>('.filelist-main');
    if (mainElement === null) {
      return;
    }
    // update ModuleStateStorage to the current folder identifier
    ModuleStateStorage.update('media', mainElement.dataset.filelistCurrentIdentifier ?? '');
  }

  private static parseQueryParameters(location: Location): QueryParameters {
    const searchParams = new URLSearchParams(location.search);
    return Object.fromEntries(searchParams.entries());
  }

  private static getReturnUrl(returnUrl: string, fileUid: number | null = null): string {
    if (returnUrl === '') {
      const form = topWindow.list_frame.document.forms.namedItem('fileListForm');
      if (form !== null) {
        const formAction = new URL(form.action);
        returnUrl = formAction.pathname + formAction.search;
      } else {
        returnUrl = topWindow.list_frame.document.location.pathname + topWindow.list_frame.document.location.search;
      }
    }
    if (fileUid) {
      returnUrl += '#filelist-element-' + fileUid;
    }
    return returnUrl;
  }

  private deleteMultiple(e: CustomEvent): void {
    e.preventDefault();
    const eventDetails: ActionEventDetails = e.detail as ActionEventDetails;
    const configuration: DeleteFileMetadataConfiguration = eventDetails.configuration;
    // Use the most severe severity of the delete actions of all selected resources
    const severity = Array.from(eventDetails.checkboxes).reduce(
      (current: SeverityEnum, checkbox: HTMLInputElement): SeverityEnum => Math.max(
        current,
        Severity.fromValue(
          checkbox.closest(MultiRecordSelectionSelectors.elementSelector)
            ?.querySelector<HTMLElement>('[data-filelist-delete="true"]')
            ?.dataset.severity
        )
      ),
      SeverityEnum.warning
    );
    Modal.advanced({
      title: configuration.title || 'Delete',
      content: configuration.content || 'Are you sure you want to delete those files and folders?',
      severity: severity,
      buttons: [
        {
          text: commonLabels.get('close'),
          active: true,
          btnClass: 'btn-default',
          trigger: (modalEvent: Event, modal: ModalElement) => modal.hideModal(),
        },
        {
          text: configuration.ok || commonLabels.get('ok'),
          btnClass: 'btn-' + Severity.getCssClass(severity),
          trigger: (modalEvent: Event, modal: ModalElement) => {
            Filelist.submitClipboardFormWithCommand('delete', e.target as HTMLButtonElement);
            modal.hideModal();
          }
        }
      ]
    });
  }

  private editFileMetadata(e: CustomEvent): void {
    e.preventDefault();
    const eventDetails: ActionEventDetails = e.detail;
    const configuration: EditFileMetadataConfiguration = eventDetails.configuration;
    if (!configuration || !configuration.idField || !configuration.table) {
      return;
    }
    const list: Array<string> = [];
    let anchorUid: number | null = null;
    eventDetails.checkboxes.forEach((checkbox) => {
      const checkboxContainer = checkbox.closest<HTMLElement>(MultiRecordSelectionSelectors.elementSelector);
      if (checkboxContainer !== null && checkboxContainer.dataset[configuration.idField]) {
        list.push(checkboxContainer.dataset[configuration.idField]!);
        if (anchorUid === null) {
          const fileUid = parseInt(checkboxContainer.dataset.filelistUid ?? '', 10);
          if (fileUid > 0) {
            anchorUid = fileUid;
          }
        }
      }
    });

    if (list.length) {
      const url = new URL(topWindow.TYPO3.settings.FormEngine.moduleUrl, window.location.origin);
      url.searchParams.set('edit[' + configuration.table + '][' + list.join(',') + ']', 'edit');
      url.searchParams.set('returnUrl', Filelist.getReturnUrl(configuration.returnUrl || '', anchorUid));
      const columnsOnly = configuration.columnsOnly || [];
      columnsOnly.forEach((column, i): void => {
        url.searchParams.set('columnsOnly[' + configuration.table + '][' + i + ']', column);
      });
      window.location.href = url.toString();
    } else {
      Notification.warning('The selected elements can not be edited.');
    }
  }

  private readonly downloadFilesAndFolders = (event: CustomEvent): void => {
    event.preventDefault();

    const target: HTMLElement = event.target as HTMLElement;
    const eventDetails: ActionEventDetails = (event.detail as ActionEventDetails);
    const configuration: DownloadConfiguration = (eventDetails.configuration as DownloadConfiguration);

    const filesAndFolders: ResourceInterface[] = [];
    eventDetails.checkboxes.forEach((checkbox) => {
      if (checkbox.checked) {
        const element = checkbox.closest<HTMLInputElement>(FileListActionSelector.elementSelector)!;
        const resource = FileListActionUtility.getResourceForElement(element);
        filesAndFolders.unshift(resource);
      }
    });

    if (filesAndFolders.length) {
      this.triggerDownload(filesAndFolders, configuration.downloadUrl, target);
    } else {
      Notification.warning(labels.get('file_download.invalidSelection'));
    }
  };

  private triggerDownload(items: ResourceInterface[], downloadUrl: string, button: HTMLElement | null): void {
    if (items.length === 1) {
      const item = items.at(0)!;
      if (item.type === 'file') {
        // We deal with a single file in the selection, download directly
        this.invokeDownload(item.url ?? '', item.name);
        return;
      }
    }

    // Add notification about the download being prepared
    Notification.info(labels.get('file_download.prepare'), '', 2);
    // Store the targets' (button) content and replace with a spinner
    // icon, while the download is being prepared. Also disable the
    // button for this time to prevent the user from triggering it again.
    const targetContent: string | null = button?.innerHTML ?? null;
    if (button) {
      button.setAttribute('disabled', 'disabled');
      Icons.getIcon('spinner-circle', Icons.sizes.small).then((spinner: string): void => {
        button.innerHTML = spinner;
      });
    }

    // Configure and start the progress bar, while preparing
    const progressBar = this.getProgress();
    progressBar.start();

    const itemIdentifiers = items.map((resource) => resource.identifier);
    (new AjaxRequest(downloadUrl)).post({ items: itemIdentifiers })
      .then(async (response: AjaxResponse): Promise<void> => {
        let fileName = response.response.headers.get('Content-Disposition');
        if (!fileName) {
          const data = await response.resolve();
          if (data.success === false && data.status === 'noFiles') {
            Notification.warning(labels.get('file_download.noFiles'), labels.get('file_download.noFiles.message'), 10);
          } else {
            Notification.error(labels.get('file_download.error'));
          }
          return;
        }
        fileName = fileName.substring(fileName.indexOf(' filename=') + 10);
        const data = await response.raw().arrayBuffer();
        const blob = new Blob([data], { type: response.raw().headers.get('Content-Type') ?? undefined });
        const downloadUrl = URL.createObjectURL(blob);
        this.invokeDownload(downloadUrl, fileName);
        // Add notification about successful preparation
        Notification.success(labels.get('file_download.success'), '', 2);
      })
      .catch(() => {
        Notification.error(labels.get('file_download.error'));
      })
      .finally(() => {
        // Remove progress bar and restore target (button)
        progressBar.done();
        if (button) {
          button.removeAttribute('disabled');
          button.innerHTML = targetContent ?? '';
        }
      });
  }

  private updateOnlineMedia(resource: ResourceInterface, url: string): void {
    if (!url || !resource.uid || resource.type !== 'file') {
      return;
    }

    const progressBar = this.getProgress();
    progressBar.start();
    (new AjaxRequest(url)).post({ resource: resource })
      .then(() => {
        Notification.success(labels.get('online_media.update.success'));
      })
      .catch(() => {
        Notification.error(labels.get('online_media.update.error'));
      })
      .finally(() => {
        progressBar.done();
        window.location.reload();
      });
  }

  private invokeDownload(downloadUrl: string, fileName: string): void {
    const anchorTag = document.createElement('a');
    anchorTag.href = downloadUrl;
    anchorTag.download = fileName;
    document.body.appendChild(anchorTag);
    anchorTag.click();
    URL.revokeObjectURL(downloadUrl);
    document.body.removeChild(anchorTag);
  }

  private getProgress(): ProgressBarElement {
    if (!this.progressBar || !this.progressBar.isConnected) {
      this.progressBar = document.createElement('typo3-backend-progress-bar');
      document.querySelector('.module-loading-indicator')?.appendChild(this.progressBar);
    }
    return this.progressBar;
  }

  private readonly registerPaginationEvents = (): void => {
    document.querySelectorAll<HTMLInputElement>('.t3js-filelist-paging').forEach((trigger) => {
      trigger.addEventListener('keyup', (e: KeyboardEvent) => {
        e.preventDefault();
        let value = Number(trigger.value);
        const min = Number(trigger.min);
        const max = Number(trigger.max);
        if (min && value < min) {
          value = min;
        }
        if (max && value > max) {
          value = max;
        }
        trigger.value = value.toString(10);
        if (e.key === 'Enter' && value !== Number(trigger.dataset.currentpage)) {
          const pagingUrl = new URL(trigger.dataset.pagingUrl ?? '', window.origin);
          pagingUrl.searchParams.set('currentPage', value.toString());
          window.location.href = pagingUrl.toString();
        }
      });
    });
  };
}
