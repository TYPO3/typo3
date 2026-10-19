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
import type { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import { SeverityEnum } from './enum/severity';
import { MessageUtility } from './utility/message-utility';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import { default as Modal, type ModalElement, Sizes as ModalSizes } from './modal';
import Notification from './notification';
import FilePasteHandler from './file-paste-handler';
import ImmediateAction from '@typo3/backend/action-button/immediate-action';
import Md5 from '@typo3/backend/hashing/md5';
import '@typo3/backend/element/icon-element';
import RegularEvent from '@typo3/core/event/regular-event';
import DomHelper from '@typo3/backend/utility/dom-helper';
import { KeyTypesEnum } from '@typo3/backend/enum/key-types';
import '@typo3/backend/element/progress-bar-element';
import type { ProgressBarElement } from '@typo3/backend/element/progress-bar-element';
import { topLevelModuleImport } from '@typo3/backend/utility/top-level-module-import';
import { topWindow } from '@typo3/core/utility/top-window';
import { FormatUtility } from '@typo3/backend/utility/format-utility';
import coreLabels from '~labels/core.core';
import commonLabels from '~labels/core.common';
import fileListLabels from '~labels/filelist.mod_file_list';
import { UploadProgress } from '@typo3/backend/file-upload/upload-progress';

/**
 * Possible actions for conflicts w/ existing files
 */
enum Action {
  OVERRIDE = 'replace',
  RENAME = 'rename',
  SKIP = 'cancel',
  USE_EXISTING = 'useExisting',
}

enum Mode {
  MANAGE = 'manage',
  BROWSE = 'browse',
}

const uploadStartedEventName = 'typo3:drag-uploader:upload-started';
const uploadFinishedEventName = 'typo3:drag-uploader:upload-finished';

/**
 * Properties of a file as returned from the AJAX action; essential, this is a serialized instance of
 * \TYPO3\CMS\Core\Resource\File plus some extra properties (see FileController::flattenResultDataValue())
 */
interface UploadedFile {
  name: string;
  id: number;
  uid: number;
  icon: string;
  extension: string;
  permissions: { read: boolean; write: boolean; replace: boolean };
  size: number;
  // formatted as ddmmyy
  date: string;

  mtime: number;
  thumbUrl: string;
  type: string;
  path: string;
}

interface FileConflict {
  original: UploadedFile;
  uploaded: File;
  action: Action;
}

interface FlashMessage {
  title: string,
  message: string,
  severity: number
}

export default class DragUploader {
  public irreObjectUid: string;
  public fileList: HTMLElement;
  public fileListColumnCount: number;
  public filesExtensionsAllowed: string;
  public filesExtensionsDisallowed: string;
  public fileDenyPattern: RegExp | null;
  public maxFileSize: number;
  public trigger: HTMLElement | null;
  public target: string;
  public reloadUrl: string;
  public manualTable: boolean;

  /**
   * Array of files which are asked for being overridden
   */
  private askForOverride: Array<FileConflict> = [];

  private percentagePerFile: number = 1;
  private overallProgressBar: ProgressBarElement | null = null;

  private readonly body: HTMLElement;
  private readonly element: HTMLElement;
  private readonly dropzone: HTMLElement;
  private readonly dropzoneMask!: HTMLElement;
  /**
   * Ancestor a file has to be dragged over to show the dropzone, the whole document if null
   */
  private readonly dropzoneArea: HTMLElement | null;
  private readonly fileInput: HTMLInputElement;
  private readonly browserCapabilities: { fileReader: boolean; DnD: boolean; Progress: boolean };
  private readonly dropZoneInsertBefore: boolean;
  private queueLength!: number;
  private hasSucceededUpload: boolean = false;
  private readonly defaultAction: Action;
  private manuallyTriggered: boolean = false;

  /**
   * This property controls whether a drag was started within the document. If true, dropzones become unavailable.
   */
  private dragStartedInDocument: boolean = false;

  constructor(element: HTMLElement) {
    this.body = document.querySelector('body')!;
    this.element = element;
    this.trigger = document.querySelector(this.element.dataset.dropzoneTrigger!);
    this.defaultAction = this.element.dataset.defaultAction as Action || Action.SKIP;
    this.dropzone = document.createElement('div');
    this.dropzone.classList.add('dropzone');
    this.dropzone.setAttribute('hidden', 'hidden');
    this.irreObjectUid = this.element.dataset.fileIrreObject!;
    this.manualTable = this.element.hasAttribute('data-manual-table');
    this.dropzoneArea = this.element.dataset.dropzoneArea ? this.element.closest(this.element.dataset.dropzoneArea) : null;

    const dropZoneEscapedTarget = document.querySelector(this.element.dataset.dropzoneTarget!)!;
    if (this.irreObjectUid && DomHelper.nextAll(dropZoneEscapedTarget).length !== 0) {
      this.dropZoneInsertBefore = true;
      dropZoneEscapedTarget.before(this.dropzone);
    } else {
      this.dropZoneInsertBefore = false;
      dropZoneEscapedTarget.after(this.dropzone);
    }
    this.fileInput = document.createElement('input');
    this.fileInput.setAttribute('type', 'file');
    this.fileInput.setAttribute('multiple', 'multiple');
    this.fileInput.setAttribute('name', 'files[]');
    this.fileInput.classList.add('upload-file-picker');
    this.body.append(this.fileInput);

    this.fileList = document.querySelector(this.element.dataset.progressContainer!)!;
    this.fileListColumnCount = this.fileList?.querySelectorAll('thead tr:first-child th').length + 1;
    this.filesExtensionsAllowed = this.element.dataset.fileAllowed!;
    this.filesExtensionsDisallowed = this.element.dataset.fileDisallowed!;
    this.fileDenyPattern = this.element.dataset.fileDenyPattern ? new RegExp(this.element.dataset.fileDenyPattern, 'i') : null;
    this.maxFileSize = parseInt(this.element.dataset.maxFileSize ?? '', 10);
    this.target = this.element.dataset.targetFolder!;
    this.reloadUrl = this.element.dataset.reloadUrl!;

    this.browserCapabilities = {
      fileReader: typeof FileReader !== 'undefined',
      DnD: 'draggable' in document.createElement('span'),
      Progress: 'upload' in new XMLHttpRequest,
    };


    if (!this.browserCapabilities.DnD) {
      console.warn('Browser has no Drag and drop capabilities; cannot initialize DragUploader');
      return;
    }

    this.body.addEventListener('dragstart', (): void => {
      this.dragStartedInDocument = true;
    });
    this.body.addEventListener('dragover', this.dragFileIntoDocument);
    this.body.addEventListener('dragend', this.dragAborted);
    this.body.addEventListener('drop', this.ignoreDrop);

    this.dropzone.innerHTML = ('<button type="button" class="dropzone-hint" aria-labelledby="dropzone-title">' +
      '<div class="dropzone-hint-media">' +
      '<div class="dropzone-hint-icon"></div>' +
      '</div>' +
      '<div class="dropzone-hint-body">' +
      '<h3 id="dropzone-title" class="dropzone-hint-title">' +
      coreLabels.get('file_upload.dropzonehint.title') +
      '</h3>' +
      '<p class="dropzone-hint-message">' +
      coreLabels.get('file_upload.dropzonehint.message', {
        u: chunks => '<u>' + chunks.join('') + '</u>',
      }) +
      '</p>' +
      '</div>' +
      '</div>'
    );

    this.dropzoneMask = document.createElement('div');
    this.dropzoneMask.classList.add('dropzone-mask');
    this.dropzone.append(this.dropzoneMask);

    this.dropzone.addEventListener('dragenter', this.fileInDropzone);
    this.dropzoneMask.addEventListener('dragenter', this.fileInDropzone);
    this.dropzoneMask.addEventListener('dragleave', this.fileOutOfDropzone);
    this.dropzoneMask.addEventListener('drop', (ev: Event) => this.handleDrop(<DragEvent>ev));

    this.dropzone.addEventListener('click', () => {
      this.fileInput.click();
    });

    const dropzoneCloseButton = document.createElement('button');
    dropzoneCloseButton.classList.add('dropzone-close');
    dropzoneCloseButton.type = 'button';
    dropzoneCloseButton.setAttribute('aria-label', coreLabels.get('file_upload.dropzone.close'));
    dropzoneCloseButton.addEventListener('click', this.hideDropzone);
    this.dropzone.append(dropzoneCloseButton);

    document.addEventListener(uploadFinishedEventName, this.closeDropzone);

    if (this.element.hasAttribute('data-upload-on-paste')) {
      this.registerPasteTarget();
    }

    // no filelist then create own progress table
    if (this.fileList === null) {
      this.fileList = document.createElement('table');
      this.fileList.setAttribute('id', 'typo3-filelist');
      this.fileList.classList.add('table', 'table-striped', 'table-hover', 'upload-queue');
      this.fileList.innerHTML = '<tbody></tbody>';
      const $tableContainer = document.createElement('div');
      $tableContainer.classList.add('table-fit');
      $tableContainer.setAttribute('hidden', 'hidden');
      $tableContainer.append(this.fileList);

      if (this.dropZoneInsertBefore) {
        this.dropzone.after($tableContainer);
      } else {
        this.dropzone.before($tableContainer);
      }
      this.fileListColumnCount = 8;
      this.manualTable = true;
    }

    this.fileInput.addEventListener('change', (event: Event) => {
      this.hideDropzone(event);
      this.processFiles(this.fileInput.files!);
    });

    // Allow the user to hide the dropzone with the "Escape" key
    document.addEventListener('keydown', (event: KeyboardEvent): void => {
      if (event.key === KeyTypesEnum.ENTER && !this.dropzone.hasAttribute('hidden')) {
        this.hideDropzone(event);
      }
    });

    this.bindUploadButton(this.trigger !== null ? this.trigger : this.element);
  }

  public static init(): void {
    const observer = new MutationObserver((mutations: MutationRecord[]): void => {
      for (const mutation of mutations) {
        if (mutation.type === 'childList') {
          for (const node of [...mutation.addedNodes.values()]) {
            if (!(node instanceof HTMLElement)) {
              continue;
            }
            if (node.matches('.t3js-drag-uploader')) {
              new DragUploader(node);
            } else {
              node.querySelectorAll<HTMLElement>('.t3js-drag-uploader').forEach((element): void => {
                new DragUploader(element);
              });
            }
          }
        }
      }
    });
    observer.observe(document, { childList: true, subtree: true });

    DocumentService.ready().then((): void => {
      document.querySelectorAll<HTMLElement>('.t3js-drag-uploader').forEach((element): void => {
        new DragUploader(element);
      });
    });
  }

  /**
   * @param {string} irreObject
   * @param {UploadedFile} file
   */
  public static addFileToIrre(irreObject: string, file: UploadedFile): void {
    const message = {
      actionName: 'typo3:foreignRelation:insert',
      objectGroup: irreObject,
      table: 'sys_file',
      uid: file.uid,
    };
    MessageUtility.send(message);
  }

  public showDropzone(): void {
    this.dropzone.removeAttribute('hidden');
  }

  public closeDropzone = (): void => {
    this.dropzone.hidden = true;
    this.dropzone.classList.remove('drop-status-ok');

    if (this.irreObjectUid !== undefined) {
      // Hide artificial file table in IRRE context
      this.fileList.parentElement!.hidden = true;
    }
    // User manually hides the dropzone, so we can reset the flag
    this.manuallyTriggered = false;
  };

  /**
   *
   * @param {Event} event
   */
  public hideDropzone = (event: Event): void => {
    event.stopPropagation();
    event.preventDefault();
    this.closeDropzone();
  };

  /**
   * @param {Event} event
   * @returns {boolean}
   */
  public dragFileIntoDocument = (event: DragEvent): boolean => {
    if (this.dragStartedInDocument) {
      return false;
    }

    if (!event.dataTransfer!.types.includes('Files')) {
      // Not a file upload (item drag)
      return false;
    }

    event.stopPropagation();
    event.preventDefault();
    const target = event.target instanceof Node ? event.target : null;
    if (this.dropzoneArea !== null && !this.dropzoneArea.contains(target)) {
      // Every uploader of the document handles the event, so the drop effect must not depend on the one running last
      const targetElement = target instanceof Element ? target : target?.parentElement;
      event.dataTransfer!.dropEffect = targetElement?.closest('.dropzone:not([hidden])') ? 'copy' : 'none';
      this.fileOutOfDropzone();
      return false;
    }
    (event.currentTarget as HTMLElement).classList.add('drop-in-progress');
    // Only show dropzone in case $element is currently visible. This prevents
    // use cases, such as opening the dropzone in a non visible tab in FormEngine.
    if (this.element.offsetParent) {
      this.showDropzone();
    }
    return false;
  };

  /**
   *
   * @param {Event} event
   * @returns {Boolean}
   */
  public dragAborted = (event: Event): boolean => {
    event.stopPropagation();
    event.preventDefault();
    (event.currentTarget as HTMLElement).classList.remove('drop-in-progress');
    this.dragStartedInDocument = false;
    return false;
  };

  public ignoreDrop = (event: Event): boolean => {
    // stops the browser from redirecting.
    event.stopPropagation();
    event.preventDefault();
    this.dragAborted(event);
    return false;
  };

  public handleDrop = (event: DragEvent): void => {
    this.ignoreDrop(event);
    this.hideDropzone(event);
    this.processFiles(event.dataTransfer!.files);
  };

  /**
   * @param {FileList} files
   */
  public async processFiles(files: FileList | File[]): Promise<void> {
    const candidates = Array.from(files);
    // The files of the picker are gone once it is reset
    this.fileInput.value = '';
    const errors = await Promise.all(candidates.map((file: File): Promise<string | null> => this.validateFile(file)));
    const validFiles: File[] = [];
    candidates.forEach((file: File, index: number): void => {
      if (errors[index] === null) {
        validFiles.push(file);
      } else {
        Notification.error(coreLabels.get('file_upload.notUploaded.title'), errors[index]);
      }
    });
    if (validFiles.length === 0) {
      return;
    }

    this.queueLength = validFiles.length;
    this.hasSucceededUpload = false;
    this.element.dispatchEvent(new CustomEvent(uploadStartedEventName, { bubbles: true }));

    if (this.fileList.parentElement!.hasAttribute('hidden')) {
      // Show the filelist (table)
      this.fileList.parentElement!.removeAttribute('hidden');
      // Remove hidden state from table container (also makes column selection etc. visible)
      this.fileList.closest('.t3-filelist-container')?.classList.remove('hidden');
      // Hide the information container
      this.fileList.closest('.filelist-main')?.querySelector('.t3-filelist-info-container')?.setAttribute('hidden', 'hidden');
    }

    this.overallProgressBar = document.createElement('typo3-backend-progress-bar');
    document.body.appendChild(this.overallProgressBar);
    this.overallProgressBar.start();
    this.percentagePerFile = 1 / validFiles.length;

    // Check for each file if is already exist before adding it to the queue
    const ajaxCalls: Promise<void>[] = [];
    validFiles.forEach((file) => {
      const request = new AjaxRequest(TYPO3.settings.ajaxUrls.file_exists).withQueryArguments({
        fileName: file.name,
        fileTarget: this.target,
      }).get({ cache: 'no-cache' }).then(async (response: AjaxResponse): Promise<void> => {
        const data = await response.resolve();
        const fileExists = typeof data.uid !== 'undefined';
        if (fileExists) {
          this.askForOverride.push({
            original: data,
            uploaded: file,
            action: this.irreObjectUid ? Action.USE_EXISTING : this.getDefaultActionForFile(data),
          });
          if (this.overallProgressBar) {
            this.overallProgressBar.inc(this.percentagePerFile);
          }
        } else {
          new FileQueueItem(this, file, Action.SKIP, this.fileList.dataset.mode === Mode.BROWSE ? Mode.BROWSE : Mode.MANAGE);
        }
      }).catch((): void => {
        // The file is not uploaded, the upload must finish nevertheless
        if (this.overallProgressBar) {
          this.overallProgressBar.inc(this.percentagePerFile);
        }
        this.decrementQueueLength();
      });
      ajaxCalls.push(request);
    });

    Promise.all(ajaxCalls).then(async (): Promise<void> => {
      await this.drawOverrideModal();
      if (this.overallProgressBar) {
        this.overallProgressBar.done();
      }
    });
  }

  public fileInDropzone = (): void => {
    this.dropzone.classList.add('drop-status-ok');
  };

  public fileOutOfDropzone = (): void => {
    this.dropzone.classList.remove('drop-status-ok');
    // In case dropzone was not manually triggered and this is no manual (fake) table, hide it when leaving
    if (!this.manuallyTriggered) {
      this.dropzone.setAttribute('hidden', 'hidden');
    }
  };

  /**
   * Bind file picker to default upload button
   *
   * @param {Object} button
   */
  public bindUploadButton(button: HTMLElement): void {
    button.addEventListener('click', (event: Event) => {
      event.preventDefault();
      this.fileInput.click();
      // In case user manually triggers the dropzone, we add a flag
      this.manuallyTriggered = true;
    });
  }

  /**
   * Decrements the queue and renders a flash message if queue is empty
   */
  public decrementQueueLength(messages?: FlashMessage[], uploadSucceeded: boolean = false): void {
    if (this.queueLength > 0) {
      this.queueLength--;
      if (uploadSucceeded) {
        this.hasSucceededUpload = true;
      }
      if (this.queueLength === 0) {
        // Dispatched on the uploader, so the elements around it can tell which upload has finished
        (this.element.isConnected ? this.element : document).dispatchEvent(new CustomEvent(uploadFinishedEventName, { bubbles: true }));

        const timeout: number = messages && messages.length ? 5000 : 0;
        if (timeout) {
          for (const flashMessage of messages!) {
            Notification.showMessage(flashMessage.title, flashMessage.message, flashMessage.severity);
          }
        }

        if (this.reloadUrl && this.hasSucceededUpload) {
          // After 5 seconds (when flash messages have disappeared), provide the user the option to reload the module
          setTimeout(() => {
            Notification.info(
              coreLabels.get('file_upload.reload.filelist'),
              coreLabels.get('file_upload.reload.filelist.message'),
              10,
              [
                {
                  label: coreLabels.get('file_upload.reload.filelist.actions.dismiss'),
                },
                {
                  label: coreLabels.get('file_upload.reload.filelist.actions.reload'),
                  action: new ImmediateAction((): void => {
                    topWindow.list_frame.document.location.href = this.reloadUrl;
                  })
                }
              ]
            );
          }, timeout);
        }
      }
    }
  }

  /**
   * Renders the modal for existing files
   */
  public async drawOverrideModal(): Promise<void> {
    const amountOfItems = Object.keys(this.askForOverride).length;
    if (amountOfItems === 0) {
      return;
    }
    await topLevelModuleImport('@typo3/backend/element/datetime-element.js');
    const $modalContent = document.createElement('div');
    let htmlContent = `
      <p>${coreLabels.get('file_upload.existingfiles.description')}</p>
      <table class="table">
        <thead>
          <tr>
            <th></th>
            <th>${coreLabels.get('file_upload.header.originalFile')}</th>
            <th>${coreLabels.get('file_upload.header.uploadedFile')}</th>
            <th>${coreLabels.get('file_upload.header.action')}</th>
          </tr>
        </thead>
        <tbody>
    `;
    for (let i = 0; i < amountOfItems; ++i) {
      const defaultAction = this.getDefaultActionForFile(this.askForOverride[i].original);
      const $record = `
        <tr>
          <td>
  ${this.askForOverride[i].original.thumbUrl !== ''
    ? `<img src="${this.askForOverride[i].original.thumbUrl}" height="40" />`
    : this.askForOverride[i].original.icon}
          </td>
          <td>
            ${this.askForOverride[i].original.name} (${FormatUtility.fileSizeAsString(this.askForOverride[i].original.size)})<br />
            <typo3-backend-datetime datetime="${this.askForOverride[i].original.mtime}" format="datetime"></typo3-backend-datetime>
          </td>
          <td>
            ${this.askForOverride[i].uploaded.name} (${FormatUtility.fileSizeAsString(this.askForOverride[i].uploaded.size)})<br />
            <typo3-backend-datetime datetime="${Math.floor(this.askForOverride[i].uploaded.lastModified / 1000)}" format="datetime"></typo3-backend-datetime>
          </td>
          <td>
            <select class="form-select t3js-actions" data-override="${i}">
              ${this.irreObjectUid ? `<option value="${Action.USE_EXISTING}">${coreLabels.get('file_upload.actions.use_existing')}</option>` : ''}
              <option value="${Action.SKIP}" ${defaultAction === Action.SKIP ? 'selected' : ''}>${coreLabels.get('file_upload.actions.skip')}</option>
              <option value="${Action.RENAME}" ${defaultAction === Action.RENAME ? 'selected' : ''}>${coreLabels.get('file_upload.actions.rename')}</option>
              ${this.askForOverride[i].original.permissions.replace ? `<option value="${Action.OVERRIDE}" ${defaultAction === Action.OVERRIDE ? 'selected' : ''}>${coreLabels.get('file_upload.actions.override')}</option>` : ''}
            </select>
          </td>
        </tr>
      `;
      htmlContent += $record;
    }

    htmlContent += '</tbody></table>';
    $modalContent.innerHTML = htmlContent;
    const allFilesReplaceable = this.askForOverride.every((fileConflict) => fileConflict.original.permissions.replace);

    const modal = Modal.advanced({
      title: coreLabels.get('file_upload.existingfiles.title'),
      content: $modalContent,
      severity: SeverityEnum.warning,
      buttons: [
        {
          text: coreLabels.get('file_upload.button.cancel') || 'Cancel',
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: coreLabels.get('file_upload.button.continue') || 'Continue with selected actions',
          btnClass: 'btn-warning',
          name: 'continue',
        },
      ],
      additionalCssClasses: ['modal-inner-scroll'],
      size: ModalSizes.large,
      callback: (modal: ModalElement): void => {
        const modalFooter = modal.querySelector('.modal-footer')!;

        const allActionLabel = document.createElement('label');
        allActionLabel.textContent = coreLabels.get('file_upload.actions.all.label');

        const allActionSelect = document.createElement('span');
        allActionSelect.innerHTML = `
          <select class="form-select t3js-actions-all">
            <option value="" selected>${coreLabels.get('file_upload.actions.all.empty')}</option>
            ${this.irreObjectUid ? `<option value="${Action.USE_EXISTING}">${coreLabels.get('file_upload.actions.all.use_existing')}</option>` : ''}
            <option value="${Action.SKIP}">${coreLabels.get('file_upload.actions.all.skip')}</option>
            <option value="${Action.RENAME}">${coreLabels.get('file_upload.actions.all.rename')}</option>
            ${allFilesReplaceable ? `<option value="${Action.OVERRIDE}">${coreLabels.get('file_upload.actions.all.override')}</option>` : ''}
          </select>
        `;

        modalFooter.prepend(allActionLabel, allActionSelect);
      }
    });

    new RegularEvent('change', (event: Event, target: HTMLSelectElement) => {
      if (target.value !== '') {
        // mass action was selected, apply action to every file
        for (const select of modal.querySelectorAll<HTMLSelectElement>('.t3js-actions')) {
          const index = parseInt(select.dataset.override ?? '', 10);
          select.value = target.value;
          select.disabled = true;
          this.askForOverride[index].action = <Action>select.value;
        }
      } else {
        modal.querySelectorAll<HTMLSelectElement>('.t3js-actions').forEach((select) => select.disabled = false);
      }
    }).delegateTo(modal, '.t3js-actions-all');

    new RegularEvent('change', (event: Event) => {
      const actionSelect = event.target as HTMLSelectElement,
        index = parseInt(actionSelect.dataset.override ?? '', 10);
      this.askForOverride[index].action = <Action>actionSelect.value;
    }).delegateTo(modal, '.t3js-actions');

    modal.addEventListener('button.clicked', (e: Event): void => {
      const button = e.target as HTMLButtonElement;
      if (button.name === 'cancel') {
        Modal.dismiss();
      } else if (button.name === 'continue') {
        for (const fileInfo of this.askForOverride) {
          if (fileInfo.action === Action.USE_EXISTING) {
            DragUploader.addFileToIrre(
              this.irreObjectUid,
              fileInfo.original,
            );
            this.decrementQueueLength();
          } else if (fileInfo.action === Action.SKIP) {
            this.decrementQueueLength();
          } else {
            new FileQueueItem(this, fileInfo.uploaded, fileInfo.action, this.fileList.dataset.mode === Mode.BROWSE ? Mode.BROWSE : Mode.MANAGE);
          }
        }
        this.askForOverride = [];
        modal.hideModal();
      }
    });

    modal.addEventListener('typo3-modal-hidden', () => {
      // None of the files left, e.g. after cancelling the modal, is uploaded
      for (let i = 0; i < this.askForOverride.length; i++) {
        this.decrementQueueLength();
      }
      this.askForOverride = [];
    });
  }

  private getDefaultActionForFile(file: UploadedFile): Action {
    if (this.defaultAction === Action.OVERRIDE && !file.permissions.replace) {
      return Action.SKIP;
    }
    return this.defaultAction;
  }

  /**
   * @returns the reason why the file cannot be uploaded, null if it can be uploaded
   */
  private async validateFile(file: File): Promise<string | null> {
    if (!await this.isReadable(file)) {
      return coreLabels.get('file_upload.notUploaded.unreadable', {
        '0': file.name,
      });
    }
    const extension = file.name.split('.').pop()!.toLowerCase();
    if (this.maxFileSize > 0 && file.size > this.maxFileSize) {
      return coreLabels.get('file_upload.maxFileSizeExceeded', {
        '0': file.name,
        '1': FormatUtility.fileSizeAsString(this.maxFileSize),
      });
    }
    if (this.fileDenyPattern && file.name.match(this.fileDenyPattern)) {
      return coreLabels.get('file_upload.fileNotAllowed', {
        '0': file.name,
      });
    }
    if (this.filesExtensionsAllowed && !this.filesExtensionsAllowed.split(',').includes(extension)) {
      return coreLabels.get('file_upload.notUploaded.extensionExpected', {
        '0': file.name,
        '1': this.filesExtensionsAllowed.split(',').join(', '),
      });
    }
    if (this.filesExtensionsDisallowed && this.filesExtensionsDisallowed.split(',').includes(extension)) {
      return coreLabels.get('file_upload.notUploaded.extensionDisallowed', {
        '0': file.name,
        '1': extension,
      });
    }
    return null;
  }

  /**
   * A folder, e.g. one dropped from the desktop, is handed over as a file, but reading it fails
   */
  private async isReadable(file: File): Promise<boolean> {
    try {
      // Slicing an empty file reads nothing, so it is read as a whole
      await (file.size === 0 ? file : file.slice(0, 1)).arrayBuffer();
      return true;
    } catch {
      return false;
    }
  }

  private registerPasteTarget(): void {
    if (this.element.dataset.uploadOnPaste !== 'field') {
      FilePasteHandler.register({
        scope: null,
        label: '',
        // A replaced uploader, e.g. of a previously shown folder, must not receive the files
        isAvailable: (): boolean => this.element.isConnected,
        receive: (files: File[]): void => {
          this.processFiles(files);
        },
      });
      return;
    }
    // The dropzone is placed next to the field, their common parent wraps the whole field
    const scope = this.dropzone.parentElement!;
    FilePasteHandler.register({
      scope,
      label: scope.closest('fieldset')?.querySelector(':scope > legend')?.textContent.trim() ?? '',
      isAvailable: (): boolean => this.element.offsetParent !== null,
      receive: (files: File[]): void => {
        scope.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        this.processFiles(files);
      },
    });
  }
}

class FileQueueItem {
  private readonly row: HTMLElement;
  private readonly mode: Mode;
  private readonly file: File;
  private readonly override: Action;
  private readonly selector: HTMLElement | null = null;
  private readonly iconCol: HTMLElement;
  private readonly fileName: HTMLElement;
  private readonly progress: UploadProgress;
  private readonly dragUploader: DragUploader;

  constructor(dragUploader: DragUploader, file: File, override: Action, mode: Mode) {
    this.dragUploader = dragUploader;
    this.file = file;
    this.override = override;
    this.mode = mode;

    this.row = document.createElement('tr');
    this.row.classList.add('upload-queue-item');

    if (!this.dragUploader.manualTable) {
      // Add selector cell, if this is a real table (e.g. not in FormEngine)
      this.selector = document.createElement('td');
      this.selector.classList.add('col-checkbox');
      this.row.append(this.selector);
    }
    this.iconCol = document.createElement('td');
    this.iconCol.classList.add('col-icon');
    this.row.append(this.iconCol);

    this.fileName = document.createElement('td');
    this.fileName.classList.add('col-title', 'col-responsive');
    this.fileName.textContent = file.name;
    this.row.append(this.fileName);

    this.progress = new UploadProgress(this.dragUploader.fileListColumnCount - this.row.querySelectorAll('td').length);
    this.row.append(this.progress.cell);

    // position queue item in filelist
    if (this.dragUploader.fileList.querySelectorAll('tbody tr.upload-queue-item').length === 0) {
      this.dragUploader.fileList.querySelector('tbody')!.prepend(this.row);
      this.row.classList.add('last');
    } else {
      this.dragUploader.fileList.querySelector('tbody tr.upload-queue-item:first-child')!.before(this.row);
    }

    // Set a disabled checkbox to the selector column, if available
    if (this.selector) {
      this.selector.innerHTML = (
        '<span class="form-check form-check-type-toggle">' +
        '<input type="checkbox" class="form-check-input t3js-multi-record-selection-check" disabled/>' +
        '</span>'
      );
    }

    // set dummy file icon
    this.iconCol.innerHTML = '<typo3-backend-icon identifier="mimetypes-other-other" />';

    this.progress.update(null, '- ' + FormatUtility.fileSizeAsString(this.file.size));

    const formData = new FormData();
    formData.append('data[upload][1][target]', this.dragUploader.target);
    formData.append('data[upload][1][data]', '1');
    formData.append('overwriteExistingFiles', this.override);
    formData.append('redirect', '');
    formData.append('upload_1', this.file);

    // We use XMLHttpRequest as we need the `progress` event which isn't supported by fetch()
    const xhr = new XMLHttpRequest();
    xhr.onreadystatechange = (): void => {
      if (xhr.readyState === XMLHttpRequest.DONE) {
        if (xhr.status === 200) {
          try {
            const response = JSON.parse(xhr.responseText);
            if (!response.hasErrors) {
              this.uploadSuccess(response);
            } else {
              this.uploadError(xhr);
            }
          }
          catch {
            // In case JSON can not be parsed, the upload failed due to server errors,
            // e.g. "POST Content-Length exceeds limit". Just handle as upload error.
            this.uploadError(xhr);
          }
        } else {
          this.uploadError(xhr);
        }
      }
    };
    xhr.upload.addEventListener('progress', (e: ProgressEvent) => this.updateProgress(e));
    xhr.open('POST', TYPO3.settings.ajaxUrls.file_process);
    xhr.send(formData);
  }

  /**
   * @param {XMLHttpRequest} response
   */
  public uploadError(response: XMLHttpRequest): void {
    this.progress.finalize(SeverityEnum.error, coreLabels.get('file_upload.uploadFailed', {
      '0': this.file.name
    }));

    try {
      const jsonResponse = JSON.parse(response.responseText);
      const messages = jsonResponse.messages as FlashMessage[];
      if (messages && messages.length) {
        for (const flashMessage of messages) {
          Notification.showMessage(flashMessage.title, flashMessage.message, flashMessage.severity, 10);
        }
      }
    } catch {
      // do nothing in case JSON could not be parsed
    }

    this.dragUploader.decrementQueueLength();
    this.dragUploader.trigger?.dispatchEvent(new CustomEvent('uploadError', { detail: [this, response] }));
  }

  /**
   * @param {ProgressEvent} event
   */
  public updateProgress(event: ProgressEvent): void {
    const percentage = Math.round((event.loaded / event.total) * 100);
    this.progress.update(percentage, `${coreLabels.get('file_upload.upload-in-progress')} ${percentage}%`);
    this.dragUploader.trigger?.dispatchEvent(new CustomEvent('updateProgress', { detail: [this, percentage, event] }));
  }

  /**
   * @param {{upload?: UploadedFile[]}} data
   */
  public uploadSuccess(data: { upload?: UploadedFile[], messages?: FlashMessage[] }): void {
    if (data.upload) {
      this.dragUploader.decrementQueueLength(data.messages, true);
      this.row.setAttribute('data-type', 'file');
      this.row.setAttribute('data-file-uid', String(data.upload[0].uid));
      this.fileName.textContent = data.upload[0].name;
      this.progress.finalize(SeverityEnum.ok, coreLabels.get('file_upload.uploadSucceeded'));

      const combinedIdentifier: string = String(data.upload[0].id);

      // Enable checkbox, if available
      if (this.selector) {
        const checkbox = this.selector.querySelector('input');
        if (checkbox) {
          checkbox.removeAttribute('disabled');
          checkbox.setAttribute('name', 'CBC[_FILE|' + Md5.hash(combinedIdentifier) + ']');
          checkbox.setAttribute('value', combinedIdentifier);
        }
      }

      // replace file icon
      if (data.upload[0].icon) {
        this.iconCol
          .innerHTML = (
            '<button type="button" class="btn btn-link" data-contextmenu-trigger="click" data-contextmenu-uid="'
            + combinedIdentifier + '" data-contextmenu-table="sys_file" aria-label="'
            + coreLabels.get('labels.contextMenu.open') + '">'
            + data.upload[0].icon + '</span></button>'
          );
      }

      if (this.dragUploader.irreObjectUid) {
        DragUploader.addFileToIrre(
          this.dragUploader.irreObjectUid,
          data.upload[0],
        );
        setTimeout(
          () => {
            this.row.remove();
            if (this.dragUploader.fileList.querySelectorAll('tr').length === 0) {
              this.dragUploader.fileList.setAttribute('hidden', 'hidden');
              this.dragUploader.fileList.closest('.t3-filelist-container')?.classList.add('hidden');
              this.dragUploader.trigger?.dispatchEvent(new CustomEvent('uploadSuccess', { detail: [this, data] }));
            }
          },
          3000);
      } else {
        setTimeout(
          () => {
            this.showFileInfo(data.upload![0]);
            this.dragUploader.trigger?.dispatchEvent(new CustomEvent('uploadSuccess', { detail: [this, data] }));
          },
          3000);
      }
    }
  }

  /**
   * @param {UploadedFile} fileInfo
   */
  public showFileInfo(fileInfo: UploadedFile): void {
    this.progress.remove();
    if ((document.querySelector<HTMLInputElement>('#filelist-searchterm'))?.value) {
      // When search is active, the PATH column is always present so we add it
      const pathColumn = document.createElement('td');
      pathColumn.textContent = fileInfo.path;
      this.row.append(pathColumn);
    }
    // Controls column is deliberately empty
    const controlsColumn = document.createElement('td');
    controlsColumn.classList.add('col-control');
    this.row.append(controlsColumn);

    const fileExtColumn = document.createElement('td');
    fileExtColumn.textContent = commonLabels.get('file') + ' (' + fileInfo.extension.toUpperCase() + ')';
    this.row.append(fileExtColumn);

    const fileSizeColumn = document.createElement('td');
    fileSizeColumn.textContent = FormatUtility.fileSizeAsString(fileInfo.size);
    this.row.append(fileSizeColumn);

    if (this.mode === Mode.MANAGE) {
      let permissions = '';
      if (fileInfo.permissions.read) {
        permissions += '<strong class="text-danger">' + fileListLabels.get('read') + '</strong>';
      }
      if (fileInfo.permissions.write) {
        permissions += '<strong class="text-danger">' + fileListLabels.get('write') + '</strong>';
      }

      const permissionsColumn = document.createElement('td');
      permissionsColumn.innerHTML = permissions;
      this.row.append(permissionsColumn);

      const emptyColumn = document.createElement('td');
      emptyColumn.textContent = '-';
      this.row.append(emptyColumn);
    }

    // add spacing cells when more columns are displayed (column selector)
    for (let i = this.row.querySelectorAll('td').length; i < this.dragUploader.fileListColumnCount; i++) {
      this.row.append(document.createElement('td'));
    }
  }
}

DragUploader.init();
