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

import { SeverityEnum } from '@typo3/backend/enum/severity';
import Severity from '@typo3/backend/severity';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import Notification from '@typo3/backend/notification';
import Modal from '@typo3/backend/modal';
import Md5 from '@typo3/backend/hashing/md5';
import { fileListOpenElementBrowser } from '@typo3/filelist/file-list';
import { FileListActionEvent, type FileListActionDetail, FileListActionUtility } from './file-list-actions';
import { topWindow } from '@typo3/core/utility/top-window';
import coreCoreLabels from '~labels/core.core';
import coreCommonLabels from '~labels/core.common';

/**
 * Module: @typo3/filelist/context-menu-actions
 *
 * JavaScript to handle filelist actions from context menu
 * @exports @typo3/filelist/context-menu-actions
 */
class ContextMenuActions {
  public static getReturnUrl(fileUid: number | null = null): string {
    let returnUrl = topWindow.list_frame.document.location.pathname + topWindow.list_frame.document.location.search;
    if (fileUid) {
      returnUrl += '#filelist-element-' + fileUid;
    }
    return encodeURIComponent(returnUrl);
  }

  public static triggerFileDownload(downloadUrl: string, fileName: string, revokeObjectURL: boolean = false): void {
    const anchorTag = document.createElement('a');
    anchorTag.href = downloadUrl;
    anchorTag.download = fileName;
    document.body.appendChild(anchorTag);
    anchorTag.click();
    if (revokeObjectURL) {
      URL.revokeObjectURL(downloadUrl);
    }
    document.body.removeChild(anchorTag);
    // Add notification about successful preparation
    Notification.success(coreCoreLabels.get('file_download.success'), '', 2);
  }

  public static renameFile(table: string, uid: string, dataset: DOMStringMap): void {
    (async () => {
      await import('@typo3/filelist/file-list-rename-handler');
      const resource = FileListActionUtility.createResourceFromContextDataset(dataset);
      const detail: FileListActionDetail = {
        event: null,
        trigger: null,
        action: FileListActionEvent.rename,
        resources: [resource],
        url: null,
        originalAction: null
      };
      document.dispatchEvent(new CustomEvent(FileListActionEvent.rename, { detail: detail }));
    })();
  }

  public static replaceFile(table: string, uid: string, dataset: DOMStringMap): void {
    (async () => {
      await import('@typo3/filelist/file-list-replace-handler');
      const resource = FileListActionUtility.createResourceFromContextDataset(dataset);
      const detail: FileListActionDetail = {
        event: null,
        trigger: null,
        action: FileListActionEvent.rename,
        resources: [resource],
        url: null,
        originalAction: null
      };
      document.dispatchEvent(new CustomEvent(FileListActionEvent.replace, { detail: detail }));
    })();
  }

  public static editFile(table: string, uid: string, dataset: DOMStringMap): void {
    const actionUrl: string = dataset.actionUrl ?? '';
    topWindow.TYPO3.Backend.ContentContainer.setUrl(
      actionUrl + '&target=' + encodeURIComponent(uid) + '&returnUrl=' + ContextMenuActions.getReturnUrl(),
    );
  }

  public static editMetadata(table: string, uid: string, dataset: DOMStringMap): void {
    const resource = FileListActionUtility.createResourceFromContextDataset(dataset);
    if (!resource.metaUid) {
      return;
    }
    topWindow.TYPO3.Backend.ContentContainer.setUrl(
      topWindow.TYPO3.settings.FormEngine.moduleUrl
      + '&edit[sys_file_metadata][' + resource.metaUid + ']=edit'
      + '&module=' + encodeURIComponent(topWindow.TYPO3.ModuleMenu.App.getCurrentModule() ?? '')
      + '&returnUrl=' + ContextMenuActions.getReturnUrl(resource.uid)
    );
  }

  public static openInfoPopUp(table: string, uid: string): void {
    // Files and folders
    topWindow.TYPO3.InfoWindow.showItem('_FILE', uid);
  }

  public static createFolder(table: string, uid: string, dataset: DOMStringMap): void {
    topWindow.TYPO3.Backend.ContentContainer.get().document.dispatchEvent(new CustomEvent(fileListOpenElementBrowser, {
      detail: {
        actionUrl: dataset.actionUrl,
        identifier: dataset.identifier,
        mode: dataset.mode,
      }
    }));
  }

  public static createFile(table: string, uid: string, dataset: DOMStringMap): void {
    topWindow.TYPO3.Backend.ContentContainer.get().document.dispatchEvent(new CustomEvent(fileListOpenElementBrowser, {
      detail: {
        actionUrl: dataset.actionUrl,
        identifier: dataset.identifier,
        mode: dataset.mode,
      }
    }));
  }

  public static downloadFile(table: string, uid: string, dataset: DOMStringMap): void {
    ContextMenuActions.triggerFileDownload(dataset.url ?? '', dataset.name ?? '');
  }

  public static downloadFolder(table: string, uid: string, dataset: DOMStringMap): void {
    // Add notification about the download being prepared
    Notification.info(coreCoreLabels.get('file_download.prepare'), '', 2);
    const actionUrl: string = dataset.actionUrl ?? '';
    (new AjaxRequest(actionUrl)).post({ items: [uid] })
      .then(async (response): Promise<void> => {
        let fileName = response.response.headers.get('Content-Disposition');
        if (!fileName) {
          const data = await response.resolve();
          if (data.success === false && data.status === 'noFiles') {
            Notification.warning(coreCoreLabels.get('file_download.noFiles'), coreCoreLabels.get('file_download.noFiles.message'), 10);
          } else {
            Notification.error(coreCoreLabels.get('file_download.error'));
          }
          return;
        }
        fileName = fileName.substring(fileName.indexOf(' filename=') + 10);
        const data = await response.raw().arrayBuffer();
        const blob = new Blob([data], { type: response.raw().headers.get('Content-Type') ?? undefined });
        ContextMenuActions.triggerFileDownload(URL.createObjectURL(blob), fileName, true);
      })
      .catch(() => {
        Notification.error(coreCoreLabels.get('file_download.error'));
      });
  }

  public static createFilemount(table: string, uid: string): void {
    if (uid.split(':').length !== 2) {
      return;
    }
    topWindow.TYPO3.Backend.ContentContainer.setUrl(
      topWindow.TYPO3.settings.FormEngine.moduleUrl
      + '&edit[sys_filemounts][0]=new'
      + '&defVals[sys_filemounts][identifier]=' + encodeURIComponent(uid)
      + '&returnUrl=' + ContextMenuActions.getReturnUrl()
    );
  }

  public static deleteFile(table: string, uid: string, dataset: DOMStringMap): void {
    const performDelete = () => {
      topWindow.TYPO3.Backend.ContentContainer.setUrl(
        topWindow.TYPO3.settings.FileCommit.moduleUrl
        + '&data[delete][0][data]=' + encodeURIComponent(uid)
        + '&data[delete][0][redirect]=' + ContextMenuActions.getReturnUrl(),
      );
    };
    if (!dataset.title) {
      performDelete();
      return;
    }

    const severity = Severity.fromValue(dataset.severity);
    const modal = Modal.confirm(
      dataset.title ?? '',
      dataset.message ?? '',
      severity,
      [
        {
          text: dataset.buttonCloseText || coreCommonLabels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: dataset.buttonOkText || coreCommonLabels.get('delete') || 'Delete',
          btnClass: 'btn-' + Severity.getCssClass(severity),
          name: 'delete',
        },
      ]
    );

    modal.addEventListener('button.clicked', (e: Event): void => {
      const element: HTMLInputElement = <HTMLInputElement>e.target;
      if (element.name === 'delete') {
        performDelete();
      }
      modal.hideModal();
    });
  }

  public static copyFile(table: string, uid: string): void {
    const md5 = Md5.hash(uid);
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard;
    const queryArguments = {
      CB: {
        el: {
          ['_FILE%7C' + md5]: uid
        },
        setCopyMode: '1'
      }
    };
    (new AjaxRequest(url)).withQueryArguments(queryArguments).get().finally((): void => {
      topWindow.TYPO3.Backend.ContentContainer.refresh();
    });
  }

  public static copyReleaseFile(table: string, uid: string): void {
    const md5 = Md5.hash(uid);
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard;
    const queryArguments = {
      CB: {
        el: {
          ['_FILE%7C' + md5]: '0'
        },
        setCopyMode: '1'
      }
    };
    (new AjaxRequest(url)).withQueryArguments(queryArguments).get().finally((): void => {
      topWindow.TYPO3.Backend.ContentContainer.refresh();
    });
  }

  public static cutFile(table: string, uid: string): void {
    const md5 = Md5.hash(uid);
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard;
    const queryArguments = {
      CB: {
        el: {
          ['_FILE%7C' + md5]: uid
        }
      }
    };
    (new AjaxRequest(url)).withQueryArguments(queryArguments).get().finally((): void => {
      topWindow.TYPO3.Backend.ContentContainer.refresh();
    });
  }

  public static cutReleaseFile(table: string, uid: string): void {
    const md5 = Md5.hash(uid);
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard;
    const queryArguments = {
      CB: {
        el: {
          ['_FILE%7C' + md5]: '0'
        }
      }
    };
    (new AjaxRequest(url)).withQueryArguments(queryArguments).get().finally((): void => {
      topWindow.TYPO3.Backend.ContentContainer.refresh();
    });
  }

  public static pasteFileInto(table: string, uid: string, dataset: DOMStringMap): void {
    const performPaste = (): void => {
      topWindow.TYPO3.Backend.ContentContainer.setUrl(
        topWindow.TYPO3.settings.FileCommit.moduleUrl
        + '&CB[paste]=FILE|' + encodeURIComponent(uid)
        + '&CB[pad]=normal&redirect=' + ContextMenuActions.getReturnUrl(),
      );
    };
    if (!dataset.title) {
      performPaste();
      return;
    }
    const modal = Modal.confirm(
      dataset.title ?? '',
      dataset.message ?? '',
      SeverityEnum.warning,
      [
        {
          text: dataset.buttonCloseText || coreCommonLabels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: dataset.buttonOkText || coreCommonLabels.get('ok'),
          btnClass: 'btn-warning',
          name: 'ok',
        },
      ]
    );

    modal.addEventListener('button.clicked', (e: Event): void => {
      const element: HTMLInputElement = <HTMLInputElement>e.target;
      if (element.name === 'ok') {
        performPaste();
      }
      modal.hideModal();
    });
  }

  public static updateOnlineMedia(table: string, uid: string, dataset: DOMStringMap)
  {
    if (!dataset.actionUrl || !dataset.filecontextUid || dataset.filecontextType !== 'file') {
      return;
    }

    const payload = {
      resource: {
        'type': dataset.filecontextType,
        'uid': dataset.filecontextUid
      }
    };

    (new AjaxRequest(dataset.actionUrl)).post(payload)
      .then(() => {
        Notification.success(coreCoreLabels.get('online_media.update.success'));
      })
      .catch(() => {
        Notification.error(coreCoreLabels.get('online_media.update.error'));
      })
      .finally(() => {
        window.location.reload();
      });
  }
}

export default ContextMenuActions;
