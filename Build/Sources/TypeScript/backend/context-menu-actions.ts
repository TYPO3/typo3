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

import type { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import { SeverityEnum } from './enum/severity';
import Severity from './severity';
import AjaxDataHandler from './ajax-data-handler';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import ClientRequest from './event/client-request';
import { isContextualRecordEditOpen, openContextualRecordEdit } from './element/contextual-record-edit-trigger';
import InfoWindow from './info-window';
import Modal, { type ModalElement } from './modal';
import ModuleMenu from './module-menu';
import Notification from '@typo3/backend/notification';
import Viewport from './viewport';
import '@typo3/backend/new-record-wizard';
import Utility from '@typo3/backend/utility';
import { topLevelModuleImport } from '@typo3/backend/utility/top-level-module-import';
import { topWindow, topDocument } from '@typo3/core/utility/top-window';
import { html } from 'lit';
import coreCommonLabels from '~labels/core.common';
import cacheLabels from '~labels/core.cache';
import listLabels from '~labels/core.mod_web_list';
import layoutLabels from '~labels/backend.layout';
import { openPageWizardModal } from '@typo3/backend/page-wizard/helper/wizard-helper';

/**
 * @exports @typo3/backend/context-menu-actions
 */
class ContextMenuActions {
  /**
   * If a record is given, the URL points to its element in the page or records module
   */
  public static getReturnUrl(table?: string, uid?: number): string {
    const location = topWindow.list_frame.document.location;
    const fragment = table && uid ? `#element-${table}-${uid}` : '';
    return encodeURIComponent(location.pathname + location.search + fragment);
  }

  public static editRecord(table: string, uid: number, dataset: DOMStringMap): void {
    const pageLanguageId = dataset.pagesLanguageUid;
    let overrideVals = '';

    if (pageLanguageId) {
      // Disallow manual adjustment of the language field for pages
      overrideVals = '&overrideVals[pages][sys_language_uid]=' + pageLanguageId;
    }

    const editParameters = '&edit[' + table + '][' + uid + ']=edit'
      + overrideVals
      + '&module=' + encodeURIComponent(topWindow.TYPO3.ModuleMenu.App.getCurrentModule()!)
      + '&returnUrl=' + ContextMenuActions.getReturnUrl(table, uid);

    if (isContextualRecordEditOpen()) {
      openContextualRecordEdit(topWindow.TYPO3.settings.FormEngine.contextualUrl + editParameters, table);
      return;
    }

    Viewport.ContentContainer.setUrl(topWindow.TYPO3.settings.FormEngine.moduleUrl + editParameters);
  }

  public static viewRecord(table: string, uid: number, dataset: DOMStringMap): void {
    const viewUrl = dataset.previewUrl;
    if (viewUrl) {
      const previewWin = window.open(viewUrl, 'newTYPO3frontendWindow');
      previewWin!.focus();

      if (Utility.urlsPointToSameServerSideResource(previewWin!.location.href, viewUrl)) {
        previewWin!.location.reload();
      }
    }
  }

  public static async showQrCode(table: string, uid: number, dataset: DOMStringMap): Promise<void> {
    const previewUrl = dataset.previewUrl;
    if (!previewUrl) {
      return;
    }
    await topLevelModuleImport('@typo3/backend/element/qrcode-element.js');
    Modal.advanced({
      title: layoutLabels.get('showPageQrCode.modalTitle'),
      size: Modal.sizes.small,
      content: html`
        <div class="text-center">
          <typo3-qrcode
            class="text-start"
            content="${previewUrl}"
            size="large"
            show-url
          ></typo3-qrcode>
        </div>
      `,
      buttons: [
        {
          text: listLabels.get('button.close'),
          btnClass: 'btn-default',
          name: 'close',
          trigger: (event: Event, modal: ModalElement) => modal.hideModal(),
        },
      ],
    });
  }

  public static openInfoPopUp(table: string, uid: number): void {
    InfoWindow.showItem(table, uid);
  }

  public static mountAsTreeRoot(table: string, uid: number): void {
    if (table === 'pages') {
      const event = new CustomEvent('typo3:pagetree:mountPoint', {
        detail: {
          pageId: uid
        },
      });
      topDocument.dispatchEvent(event);
    }
  }

  public static newPageWizard(table: string, uid: number, dataset: DOMStringMap): void {
    const moduleUrl: string = dataset.pagesNewWizardUrl!;
    Viewport.ContentContainer.setUrl(
      moduleUrl + '&returnUrl=' + ContextMenuActions.getReturnUrl(),
    );
  }

  public static newContentWizard(table: string, uid: number, dataset: DOMStringMap): void {
    let wizardUrl = dataset.newWizardUrl;
    if (wizardUrl) {
      wizardUrl += '&returnUrl=' + ContextMenuActions.getReturnUrl(table, uid);
      Modal.advanced({
        title: dataset.title,
        type: Modal.types.ajax,
        size: Modal.sizes.large,
        content: wizardUrl,
        severity: SeverityEnum.notice,
      });
    }
  }

  /**
   * Create new records on the same level. Pages are being inserted "inside".
   */
  public static newRecord(table: string, uid: number): void {
    if (table === 'pages') {
      openPageWizardModal({
        positionData: {
          pageUid: parseInt(String(uid), 10),
          insertPosition: 'inside'
        }
      });
      return;
    }

    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.FormEngine.moduleUrl + '&edit[' + table + '][' + (table !== 'pages' ? '-' : '') + uid + ']=new&returnUrl=' + ContextMenuActions.getReturnUrl(table, uid),
    );
  }

  public static openHistoryPopUp(table: string, uid: number): void {
    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.RecordHistory.moduleUrl + '&element=' + table + ':' + uid + '&returnUrl=' + ContextMenuActions.getReturnUrl(table, uid),
    );
  }

  public static openListModule(table: string, uid: number, dataset: DOMStringMap): void {
    const pageId = table === 'pages' ? uid : dataset.pageUid;
    ModuleMenu.App.showModule('records', 'id=' + pageId);
  }

  public static pagesSort(table: string, uid: number, dataset: DOMStringMap): void {
    const pagesSortUrl = dataset.pagesSortUrl;
    if (pagesSortUrl) {
      Viewport.ContentContainer.setUrl(pagesSortUrl);
    }
  }

  public static openSiteSettings(table: string, uid: number, dataset: DOMStringMap): void {
    const siteSettingsUrl = dataset.siteSettingsUrl;
    if (siteSettingsUrl) {
      Viewport.ContentContainer.setUrl(siteSettingsUrl + '&returnUrl=' + ContextMenuActions.getReturnUrl());
    }
  }

  public static openSiteConfiguration(table: string, uid: number, dataset: DOMStringMap): void {
    const siteConfigurationUrl = dataset.siteConfigurationUrl;
    if (siteConfigurationUrl) {
      Viewport.ContentContainer.setUrl(siteConfigurationUrl + '&returnUrl=' + ContextMenuActions.getReturnUrl());
    }
  }

  public static pagesNewMultiple(table: string, uid: number, dataset: DOMStringMap): void {
    const pagesSortUrl = dataset.pagesNewMultipleUrl;
    if (pagesSortUrl) {
      Viewport.ContentContainer.setUrl(pagesSortUrl);
    }
  }

  /**
   * Marks a navigation that commits a record and returns to the current
   * module, so it is not handled as leaving the current view.
   */
  public static createRecordCommitRequest(): ClientRequest {
    return new ClientRequest('typo3.recordCommit');
  }

  public static disableRecord(table: string, uid: number, dataset: DOMStringMap): void {
    const disableFieldName = dataset.disableField || 'hidden';
    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.RecordCommit.moduleUrl
      + '&data[' + table + '][' + uid + '][' + disableFieldName + ']=1'
      + '&redirect=' + ContextMenuActions.getReturnUrl(),
      ContextMenuActions.createRecordCommitRequest(),
    );
  }

  public static enableRecord(table: string, uid: number, dataset: DOMStringMap): void {
    const disableFieldName = dataset.disableField || 'hidden';
    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.RecordCommit.moduleUrl
      + '&data[' + table + '][' + uid + '][' + disableFieldName + ']=0'
      + '&redirect=' + ContextMenuActions.getReturnUrl(),
      ContextMenuActions.createRecordCommitRequest(),
    );
  }

  public static showInMenus(table: string, uid: number): void {
    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.RecordCommit.moduleUrl
      + '&data[' + table + '][' + uid + '][nav_hide]=0'
      + '&redirect=' + ContextMenuActions.getReturnUrl(),
      ContextMenuActions.createRecordCommitRequest(),
    );
  }

  public static hideInMenus(table: string, uid: number): void {
    Viewport.ContentContainer.setUrl(
      topWindow.TYPO3.settings.RecordCommit.moduleUrl
      + '&data[' + table + '][' + uid + '][nav_hide]=1'
      + '&redirect=' + ContextMenuActions.getReturnUrl(),
      ContextMenuActions.createRecordCommitRequest(),
    );
  }

  public static deleteRecord(table: string, uid: number, dataset: DOMStringMap): void {
    const deleteRecord = (): void => {
      const eventData = { component: 'contextmenu', action: 'delete', table, uid };
      AjaxDataHandler.process('cmd[' + table + '][' + uid + '][delete]=1', eventData).then((): void => {
        if (table === 'pages') {
          ContextMenuActions.refreshPageTree();
        }
        ContextMenuActions.triggerRefresh(Viewport.ContentContainer.get().location.href);
      });
    };
    if (!dataset.title) {
      deleteRecord();
      return;
    }
    const severity = Severity.fromValue(dataset.severity);
    const modal = Modal.confirm(
      dataset.title,
      dataset.message!,
      severity, [
        {
          text: dataset.buttonCloseText || coreCommonLabels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: dataset.buttonOkText || listLabels.get('button.delete'),
          btnClass: 'btn-' + Severity.getCssClass(severity),
          name: 'delete',
        },
      ]
    );

    modal.addEventListener('button.clicked', (e: Event): void => {
      if ((e.target as HTMLInputElement).getAttribute('name') === 'delete') {
        deleteRecord();
      }
      modal.hideModal();
    });
  }

  public static copy(table: string, uid: number): void {
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard
      + '&CB[el][' + table + '%7C' + uid + ']=1'
      + '&CB[setCopyMode]=1';

    (new AjaxRequest(url)).get().finally((): void => {
      ContextMenuActions.triggerRefresh(Viewport.ContentContainer.get().location.href);
    });
  }

  public static clipboardRelease(table: string, uid: number): void {
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard
      + '&CB[el][' + table + '%7C' + uid + ']=0';

    (new AjaxRequest(url)).get().finally((): void => {
      ContextMenuActions.triggerRefresh(Viewport.ContentContainer.get().location.href);
    });
  }

  public static cut(table: string, uid: number): void {
    const url = TYPO3.settings.ajaxUrls.contextmenu_clipboard
      + '&CB[el][' + table + '%7C' + uid + ']=1'
      + '&CB[setCopyMode]=0';

    (new AjaxRequest(url)).get().finally((): void => {
      ContextMenuActions.triggerRefresh(Viewport.ContentContainer.get().location.href);
    });
  }

  public static triggerRefresh(iframeUrl: string): void {
    if (!new URL(iframeUrl, window.location.origin).pathname.endsWith('/record/edit')) {
      Viewport.ContentContainer.refresh();
    }
  }

  /**
   * Clear cache for given page uid
   */
  public static clearCache(table: string, uid: number): void {
    (new AjaxRequest(TYPO3.settings.ajaxUrls.clearcache_page)).post({ id: uid }).then(
      async (response: AjaxResponse): Promise<void> => {
        const data = await response.resolve();
        if (data?.success === false) {
          Notification.error(
            data.title ?? cacheLabels.get('notification.error.title'),
            data.message ?? cacheLabels.get('notification.error.message'),
          );
        } else {
          Notification.success(
            data?.title ?? cacheLabels.get('notification.success.title'),
            data?.message ?? cacheLabels.get('notification.success.message'),
          );
        }
      },
      (): void => {
        Notification.error(
          cacheLabels.get('notification.error.title'),
          cacheLabels.get('notification.error.message')
        );
      }
    );
  }

  /**
   * Paste db record after another
   *
   * @param {string} table any db table except sys_file
   * @param {number} uid uid of the record after which record from the clipboard will be pasted
   * @param {DOMStringMap} dataset The data attributes of the invoked menu item
   */
  public static pasteAfter(table: string, uid: number, dataset: DOMStringMap): void {
    ContextMenuActions.pasteInto(table, -uid, dataset);
  }

  /**
   * Paste page into another page
   *
   * @param {string} table any db table except sys_file
   * @param {number} uid uid of the record after which record from the clipboard will be pasted
   * @param {DOMStringMap} dataset The data attributes of the invoked menu item
   */
  public static pasteInto(table: string, uid: number, dataset: DOMStringMap): void {
    // A negative uid is the record to paste after, a positive one the page to paste into
    const pasteAfterUid = uid < 0 ? -uid : undefined;
    const performPaste = (): void => {
      const url = '&CB[paste]=' + table + '%7C' + uid
        + '&CB[pad]=normal'
        + '&redirect=' + ContextMenuActions.getReturnUrl(table, pasteAfterUid);

      Viewport.ContentContainer.setUrl(
        topWindow.TYPO3.settings.RecordCommit.moduleUrl + url,
      );
    };
    if (!dataset.title) {
      performPaste();
      return;
    }
    const modal = Modal.confirm(
      dataset.title,
      dataset.message!,
      SeverityEnum.warning, [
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
      if ((e.target as HTMLInputElement).getAttribute('name') === 'ok') {
        performPaste();
      }
      modal.hideModal();
    });
  }

  private static refreshPageTree(): void {
    topDocument.dispatchEvent(new CustomEvent('typo3:pagetree:refresh'));
  }
}

export default ContextMenuActions;
