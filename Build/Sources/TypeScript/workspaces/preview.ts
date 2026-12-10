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
import { SeverityEnum } from '@typo3/backend/enum/severity';
import DocumentService from '@typo3/core/document-service';
import Modal from '@typo3/backend/modal';
import Utility from '@typo3/backend/utility';
import { topLevelModuleImport } from '@typo3/backend/utility/top-level-module-import';
import Workspaces from './workspaces';
import ThrottleEvent from '@typo3/core/event/throttle-event';
import '@typo3/workspaces/renderable/send-to-stage-form';
import RegularEvent from '@typo3/core/event/regular-event';
import { topDocument } from '@typo3/core/utility/top-window';
import labels from '~labels/workspaces.messages';
import PersistentStorage from '@typo3/backend/storage/persistent';

/**
 * Stage ID for the publish execute action.
 * @deprecated Will be removed in TYPO3 v16.0. Use explicit publish actions instead.
 */
const STAGE_PUBLISH_EXECUTE_ID = -20;

enum Identifiers {
  topbar = '.t3js-workspace-topbar',
  stageSliderContainer = '.t3js-stage-slider-container',
  stageSlider = '.t3js-stage-slider',
  liveView = '.t3js-workspace-view-live',
  workspaceView = '.t3js-workspace-view-workspace',
  sendToStageAction = '[data-action="send-to-stage"]',
  discardAction = '[data-action="discard"]',
  publishAction = '[data-action="publish"]',
  stageButtonsContainer = '.t3js-stage-buttons',
  previewModeContainer = '.t3js-preview-mode',
  activePreviewMode = '.t3js-active-preview-mode',
  workspacePreview = '.t3js-workspace-preview',
}

/**
 * Loaded in "Frontend workspace preview". Contains JS for "Send to stage ..." / "Discard"
 * buttons, preview mode selector, preview slider and so on.
 */
class Preview extends Workspaces {
  override ajaxRoute: string = 'workspace_preview';
  private currentSlidePosition: number = 100;
  private readonly elements: { [key: string]: HTMLElement } = {};

  constructor() {
    super();

    if (topDocument !== document) {
      // The modal is rendered in the top level document, where the element must be registered as well
      topLevelModuleImport('@typo3/workspaces/renderable/send-to-stage-form.js');
    }

    DocumentService.ready().then((): void => {
      this.getElements();
      this.resizeViews();
      this.registerEvents();
      this.initStageButtons();
    });
  }

  /**
   * Fetches and stores often required elements
   */
  private getElements(): void {
    this.elements.liveView = document.querySelector<HTMLElement>(Identifiers.liveView)!;
    this.elements.stageSliderContainer = document.querySelector<HTMLElement>(Identifiers.stageSliderContainer)!;
    this.elements.stageSlider = document.querySelector<HTMLElement>(Identifiers.stageSlider)!;
    this.elements.workspaceView = document.querySelector<HTMLElement>(Identifiers.workspaceView)!;
    this.elements.stageButtonsContainer = document.querySelector<HTMLElement>(Identifiers.stageButtonsContainer)!;
    this.elements.previewModeContainer = document.querySelector<HTMLElement>(Identifiers.previewModeContainer)!;
    this.elements.activePreviewMode = document.querySelector<HTMLElement>(Identifiers.activePreviewMode)!;
    this.elements.workspacePreview = document.querySelector<HTMLElement>(Identifiers.workspacePreview)!;
  }

  /**
   * Registers the events
   */
  private registerEvents(): void {
    new ThrottleEvent('resize', (): void => {
      this.resizeViews();
    }, 50).bindTo(window);
    new RegularEvent('click', this.renderDiscardWindow.bind(this)).delegateTo(document, Identifiers.discardAction);
    new RegularEvent('click', this.renderPublishWindow.bind(this)).delegateTo(document, Identifiers.publishAction);
    new RegularEvent('click', this.renderSendPageToStageWindow.bind(this)).delegateTo(document, Identifiers.sendToStageAction);
    new RegularEvent('click', () => {
      topDocument.querySelectorAll<HTMLInputElement>('.t3js-workspace-recipient:not([disabled])').forEach((element) => {
        element.checked = true;
      });
    }).delegateTo(document, '.t3js-workspace-recipients-selectall');
    new RegularEvent('click', () => {
      topDocument.querySelectorAll<HTMLInputElement>('.t3js-workspace-recipient:not([disabled])').forEach((element) => {
        element.checked = false;
      });
    }).delegateTo(document, '.t3js-workspace-recipients-deselectall');

    new ThrottleEvent('input', this.updateSlidePosition.bind(this), 10).bindTo(document.querySelector(Identifiers.stageSlider)!);
    new RegularEvent('click', this.changePreviewMode.bind(this)).delegateTo(this.elements.previewModeContainer, '[data-preview-mode]');
  }

  private initStageButtons(): void {
    this.sendRemoteRequest([
      this.generateRemotePayloadBody('updateStageChangeButtons', [TYPO3.settings.Workspaces.id]),
    ], Identifiers.topbar).then(async (response: AjaxResponse): Promise<void> => {
      this.renderStageButtons((await response.resolve())[0].result);
    });
  }

  /**
   * Renders the staging buttons
   */
  private renderStageButtons(buttons: string): void {
    this.elements.stageButtonsContainer.innerHTML = buttons;
  }

  /**
   * Updates the position of the comparison slider
   */
  private updateSlidePosition(e: Event): void {
    this.currentSlidePosition = parseInt((e.target as HTMLInputElement).value, 10);
    this.resizeViews();
  }

  /**
   * Resize the views based on the current viewport height and slider position
   */
  private resizeViews(): void {
    if (this.elements.activePreviewMode.dataset.activePreviewMode === 'slider') {
      this.elements.liveView.style.height = (100 - this.currentSlidePosition) + '%';
    }
  }

  /**
   * Renders the discard window
   */
  private renderDiscardWindow(): void {
    const modal = Modal.confirm(
      labels.get('window.discardAll.title'),
      labels.get('window.discardAll.message'),
      SeverityEnum.warning,
      [
        {
          text: labels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (): void => {
            modal.hideModal();
          },
        },
        {
          text: labels.get('ok'),
          btnClass: 'btn-warning',
          name: 'ok',
        },
      ],
    );
    modal.addEventListener('button.clicked', (e: Event): void => {
      if ((e.target as HTMLButtonElement).name === 'ok') {
        this.sendRemoteRequest([
          this.generateRemotePayloadBody('discardStagesFromPage', [TYPO3.settings.Workspaces.id]),
          this.generateRemotePayloadBody('updateStageChangeButtons', [TYPO3.settings.Workspaces.id]),
        ], Identifiers.topbar).then(async (response: AjaxResponse): Promise<void> => {
          modal.hideModal();
          this.renderStageButtons((await response.resolve())[1].result);
          this.reloadViews(this.elements.workspaceView);
        });
      }
    });
  }

  private renderPublishWindow(): void {
    const modal = Modal.confirm(
      labels.get('window.publishAll.title'),
      labels.get('window.publishAll.message'),
      SeverityEnum.warning,
      [
        {
          text: labels.get('cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (): void => {
            modal.hideModal();
          },
        },
        {
          text: labels.get('ok'),
          btnClass: 'btn-warning',
          name: 'ok',
        },
      ],
    );
    modal.addEventListener('button.clicked', (e: Event): void => {
      if ((e.target as HTMLButtonElement).name === 'ok') {
        this.sendRemoteRequest([
          this.generateRemotePayloadBody('publishPageDirectly', [TYPO3.settings.Workspaces.id]),
          this.generateRemotePayloadBody('updateStageChangeButtons', [TYPO3.settings.Workspaces.id]),
        ], Identifiers.topbar).then(async (response: AjaxResponse): Promise<void> => {
          modal.hideModal();
          this.renderStageButtons((await response.resolve())[1].result);
          this.reloadViews(this.elements.liveView, this.elements.workspaceView);
        });
      }
    });
  }

  /**
   * Renders the "send page to stage" window
   */
  private renderSendPageToStageWindow(e: Event, target: HTMLElement): void {
    const direction = target.dataset.direction;
    const stageId = parseInt(target.dataset.stageId ?? '0', 10);
    let actionName;

    if (direction === 'prev') {
      actionName = 'sendPageToPreviousStage';
    } else if (direction === 'next') {
      actionName = 'sendPageToNextStage';
    } else {
      throw new Error('Invalid direction ' + direction + ' requested.');
    }

    // Use explicit publish action when the target stage is the publish execute stage
    const executeAction = stageId === STAGE_PUBLISH_EXECUTE_ID
      ? 'publishPageCollectionExecute'
      : 'sendCollectionToStage';

    this.sendRemoteRequest(
      this.generateRemotePayloadBody(actionName, [TYPO3.settings.Workspaces.id]),
      Identifiers.topbar
    ).then(async (response: AjaxResponse): Promise<void> => {
      const resolvedResponse = await response.resolve();
      const modal = this.renderSendToStageWindow(resolvedResponse);
      modal.addEventListener('button.clicked', (modalEvent: Event): void => {
        const modalTarget = modalEvent.target as HTMLButtonElement;
        if (modalTarget.name === 'ok') {
          const serializedForm = Utility.convertFormToObject(modal.querySelector('form')!);
          serializedForm.affects = resolvedResponse[0].result.affects;
          serializedForm.stageId = stageId;
          this.sendRemoteRequest([
            this.generateRemotePayloadBody(executeAction, [serializedForm]),
            this.generateRemotePayloadBody('updateStageChangeButtons', [TYPO3.settings.Workspaces.id]),
          ], Identifiers.topbar).then(async (updateResponse: AjaxResponse): Promise<void> => {
            const resolvedUpdateResponse = await updateResponse.resolve();
            modal.hideModal();
            this.notifyActionErrors(resolvedUpdateResponse[0].result);
            this.renderStageButtons(resolvedUpdateResponse[1].result);
            if (executeAction === 'publishPageCollectionExecute') {
              this.reloadViews(this.elements.liveView, this.elements.workspaceView);
            }
          });
        }
      });
    });
  }

  /**
   * Changes the preview mode
   */
  private changePreviewMode(e: Event, target: HTMLElement): void {
    e.preventDefault();

    const currentPreviewMode = this.elements.activePreviewMode.dataset.activePreviewMode;
    const newPreviewMode = target.dataset.previewMode!;

    this.elements.activePreviewMode.textContent = target.textContent;
    this.elements.activePreviewMode.dataset.activePreviewMode = newPreviewMode;
    this.elements.workspacePreview.classList.remove('typo3-workspace-preview-' + currentPreviewMode);
    this.elements.workspacePreview.classList.add('typo3-workspace-preview-' + newPreviewMode);

    this.elements.stageSliderContainer.classList.toggle('typo3-workspace-topbar-slider-hidden', newPreviewMode !== 'slider');
    if (newPreviewMode === 'slider') {
      this.resizeViews();
    } else {
      this.elements.liveView.style.height = '';
    }

    PersistentStorage.set('workspaces.previewMode', newPreviewMode);
  }

  /**
   * Reloads the given views one after another, as concurrent requests fail
   * with "database is locked" on SQLite while the caches are empty, see
   * #111429. The live view does not exist for pages that are new in the
   * workspace.
   */
  private async reloadViews(...views: Array<HTMLElement | null>): Promise<void> {
    for (const view of views) {
      if (view === null) {
        continue;
      }
      await new Promise<void>((resolve): void => {
        view.addEventListener('load', (): void => resolve(), { once: true });
        view.setAttribute('src', view.getAttribute('src') ?? '');
      });
    }
  }
}

export default new Preview();
