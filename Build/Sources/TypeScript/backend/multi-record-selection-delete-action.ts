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
import {
  type ActionConfiguration,
  type ActionEventDetails,
  MultiRecordSelectionAction
} from '@typo3/backend/multi-record-selection-action';
import { MultiRecordSelectionSelectors } from '@typo3/backend/multi-record-selection';
import Modal, { type ModalElement } from '@typo3/backend/modal';
import { SeverityEnum } from '@typo3/backend/enum/severity';
import Severity from '@typo3/backend/severity';
import AjaxDataHandler from '@typo3/backend/ajax-data-handler';
import Notification from '@typo3/backend/notification';
import coreCommonLabels from '~labels/core.common';
import listLabels from '~labels/core.mod_web_list';

interface DeleteActionConfiguration extends ActionConfiguration {
  tableName: string;
  returnUrl: string;
  title: string;
  content: string;
  ok: string;
  cancel: string;
  severity?: SeverityEnum;
}

interface DatahandlerCommand {
  delete?: number
}

/**
 * Module: @typo3/backend/multi-record-selection-delete-action
 * @exports @typo3/backend/multi-record-selection-delete-action
 */
class MultiRecordSelectionDeleteAction {
  public constructor() {
    new RegularEvent('multiRecordSelection:action:delete', this.delete.bind(this)).bindTo(document);
  }

  private delete(event: CustomEvent): void {
    event.preventDefault();

    const eventDetails: ActionEventDetails = event.detail as ActionEventDetails;
    const entityIdentifiers: Array<string> = MultiRecordSelectionAction.getEntityIdentifiers(eventDetails);
    if (!entityIdentifiers.length) {
      // Return in case no records to delete were found
      return;
    }

    const configuration: DeleteActionConfiguration = eventDetails.configuration;
    const tableName: string = configuration.tableName || '';
    if (tableName === '') {
      return;
    }
    const returnUrl: string = configuration.returnUrl || '';
    const severity = configuration.severity ?? SeverityEnum.warning;

    Modal.advanced({
      title: configuration.title || 'Delete',
      content: [configuration.content || 'Are you sure you want to delete those records?', ...this.getWarnings(eventDetails)].join('\n'),
      severity,
      buttons: [
        {
          text: configuration.cancel || coreCommonLabels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (e: Event, modal: ModalElement) => modal.hideModal(),
        },
        {
          text: configuration.ok || listLabels.get('button.delete'),
          btnClass: 'btn-' + Severity.getCssClass(severity),
          name: 'delete',
          trigger: async (e: Event, modal: ModalElement): Promise<void> => {
            modal.hideModal();
            try {
              const result = await AjaxDataHandler.process({
                cmd: {
                  [tableName]: Object.fromEntries(entityIdentifiers.map((identifier): [string, DatahandlerCommand] => [
                    identifier, { delete: 1 }
                  ]))
                }
              });
              if (result.hasErrors) {
                throw new Error('Records could not be deleted', { cause: result.messages });
              } else if (returnUrl !== '') {
                (event.target as HTMLElement).ownerDocument.location.href = returnUrl;
              } else {
                (event.target as HTMLElement).ownerDocument.location.reload();
              }
            } catch {
              Notification.error('Could not delete records');
            }
          }
        }
      ]
    });
  }

  private getWarnings(eventDetails: ActionEventDetails): Array<string> {
    const rows = Array.from(eventDetails.checkboxes, checkbox => checkbox.closest<HTMLElement>(MultiRecordSelectionSelectors.elementSelector));
    const referencedRecords = rows.filter(row => Number(row?.dataset.referenceCount) > 0).length;
    const translatedRecords = rows.filter(row => Number(row?.dataset.translationCount) > 0).length;
    const warnings: Array<string> = [];
    if (referencedRecords > 0) {
      warnings.push(listLabels.get('clip_deleteMarkedReferences', [String(referencedRecords)]));
    }
    if (translatedRecords > 0) {
      warnings.push(listLabels.get('clip_deleteMarkedTranslations', [String(translatedRecords)]));
    }
    return warnings;
  }
}

export default new MultiRecordSelectionDeleteAction();
