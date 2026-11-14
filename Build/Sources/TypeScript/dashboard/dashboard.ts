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

import { html, LitElement, nothing, type TemplateResult } from 'lit';
import { customElement, property, state, query } from 'lit/decorators.js';
import { repeat } from 'lit/directives/repeat.js';
import { unsafeHTML } from 'lit/directives/unsafe-html.js';
import { styleMap } from 'lit/directives/style-map.js';
import { Task } from '@lit/task';
import { animate, fadeIn, fadeOut } from '@lit-labs/motion';
import '@typo3/backend/element/icon-element';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import ClientStorage from '@typo3/backend/storage/client';
import { delay } from '@typo3/core/lit-helper';
import Modal, { type ModalElement, Size } from '@typo3/backend/modal';
import { SeverityEnum } from '@typo3/backend/enum/severity';
import { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import { Categories, type DataCategoriesInterface, type NewRecordWizardItemSelectedEventInterface } from '@typo3/backend/new-record-wizard';
import { topLevelModuleImport } from '@typo3/backend/utility/top-level-module-import';
import { topDocument } from '@typo3/core/utility/top-window';
import { selector } from '@typo3/core/literals';
import DomHelper from '@typo3/backend/utility/dom-helper';
import Notification from '@typo3/backend/notification';
import { SettingsEditorSubmitEvent } from '@typo3/backend/settings/editor';
import labels from '~labels/dashboard.messages';

enum DashboardWidgetMoveIntend {
  start = 'start',
  end = 'end',
  left = 'left',
  right = 'right',
  up = 'up',
  down = 'down',
}

interface DashboardInterface {
  identifier: string,
  title: string,
  widgets: DashboardWidgetConfigurationInterface[]
  widgetPositions: Record<number, DashboardWidgetPosition[]>
}

export interface DashboardPresetInterface {
  identifier: string;
  title: string;
  description: string;
  icon: string;
  widgets: Array<string>;
  showInWizard: boolean;
}

interface DashboardWidgetPosition {
  identifier: string,
  height: number,
  width: number,
  y: number,
  x: number,
}

interface DashboardDragInformation {
  identifier: string;
  itemElement: HTMLElement;
  widgetElement: DashboardWidget;
  height: number,
  width: number,
  offsetY: number;
  offsetX: number;
  currentY: number;
  currentX: number;
  initialPositions: DashboardWidgetPosition[];
}

interface DashboardWidgetConfigurationInterface {
  identifier: string,
  type: string,
  height: string,
  width: string,
}

interface DashboardWidgetInterface extends DashboardWidgetConfigurationInterface {
  label: string,
  content: string,
  options: Record<string, unknown>,
  eventdata: Record<string, unknown>,
  refreshable: boolean,
  configurable: boolean,
}

const newRecordWizardEventName = 'typo3:dashboard:widget:add';

export class DashboardWidgetContentRenderedEvent extends Event {
  static readonly eventName = 'typo3:dashboard:widget:content:rendered';

  constructor(
    public readonly widget: DashboardWidgetInterface,
  ) {
    super(DashboardWidgetContentRenderedEvent.eventName, {
      bubbles: true,
      composed: true,
      cancelable: false,
    });
  }
}

class DashboardWidgetMoveIntendEvent extends Event {
  static readonly eventName = 'typo3:dashboard:widget:moveIntend';

  constructor(
    public readonly identifier: string,
    public readonly intend: DashboardWidgetMoveIntend,
  ) {
    super(DashboardWidgetMoveIntendEvent.eventName, {
      bubbles: true,
      composed: true,
      cancelable: false,
    });
  }
}

class DashboardWidgetRemoveEvent extends Event {
  static readonly eventName = 'typo3:dashboard:widget:remove';

  constructor(
    public readonly identifier: string,
  ) {
    super(DashboardWidgetRemoveEvent.eventName, {
      bubbles: true,
      composed: true,
      cancelable: false,
    });
  }
}

class DashboardWidgetRefreshEvent extends Event {
  static readonly eventName = 'typo3:dashboard:widget:refresh';

  constructor(
    public readonly identifier: string
  ) {
    super(DashboardWidgetRefreshEvent.eventName, {
      bubbles: true,
      composed: true,
      cancelable: false,
    });
  }
}

export class DashboardAddEvent extends Event {
  static readonly eventName = 'typo3:dashboard:dashboard:add';

  constructor(
    public readonly preset: string,
    public readonly title: string,
  ) {
    super(DashboardAddEvent.eventName);
  }
}

class DashboardEditEvent extends Event {
  static readonly eventName = 'typo3:dashboard:dashboard:edit';

  constructor(
    public readonly identifier: string,
    public readonly title: string,
  ) {
    super(DashboardEditEvent.eventName);
  }
}

class DashboardUpdateEvent extends Event {
  static readonly eventName = 'typo3:dashboard:dashboard:update';

  constructor(
    public readonly identifier: string,
    public readonly widgets: DashboardWidgetConfigurationInterface[],
    public readonly widgetPositions: Record<number, DashboardWidgetPosition[]>,
  ) {
    super(DashboardUpdateEvent.eventName);
  }
}

class DashboardDeleteEvent extends Event {
  static readonly eventName = 'typo3:dashboard:dashboard:delete';

  constructor(
    public readonly identifier: string,
  ) {
    super(DashboardDeleteEvent.eventName);
  }
}

function createSet(item: DashboardWidgetPosition): Set<string> {
  const set = new Set<string>();
  for (let y = 0; y < item.height; y++) {
    for (let x = 0; x < item.width; x++) {
      const cellKey = `${item.y + y}-${item.x + x}`;
      set.add(cellKey);
    }
  }
  return set;
}

@customElement('typo3-dashboard')
export class Dashboard extends LitElement {
  @state() loading: boolean = false;
  @state() dashboards: DashboardInterface[] = [];
  @state() currentDashboard: DashboardInterface | null = null;
  @state() columns: number = 4;
  @state() dragInformation: DashboardDragInformation | null = null;
  @query('.dashboard-dragging-container') draggingContainer!: HTMLElement;
  private resizeObserver: ResizeObserver | null = null;
  private readonly clientStorageIdentifier: string = 'dashboard/current_dashboard';

  private prefersReducedMotion: boolean = false;
  private mql: MediaQueryList | null = null;

  private dragOverTimeout: number | null = null;

  private activeElementRef: HTMLElement | null = null;

  constructor() {
    super();

    // Refresh Widget
    this.addEventListener(DashboardWidgetRefreshEvent.eventName, (event): void => {
      event.preventDefault();
      const element = this.getGridItemByIdentifier(event.identifier);
      element?.querySelector('typo3-dashboard-widget')?.refresh();
    });

    // Remove Widget
    this.addEventListener(DashboardWidgetRemoveEvent.eventName, (event): void => {
      event.preventDefault();
      const currentDashboard = this.currentDashboard;
      if (currentDashboard === null) {
        return;
      }
      const { identifier } = event;
      (new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_widget_remove))
        .post({
          dashboard: currentDashboard.identifier,
          identifier,
        })
        .then(async (response: AjaxResponse): Promise<void> => {
          const data = await response.resolve();
          if (data.status === 'ok') {
            // drop widget
            currentDashboard.widgets = currentDashboard.widgets.filter((widget) => {
              return widget.identifier !== identifier;
            });
            // drop widget position
            for (const [dashboardSize, dashboardSizeSet] of Object.entries(currentDashboard.widgetPositions)) {
              const dashboardSizeNumber = Number(dashboardSize);
              currentDashboard.widgetPositions[dashboardSizeNumber] = dashboardSizeSet.filter((widgetPosition) => widgetPosition.identifier !== identifier);
            }
            this.requestUpdate();
          } else {
            Notification.error('', data.message);
          }
        });
    });

    // Try to move widget
    this.addEventListener(DashboardWidgetMoveIntendEvent.eventName, (event): void => {
      event.preventDefault();
      const currentDashboard = this.currentDashboard;
      if (currentDashboard === null) {
        return;
      }
      const { intend, identifier } = event;
      const widgetPosition = this.widgetPositionByIdentifier(identifier);
      if (widgetPosition === null) {
        return;
      }

      switch (intend) {
        case DashboardWidgetMoveIntend.up:
          widgetPosition.y = Math.max(0, widgetPosition.y - 1);
          break;
        case DashboardWidgetMoveIntend.down:
          widgetPosition.y++;
          break;
        case DashboardWidgetMoveIntend.left:
          widgetPosition.x = Math.max(0, widgetPosition.x - 1);
          break;
        case DashboardWidgetMoveIntend.right:
          widgetPosition.x = Math.min(this.columns - widgetPosition.width, widgetPosition.x + 1);
          break;
        case DashboardWidgetMoveIntend.end:
          // Rearranging DOM elements in `widgetPositionsSort` will cause a focus-state loss,
          // caused by `insertBefore` limitation, see
          // https://developer.chrome.com/blog/movebefore-api#losing_state_during_dom_mutations
          if (document.activeElement instanceof HTMLElement && document.activeElement.closest('typo3-dashboard') === this) {
            // Keep a reference to the focussed element and re-set in `this.updated()`
            this.activeElementRef = document.activeElement;
          }
          this.widgetPositionsSort(currentDashboard.widgetPositions[this.columns]);

          this.dispatchEvent(new DashboardUpdateEvent(
            currentDashboard.identifier,
            currentDashboard.widgets,
            currentDashboard.widgetPositions
          ));
          return;
        default:
          return;
      }

      this.widgetPositionChange(currentDashboard.widgetPositions[this.columns], widgetPosition);

      this.updateComplete.then(() => {
        const item = this.getGridItemByIdentifier(identifier);
        if (item) {
          const smooth = intend !== DashboardWidgetMoveIntend.up;
          DomHelper.scrollIntoViewIfNeeded(item, smooth);
        }
      });
    });

    // Add dashboard
    this.addEventListener(DashboardAddEvent.eventName, (event): void => {
      event.preventDefault();
      const { preset, title } = event;
      (new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_dashboard_add))
        .post({
          preset,
          title
        })
        .then(async (response: AjaxResponse): Promise<void> => {
          const data = await response.resolve();
          if (data.status === 'ok') {
            const currentDashboard = data.dashboard;
            this.dashboards.push(currentDashboard);
            const selectedDashboard = this.getDashboardByIdentifier(currentDashboard.identifier) || this.getDashboardFirst();
            this.selectDashboard(selectedDashboard);
            this.requestUpdate();
          } else {
            Notification.error('', data.message);
          }
        });
    });

    // Edit dashboard
    this.addEventListener(DashboardEditEvent.eventName, (event): void => {
      event.preventDefault();
      const { identifier, title } = event;
      (new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_dashboard_edit))
        .post({
          identifier,
          title,
        })
        .then(async (response: AjaxResponse): Promise<void> => {
          const data = await response.resolve();
          if (data.status === 'ok') {
            const oldDashboard: DashboardInterface = this.dashboards.filter((dashboard): boolean => {
              return dashboard.identifier === identifier;
            })[0];
            const index = this.dashboards.indexOf(oldDashboard);
            const updatedDashboard = data.dashboard;
            this.dashboards[index] = updatedDashboard;
            if (oldDashboard.identifier === updatedDashboard.identifier) {
              this.selectDashboard(updatedDashboard);
            }
            this.requestUpdate();
          } else {
            Notification.error('', data.message);
          }
        });
    });

    // Update dashboard
    this.addEventListener(DashboardUpdateEvent.eventName, (event): void => {
      event.preventDefault();

      const {
        identifier,
        widgets,
        widgetPositions,
      } = event;
      (new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_dashboard_update))
        .post({
          identifier,
          widgets,
          widgetPositions,
        })
        .then(async (response: AjaxResponse): Promise<void> => {
          const data = await response.resolve();
          if (data.status === 'ok') {
            const oldDashboard: DashboardInterface = this.dashboards.filter((dashboard): boolean => {
              return dashboard.identifier === identifier;
            })[0];
            const index = this.dashboards.indexOf(oldDashboard);
            const updatedDashboard = data.dashboard;
            this.dashboards[index] = updatedDashboard;
            if (oldDashboard.identifier === updatedDashboard.identifier) {
              this.selectDashboard(updatedDashboard);
            }
            this.requestUpdate();
          } else {
            Notification.error('', data.message);
          }
        });
    });

    // Delete dashboard
    this.addEventListener(DashboardDeleteEvent.eventName, (event): void => {
      event.preventDefault();
      const { identifier } = event;
      (new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_dashboard_delete))
        .post({
          identifier
        })
        .then(async (response: AjaxResponse): Promise<void> => {
          const data = await response.resolve();
          if (data.status === 'ok') {
            this.dashboards = this.dashboards.filter((dashboard): boolean => {
              return dashboard.identifier !== identifier;
            });
            const selectedDashboard = this.getDashboardFirst();
            this.selectDashboard(selectedDashboard);
            this.requestUpdate();
          } else {
            Notification.error('', data.message);
          }
        });
    });
  }

  /**
   * The helpers reaching for this only run while a dashboard is displayed,
   * which the nullable state cannot express on its own.
   */
  private get activeDashboard(): DashboardInterface {
    if (this.currentDashboard === null) {
      throw new Error('No dashboard is currently selected.');
    }

    return this.currentDashboard;
  }

  public override connectedCallback() {
    super.connectedCallback();

    // Attach resize observer to set available columns
    this.resizeObserver = new ResizeObserver((entries) => {
      for (const entry of entries) {
        const { width } = entry.contentRect;
        if (width > 950) {
          this.columns = 4;
        } else if (width > 750) {
          this.columns = 2;
        } else {
          this.columns = 1;
        }
      }
    });
    this.resizeObserver.observe(this);

    this.mql = window.matchMedia('(prefers-reduced-motion: reduce)');
    this.mqListener(this.mql);
    this.mql.addEventListener('change', this.mqListener);

    document.addEventListener(DashboardAddEvent.eventName, this.relayAddDashboardEvent);
  }

  public override disconnectedCallback() {
    super.disconnectedCallback();

    this.resizeObserver?.disconnect();
    this.resizeObserver = null;

    this.mql?.removeEventListener('change', this.mqListener);
    this.mql = null;

    document.removeEventListener(DashboardAddEvent.eventName, this.relayAddDashboardEvent);
  }

  protected readonly mqListener = (mql: MediaQueryList|MediaQueryListEvent): void => {
    this.prefersReducedMotion = mql.matches;
  };

  protected override firstUpdated(): void {
    this.load();
  }

  protected override updated(): void {
    if (this.activeElementRef) {
      this.activeElementRef.focus();
      this.activeElementRef = null;
    }
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected override render(): TemplateResult {
    if (this.loading) {
      return this.renderLoader();
    }

    return html`
      ${this.renderHeader()}
      <div class="dashboard-container"
        @dragend=${this.handleDragEnd}
        @dragover=${this.handleDragOver}
        @dragstart=${this.handleDragStart}
        >
        ${this.renderContent()}
        <div class="dashboard-dragging-container"></div>
      </div>
      ${this.renderFooter()}
    `;
  }

  /**
   * Relays the cross-frame add broadcast (dispatched on `document` by the
   * wizard finisher) onto the element, so it is handled alongside the other
   * dashboard events. A fresh event is created because an in-flight event
   * cannot be re-dispatched.
   */
  private readonly relayAddDashboardEvent = (event: DashboardAddEvent): void => {
    this.dispatchEvent(new DashboardAddEvent(event.preset, event.title));
  };

  private async load(): Promise<void> {
    this.loading = true;
    this.dashboards = await this.fetchDashboards();
    const currentDashboardIdentifier = ClientStorage.get(this.clientStorageIdentifier);
    const selectedDashboard = this.getDashboardByIdentifier(currentDashboardIdentifier ?? '') || this.getDashboardFirst();
    this.selectDashboard(selectedDashboard);
    this.loading = false;
  }

  private async fetchData(url: string): Promise<unknown> {
    try {
      return (await new AjaxRequest(url).get({ cache: 'no-cache' })).resolve();
    } catch (error: unknown) {
      console.error(error);
      return [];
    }
  }

  private async fetchCategories(): Promise<Categories> {
    const data = await this.fetchData(TYPO3.settings.ajaxUrls.dashboard_categories_get);
    return Categories.fromData(data as DataCategoriesInterface);
  }

  private async fetchDashboards(): Promise<DashboardInterface[]> {
    const data = await this.fetchData(TYPO3.settings.ajaxUrls.dashboard_dashboards_get);
    return data as DashboardInterface[];
  }

  private getDashboardByIdentifier(identifier: string): DashboardInterface | null {
    return this.dashboards.find(dashboard => dashboard.identifier === identifier) || null;
  }

  private getDashboardFirst(): DashboardInterface | null {
    return this.dashboards.length > 0 ? this.dashboards[0] : null;
  }

  private async createDashboard(): Promise<void> {
    await topLevelModuleImport('@typo3/dashboard/dashboard-wizard.js');

    Modal.advanced({
      type: Modal.types.default,
      title: labels.get('dashboard.add'),
      size: {
        width: Size.default,
        height: Size.small,
      },
      severity: SeverityEnum.notice,
      staticBackdrop: true,
      content: html`<typo3-dashboard-wizard></typo3-dashboard-wizard>`,
      buttons: [],
    });
  }

  private editDashboard(dashboard: DashboardInterface): void {
    const content = html`
      <form id="dashboard-edit-form">
        <div class="form-group">
          <label class="form-label" for="dashboard-form-edit-title">${labels.get('dashboard.title')}</label>
          <input class="form-control" id="dashboard-form-edit-title" type="text" name="title" value=${dashboard.title || ''} required="required" autofocus>
        </div>
      </form>
    `;

    Modal.advanced({
      type: Modal.types.default,
      title: labels.get('dashboard.configure'),
      size: Modal.sizes.small,
      severity: SeverityEnum.notice,
      content,
      callback: (currentModal: ModalElement): void => {
        currentModal.querySelector('form')!.addEventListener('submit', (e: Event): void => {
          e.preventDefault();
          const form = e.target as HTMLFormElement;
          const formData = new FormData(form);
          this.dispatchEvent(new DashboardEditEvent(
            dashboard.identifier,
            formData.get('title') as string,
          ));
          currentModal.hideModal();
        });

      },
      buttons: [
        {
          text: labels.get('dashboard.configure.button.close'),
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (e, modal) => modal.hideModal(),
        },
        {
          text: labels.get('dashboard.configure.button.ok'),
          btnClass: 'btn-primary',
          name: 'save',
          form: 'dashboard-edit-form',
        },
      ]
    });
  }

  private deleteDashboard(dashboard: DashboardInterface): void {
    const modal = Modal.confirm(
      labels.get('dashboard.delete'),
      labels.get('dashboard.delete.sure'),
      SeverityEnum.warning, [
        {
          text: labels.get('dashboard.delete.cancel'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: labels.get('dashboard.delete.ok'),
          btnClass: 'btn-warning',
          name: 'delete',
        },
      ]
    );

    modal.addEventListener('button.clicked', (e: Event): void => {
      const target = e.target as HTMLButtonElement;
      if (target.getAttribute('name') === 'delete') {
        this.dispatchEvent(new DashboardDeleteEvent(dashboard.identifier));
      }
      modal.hideModal();
    });
  }

  private selectDashboard(dashboard: DashboardInterface | null): void {
    if (dashboard !== null) {
      ClientStorage.set(this.clientStorageIdentifier, dashboard.identifier);
    }
    this.currentDashboard = dashboard;
  }

  private async addWidget(): Promise<void> {
    const currentDashboard = this.currentDashboard;
    if (currentDashboard === null) {
      return;
    }
    topLevelModuleImport('@typo3/backend/new-record-wizard.js');

    const wizard = topDocument.createElement('typo3-backend-new-record-wizard');
    wizard.storeName = 'dashboard-widgets';
    wizard.searchPlaceholder = labels.get('widget.addToDashboard.searchLabel');
    wizard.searchNothingFoundLabel = labels.get('widget.addToDashboard.searchNotFound');
    wizard.userNotAllowedLabel = labels.get('widget.addToDashboard.userNotAllowed');
    wizard.categories = await this.fetchCategories();
    wizard.addEventListener(newRecordWizardEventName, async (event): Promise<void> => {
      const { identifier } = event.detail.item;
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_widget_add)
        .post({
          dashboard: currentDashboard.identifier,
          type: identifier,
        });
      const data = await response.resolve();
      if (data.status === 'ok') {
        currentDashboard.widgets.push(data.widget);
        this.requestUpdate();
        await this.updateComplete;
        const item = this.getGridItemByIdentifier(data.widget.identifier);
        if (item) {
          DomHelper.scrollIntoViewIfNeeded(item, true);
          window.setTimeout(() => item.querySelector<HTMLButtonElement>('.widget-actions > button:first-child')?.focus({ preventScroll: true, focusVisible: false }), 50);
        }
      } else {
        Notification.error('', data.message);
      }
    });

    Modal.advanced({
      type: Modal.types.default,
      title: labels.get('widget.addToDashboard', [currentDashboard.title]),
      size: Modal.sizes.medium,
      severity: SeverityEnum.notice,
      content: wizard,
      callback: (currentModal: ModalElement): void => {
        currentModal.addEventListener('button.clicked', (): void => {
          currentModal.hideModal();
        });
      },
      buttons: [
        {
          text: labels.get('widget.add.button.close'),
          btnClass: 'btn-default',
          name: 'cancel',
        }
      ]
    });
  }

  private renderLoader(): TemplateResult {
    return html`
      <div class="dashboard-loader">
          <typo3-backend-spinner size="medium"></typo3-backend-spinner>
      </div>
    `;
  }

  private renderHeader(): TemplateResult {
    const createButton: TemplateResult = html`
      <button
        class="btn btn-primary btn-sm btn-dashboard-add-tab"
        title=${labels.get('dashboard.add')}
        @click=${() => { this.createDashboard(); }}
      >
        <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
        <span class="visually-hidden">${labels.get('dashboard.add')}</span>
      </button>
    `;

    const editButton = this.currentDashboard !== null
      ? html`
        <button
          class="btn btn-default btn-sm"
          title=${labels.get('dashboard.configure')}
          @click=${() => { this.editDashboard(this.currentDashboard!); }}
        >
          <typo3-backend-icon identifier="actions-cog" size="small"></typo3-backend-icon>
          <span class="visually-hidden">${labels.get('dashboard.configure')}</span>
        </button>
        `
      : nothing;

    const deleteButton = this.currentDashboard !== null
      ? html`
        <button
          class="btn btn-default btn-sm"
          title=${labels.get('dashboard.delete')}
          @click=${() => { this.deleteDashboard(this.currentDashboard!); }}
        >
          <typo3-backend-icon identifier="actions-delete" size="small"></typo3-backend-icon>
          <span class="visually-hidden">${labels.get('dashboard.delete')}</span>
        </button>
        `
      : nothing;

    return html`
      <div class="dashboard-header">
        <h1 class="visually-hidden">${this.currentDashboard?.title}</h1>
        <div class="dashboard-header-container">
          <div class="dashboard-tabs">
            ${repeat(this.dashboards, (dashboard: DashboardInterface) => dashboard.identifier, (dashboard: DashboardInterface) => html`
              <button
                @click=${() => { this.selectDashboard(dashboard); }}
                class="dashboard-tab${dashboard === this.currentDashboard ? ' dashboard-tab--active' : ''}"
              >
                ${dashboard.title}
              </button>
            `)}
            ${createButton}
          </div>
          ${editButton || deleteButton ? html`<div class="dashboard-configuration btn-toolbar" role="toolbar">${editButton}${deleteButton}</div>` : nothing}
        </div>
      </div>
    `;
  }

  private renderContent(): TemplateResult | typeof nothing {
    const currentDashboard = this.currentDashboard;
    if (currentDashboard !== null) {
      if (currentDashboard.widgets.length > 0) {
        this.initializeCurrentDashboard();

        const animation = {
          keyframeOptions: {
            duration: 250,
            fill: 'both' as FillMode,
          },
          in: fadeIn,
          out: fadeOut,
          skipInitial: true,
          disabled: this.prefersReducedMotion,
        };

        return html`
          <div
            class="dashboard-grid"
            style=${styleMap({ '--columns': this.columns })}
          >
            ${repeat(currentDashboard.widgetPositions[this.columns], (widget: DashboardWidgetPosition) => widget.identifier, (widget: DashboardWidgetPosition) => html`
              <div
                class="dashboard-item"
                style=${styleMap({ '--col-start': widget.x + 1, '--col-span': widget.width, '--row-start': widget.y + 1, '--row-span': widget.height })}
                data-widget-hash=${widget.identifier}
                data-widget-key=${this.widgetByIdentifier(widget.identifier)?.type}
                data-widget-identifier=${widget.identifier}
                draggable="true"
                @pointerenter=${(e: PointerEvent) => (e.target as HTMLElement).setAttribute('draggable', 'true')}
                @widgetRefresh="${() => this.handleLegacyWidgetRefreshEvent(widget)}"
                ${animate(animation)}
              >
                <typo3-dashboard-widget .identifier=${widget.identifier}></typo3-dashboard-widget>
              </div>
            `)}
          </div>
        `;
      }

      return html`
        <div class="dashboard-empty">
          <div class="dashboard-empty-content">
            <h3>${labels.get('dashboard.empty.content.title')}</h3>
            <p>${labels.get('dashboard.empty.content.description')}</p>
            <button
              title=${labels.get('widget.add')}
              class="btn btn-primary"
              @click=${() => { this.addWidget(); }}
            >
              <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
              ${labels.get('dashboard.empty.content.button')}
            </button>
          </div>
        </div>
      `;
    }

    return nothing;
  }

  private renderFooter(): TemplateResult | typeof nothing{
    const currentDashboard = this.currentDashboard;
    return currentDashboard === null ? nothing : html`
      <div class="dashboard-add-item">
        <button
          class="btn btn-primary btn-dashboard-add-widget"
          title=${labels.get('widget.addToDashboard', [currentDashboard.title])}
          @click=${() => { this.addWidget(); }}
        >
          <typo3-backend-icon identifier="actions-plus" size="small"></typo3-backend-icon>
          <span class="visually-hidden">${labels.get('widget.addToDashboard', [currentDashboard.title])}</span>
        </button>
      </div>
    `;
  }

  private getGridItemByIdentifier(identifier: string): HTMLElement | null {
    return this.querySelector(selector`.dashboard-item[data-widget-identifier="${identifier}"]`);
  }

  private handleDragStart(event: DragEvent): void {
    const target = event.target as HTMLElement;
    const itemElement = target.closest<HTMLElement>('.dashboard-item');
    if (itemElement === null) {
      event.preventDefault();
      return;
    }

    const widgetHeaderElement = document.elementFromPoint(event.clientX, event.clientY)?.closest('.widget-header') ?? null;
    if (widgetHeaderElement === null) {
      event.preventDefault();
      return;
    }

    const currentDashboard = this.currentDashboard;
    if (currentDashboard === null || event.dataTransfer === null) {
      return;
    }
    const identifier = itemElement.dataset.widgetIdentifier ?? '';
    const widgetPosition = this.widgetPositionByIdentifier(identifier);
    const rect = itemElement.getBoundingClientRect();
    const widgetElement = itemElement.querySelector('typo3-dashboard-widget');
    if (widgetPosition === null || widgetElement === null) {
      return;
    }
    widgetElement.style.pointerEvents = 'none';

    this.dragInformation = {
      identifier,
      itemElement,
      widgetElement,
      height: widgetPosition.height,
      width: widgetPosition.width,
      offsetY: event.clientY - rect.top,
      offsetX: event.clientX - rect.left,
      currentY: widgetPosition.y,
      currentX: widgetPosition.x,
      initialPositions: currentDashboard.widgetPositions[this.columns].map(item => ({ ...item })),
    };

    const ghostImage = new Image();
    ghostImage.src = 'data:image/gif;base64,R0lGODlhAQABAIAAAP///////yH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
    event.dataTransfer.setDragImage(ghostImage, 0, 0);
    event.dataTransfer.setData('text/plain', '');
    event.dataTransfer.effectAllowed = 'move';

    itemElement.classList.add('dashboard-item-dragging');
    this.positionDraggingElement(event);
    this.draggingContainer.appendChild(widgetElement);
  }

  private positionDraggingElement(event: DragEvent) {
    const dragInformation = this.dragInformation;
    const container = this.querySelector('.dashboard-container');
    if (dragInformation === null || container === null) {
      return;
    }
    const clamp = (value: number, min: number, max: number): number => Math.min(max, Math.max(min, value));
    const { itemElement, widgetElement } = dragInformation;
    const itemRect = itemElement.getBoundingClientRect();
    const containerRect = container.getBoundingClientRect();
    const gap = 20;
    const x = clamp(
      event.clientX - dragInformation.offsetX,
      containerRect.left - gap,
      containerRect.left + containerRect.width - itemRect.width + gap
    );
    const y = Math.max(
      containerRect.top - gap,
      event.clientY - dragInformation.offsetY
    );
    widgetElement.style.left = `${x}px`;
    widgetElement.style.top = `${y}px`;
    widgetElement.style.width = `${itemRect.width}px`;
    widgetElement.style.height = `${itemRect.height}px`;
  }

  private handleDragEnd(): void {
    const currentDashboard = this.currentDashboard;
    if (this.dragInformation !== null && currentDashboard !== null) {
      const { itemElement, widgetElement } = this.dragInformation;
      itemElement.classList.remove('dashboard-item-dragging');
      itemElement.appendChild(widgetElement);
      widgetElement.removeAttribute('style');
      this.dragInformation = null;
      this.widgetPositionsSort(currentDashboard.widgetPositions[this.columns]);
      this.dispatchEvent(new DashboardUpdateEvent(
        currentDashboard.identifier,
        currentDashboard.widgets,
        currentDashboard.widgetPositions
      ));
    }
  }

  private handleDragOver(event: DragEvent): void {
    const dragInformation = this.dragInformation;
    const currentDashboard = this.currentDashboard;
    const container = this.querySelector('.dashboard-grid');
    if (dragInformation !== null && currentDashboard !== null && container !== null && event.dataTransfer !== null) {
      event.preventDefault();
      event.dataTransfer.dropEffect = 'move';

      this.positionDraggingElement(event);

      const rect = container.getBoundingClientRect();
      const gap = parseInt(getComputedStyle(container).gap, 10);
      const rowHeight = parseInt(getComputedStyle(container).gridAutoRows, 10) + gap;
      const colWidth = (rect.width + gap) / this.columns;
      const currentY = Math.max(0, event.clientY - rect.top - dragInformation.offsetY);
      const currentX = Math.max(0, event.clientX - rect.left - dragInformation.offsetX);
      const row = Math.max(0, Math.round(currentY / rowHeight));
      const col = Math.max(0, Math.min(Math.round(currentX / colWidth), this.columns - dragInformation.width));

      // Reduce dragover recalculations when nothing changed
      if (dragInformation.currentY !== row || dragInformation.currentX !== col) {
        dragInformation.currentY = row;
        dragInformation.currentX = col;
        if (this.dragOverTimeout) {
          clearTimeout(this.dragOverTimeout);
        }
        this.dragOverTimeout = window.setTimeout(() => {
          if (this.dragInformation !== dragInformation) {
            return;
          }
          const draggedWidgetPosition = this.widgetPositionByIdentifier(dragInformation.identifier);
          if (draggedWidgetPosition !== null) {
            draggedWidgetPosition.y = dragInformation.currentY;
            draggedWidgetPosition.x = dragInformation.currentX;
            this.widgetPositionChange(currentDashboard.widgetPositions[this.columns], draggedWidgetPosition);
          }
        }, 100);
      }
    }
  }

  private handleLegacyWidgetRefreshEvent(widget: DashboardWidgetPosition): void {
    this.dispatchEvent(new DashboardWidgetRefreshEvent(widget.identifier));
  }

  private initializeCurrentDashboard(): void {
    const dashboard = this.activeDashboard;
    dashboard.widgetPositions = dashboard.widgetPositions ?? {};
    let items = dashboard.widgetPositions[this.columns] ?? [];
    const widgetSizeWidth: Record<string, number> = { small: 1, medium: 2, large: 4 };
    const widgetSizeHeight: Record<string, number> = { small: 1, medium: 2, large: 3 };

    dashboard.widgets.forEach(widget => {
      if (items.find(widgetPosition => widgetPosition.identifier === widget.identifier) === undefined) {
        const height = widgetSizeHeight[widget.height] ?? 1;
        const width = widgetSizeWidth[widget.width] ?? 1;
        const widgetPosition: DashboardWidgetPosition = {
          identifier: widget.identifier,
          height: height,
          width: width < this.columns ? width : this.columns,
          y: 0,
          x: 0,
        };
        items.push(widgetPosition);
      }
    });

    items = this.widgetPositionsArrange(items);
    this.widgetPositionsCollapseRows(items);
    dashboard.widgetPositions[this.columns] = items;
  }

  private widgetByIdentifier(identifier: string): DashboardWidgetConfigurationInterface | null {
    return this.activeDashboard.widgets.find(item => item.identifier === identifier) ?? null;
  }

  private widgetPositionByIdentifier(identifier: string): DashboardWidgetPosition | null {
    return this.activeDashboard.widgetPositions[this.columns].find(item => item.identifier === identifier) ?? null;
  }

  private widgetPositionCanPlace(widget: DashboardWidgetPosition, col: number, row: number, occupiedCells: Set<string>): boolean {
    if (col < 0 || col > this.columns - widget.width || row < 0) {
      return false;
    }

    return occupiedCells.isDisjointFrom(createSet({ ...widget, x: col, y: row }));
  }

  private widgetPositionChange(items: DashboardWidgetPosition[], changedItem: DashboardWidgetPosition): void {
    // For the drag, we need to access the initial position of the widgets
    // and reevaluate them every time. If dragInformation is not set we
    // directly work on the dataset that is also used for later rendering.
    let initialPositions = structuredClone(this.dragInformation?.initialPositions ?? items);
    const index = initialPositions.findIndex((widget) => widget.identifier === changedItem.identifier);

    let origItem: DashboardWidgetPosition | undefined;
    if (index > -1) {
      const [item] = initialPositions.splice(index, 1);
      origItem = { ...item };
      item.y = changedItem.y;
      item.x = changedItem.x;
      initialPositions.unshift(item);
    }

    initialPositions = this.widgetPositionsArrange(initialPositions, this.dragInformation?.initialPositions ?? items, origItem);
    items.forEach(originalItem => {
      const updatedItem = initialPositions.find(copyItem => copyItem.identifier === originalItem.identifier);
      if (updatedItem === undefined) {
        return;
      }
      originalItem.y = updatedItem.y;
      originalItem.x = updatedItem.x;
    });
    this.widgetPositionsCollapseRows(items);
    this.requestUpdate();
  }

  private widgetTryPlacementInNeighbourCells(
    item: DashboardWidgetPosition,
    occupiedCells: Set<string>,
    allowedDistance?: { height: number, width: number }
  ): DashboardWidgetPosition | null {
    const maxCol = this.columns;
    // Try place left on the same row, moving max 1 position
    for (let newCol = item.x; newCol >= Math.max(0, item.x - item.width); newCol--) {
      if (this.widgetPositionCanPlace(item, newCol, item.y, occupiedCells)) {
        return {
          ...item,
          x: newCol
        };
      }
    }

    // Try place above, moving max 1 position
    for (let newRow = item.y; newRow >= 0; newRow--) {
      if (this.widgetPositionCanPlace(item, item.x, newRow, occupiedCells)) {
        return {
          ...item,
          y: newRow
        };
      }
    }

    // Try place right on the same row, moving max 1 position
    for (let newCol = item.x; newCol <= Math.min(maxCol, item.x + item.width); newCol++) {
      if (this.widgetPositionCanPlace(item, newCol, item.y, occupiedCells)) {
        return {
          ...item,
          x: newCol
        };
      }
    }

    // Try place below, moving max 1 position
    for (let newRow = item.y; newRow <= item.y + (allowedDistance?.height ?? 3); newRow++) {
      if (this.widgetPositionCanPlace(item, item.x, newRow, occupiedCells)) {
        return {
          ...item,
          y: newRow
        };
      }
    }

    return null;
  }

  private widgetPositionsArrange(
    items: DashboardWidgetPosition[],
    previousArrangement?: DashboardWidgetPosition[],
    movedItem?: DashboardWidgetPosition
  ): DashboardWidgetPosition[] {

    let occupiedCells = new Set<string>();

    const placeInCurrentPosition = (item: DashboardWidgetPosition) =>
      this.widgetPositionCanPlace(item, item.x, item.y, occupiedCells) ? { ...item } : null;

    const placeInNeighboursWithoutShiftingPreviousArrangements = (item: DashboardWidgetPosition) => previousArrangement === undefined ? null :
      this.widgetTryPlacementInNeighbourCells(
        item,
        // Find a "free" slot (without having to move existing widget) for this widget
        previousArrangement
          // Create an occupy map that contains all cells from the previous arrangement
          .reduce((set, item) => set.union(createSet(item)), new Set<string>())
          // …without the moved item (that place is considered free)
          .difference(movedItem === undefined ? new Set<string>() : createSet(movedItem))
          // …and the cells that have already been occupied in this run.
          .union(occupiedCells),
        // allow items to be moved to "free" places by the dimension of the moved item (allowing items to swap)
        movedItem
      );

    const placeInNeighbours = (item: DashboardWidgetPosition) =>
      this.widgetTryPlacementInNeighbourCells(item, occupiedCells);

    const placeSomewhere = (item: DashboardWidgetPosition) => {
      const row = Math.max(0, item.y);
      const col = Math.max(0, Math.min(this.columns - item.width, item.x));
      const minCol = Math.max(0, col);
      const maxCol = this.columns;
      for (let newRow = item.y; newRow < (row + 100); newRow++) {
        for (let newCol = minCol; newCol < maxCol; newCol++) {
          if (this.widgetPositionCanPlace(item, newCol, newRow, occupiedCells)) {
            return { ...item, x: newCol, y: newRow };
          }
        }
      }
      throw new Error('Logic error: could not occupy cells');
    };

    const occupy = (widgetPosition: DashboardWidgetPosition): DashboardWidgetPosition => {
      occupiedCells = occupiedCells.union(createSet(widgetPosition));
      return widgetPosition;
    };
    return items.map(item => occupy(
      placeInCurrentPosition(item) ??
      placeInNeighboursWithoutShiftingPreviousArrangements(item) ??
      placeInNeighbours(item) ??
      placeSomewhere(item)
    ));
  }

  private widgetPositionsCollapseRows(items: DashboardWidgetPosition[]): void {
    const rowsWithItems = new Set<number>();
    items.forEach(item => {
      for (let r = 0; r < item.height; r++) {
        rowsWithItems.add(item.y + r);
      }
    });
    const rowMapping: Record<number, number> = {};
    let newRowIndex = 0;
    for (let i = 0; i <= Math.max(...rowsWithItems); i++) {
      if (rowsWithItems.has(i)) {
        rowMapping[i] = newRowIndex++;
      }
    }

    items.forEach(item => {
      item.y = rowMapping[item.y];
    });
  }

  private widgetPositionsSort(items: DashboardWidgetPosition[]): void {
    items.sort((a, b) => {
      if (a.y !== b.y) {
        return a.y - b.y;
      }
      return a.x - b.x;
    });
  }
}

@customElement('typo3-dashboard-widget')
export class DashboardWidget extends LitElement {
  @property({ type: String, reflect: true }) public identifier: string = '';
  @state() moving: boolean = false;
  @state() page: number = 1;

  private triggerContentRenderedEvent: boolean = false;
  private forceRefresh: boolean = false;
  private paginationFocusDirection: string | null = null;

  private readonly fetchTask = new Task(this, {
    args: () => [this.identifier, this.page] as const,
    task: async ([identifier, page], { signal }): Promise<DashboardWidgetInterface> => {
      const url = TYPO3.settings.ajaxUrls.dashboard_widget_get;
      const queryArguments: Record<string, string | number> = { widget: identifier, page };
      if (this.forceRefresh) {
        queryArguments.refresh = 1;
        this.forceRefresh = false;
      }
      const response = await new AjaxRequest(url)
        .withQueryArguments(queryArguments)
        .get({ signal });
      const data = await response.resolve();
      if (data.status !== 'ok') {
        throw new Error(data.message);
      }
      return data.widget;
    },
    onComplete: async () => {
      this.triggerContentRenderedEvent = true;
    },
    onError: (error: unknown) => {
      console.error(`Error while retrieving widget [${this.identifier}]: ${
        error instanceof AjaxResponse ? `${error.response.status} ${error.response.statusText}` : (error as Error).message
      }`);
    },
  });

  private get widget(): DashboardWidgetInterface | null {
    return this.fetchTask.value ?? null;
  }

  /**
   * The widget is only absent while it is still being fetched, which none of
   * the callers below can be reached during.
   */
  private get loadedWidget(): DashboardWidgetInterface {
    if (this.widget === null) {
      throw new Error('The widget has not been loaded yet.');
    }

    return this.widget;
  }

  public refresh(): void {
    this.handleRefresh();
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected override updated(): void {
    if (this.triggerContentRenderedEvent) {
      this.triggerContentRenderedEvent = false;
      this.dispatchEvent(new DashboardWidgetContentRenderedEvent(this.loadedWidget));
      // Legacy event, kept for compatibility reasons
      this.dispatchEvent(new CustomEvent('widgetContentRendered', { bubbles: true, detail: this.loadedWidget.eventdata }));
      this.restorePaginationFocus();
    }
  }

  protected override render(): TemplateResult | symbol {
    const loader = html`
      <div class="widget-loader">
          <typo3-backend-spinner size="medium"></typo3-backend-spinner>
      </div>
    `;

    const widgetLabel = (widget: DashboardWidgetInterface | null) => widget?.label || 'ERROR';

    const widgetContent = (widget: DashboardWidgetInterface | null) => widget
      ? unsafeHTML(widget.content)
      : html`<div class="widget-content-main">${labels.get('widget.error')}</div>`;

    const settingsButton = () => html`
      <button
        type="button"
        title=${labels.get('widget.settings')}
        class="widget-action widget-action-settings"
        @click=${this.editSettings}
      >
        <typo3-backend-icon identifier="actions-cog" size="small"></typo3-backend-icon>
        <span class="visually-hidden">${labels.get('widget.settings')}</span>
      </button>
    `;

    const refreshButton = (loading: boolean = false) => html`
      <button
        type="button"
        title=${labels.get('widget.refresh')}
        class="widget-action widget-action-refresh"
        @click=${this.handleRefresh}
      >
        ${loading ? html`<typo3-backend-spinner size="small"></typo3-backend-spinner>` : html`<typo3-backend-icon identifier="actions-refresh" size="small"></typo3-backend-icon>`}
        <span class="visually-hidden">${labels.get('widget.refresh')}</span>
      </button>
    `;

    const widgetRenderer = (widget: DashboardWidgetInterface | null, loading: boolean = false) => html`
      <div class="widget-header">
        <div class="widget-title">${widgetLabel(widget)}</div>
        <div class="widget-actions">
          ${widget?.configurable ? settingsButton() : nothing}
          ${widget?.refreshable ? refreshButton(loading) : nothing}
          <button
            type="button"
            title=${labels.get(this.moving ? 'widget.move.active' : 'widget.move')}
            aria-pressed=${this.moving ? 'true' : 'false'}
            class="widget-action widget-action-move"
            @click=${this.handleMoveClick}
            @focusout=${this.handleMoveFocusOut}
            @keydown=${this.handleMoveKeyDown}
          >
            <typo3-backend-icon identifier=${this.moving ? 'actions-thumbtack' : 'actions-move'} size="small"></typo3-backend-icon>
            <span class="visually-hidden">${labels.get('widget.move')}</span>
          </button>
          <button
            type="button"
            title=${labels.get('widget.remove')}
            class="widget-action widget-action-remove"
            @click=${this.handleRemove}
          >
            <typo3-backend-icon identifier="actions-delete" size="small"></typo3-backend-icon>
            <span class="visually-hidden">${labels.get('widget.remove')}</span>
          </button>
        </div>
      </div>
      <div class="widget-content"
        @click=${this.handlePaginationClick}
        @pointerenter=${(e: PointerEvent) => (e.target as HTMLElement).closest('.dashboard-item')?.removeAttribute('draggable')}
        @pointerleave=${(e: PointerEvent) => (e.target as HTMLElement).closest('.dashboard-item')?.setAttribute('draggable', 'true')}
        >${widgetContent(widget)}</div>
    `;

    const content = this.fetchTask.render({
      initial: () => nothing,
      error: () => widgetRenderer(null),
      pending: () => this.fetchTask.value ?
        // Preserve old content if refreshing, but show a spinning icon
        widgetRenderer(this.fetchTask.value, true) :
        // Delay the (initial) spinner by 80 ms to prevent flickering for fast connections.
        delay(80, () => loader),
      complete: (widget) => widgetRenderer(widget),
    });
    return html`<div class="widget ${this.moving ? ' widget-selected' : ''}">${content}</div>`;
  }

  private restorePaginationFocus(): void {
    const direction = this.paginationFocusDirection;
    this.paginationFocusDirection = null;
    if (direction === null) {
      return;
    }
    const buttons = Array.from(this.querySelectorAll<HTMLButtonElement>('.widget-pagination [data-widget-pagination-direction]'));
    const target = buttons.find(button => button.dataset.widgetPaginationDirection === direction && !button.disabled)
      ?? buttons.find(button => !button.disabled);
    target?.focus();
  }

  private handlePaginationClick(event: Event): void {
    const button = (event.target as HTMLElement).closest<HTMLButtonElement>('.widget-pagination [data-widget-page]');
    if (button === null || button.disabled) {
      return;
    }
    const page = parseInt(button.dataset.widgetPage!, 10);
    if (isNaN(page) || page < 1) {
      return;
    }
    event.preventDefault();
    this.paginationFocusDirection = button.dataset.widgetPaginationDirection ?? null;
    this.page = page;
  }

  private moveStart(): void {
    if (this.moving === false) {
      this.moving = true;
      this.dispatchEvent(new DashboardWidgetMoveIntendEvent(
        this.loadedWidget.identifier,
        DashboardWidgetMoveIntend.start,
      ));
    }
  }

  private moveEnd(): void {
    if (this.moving === true) {
      this.moving = false;
      this.dispatchEvent(new DashboardWidgetMoveIntendEvent(
        this.loadedWidget.identifier,
        DashboardWidgetMoveIntend.end,
      ));
    }
  }

  private handleMoveClick(): void
  {
    if (!this.moving) {
      this.moveStart();
    } else {
      this.moveEnd();
    }
  }

  private handleMoveFocusOut(): void {
    this.moveEnd();
  }

  private handleMoveKeyDown(event: KeyboardEvent): void {
    if (!this.moving) {
      return;
    }

    const handledKeys = [
      'ArrowDown',
      'ArrowUp',
      'ArrowLeft',
      'ArrowRight',
      'Home',
      'End',
      'Enter',
      'Space',
      'Escape',
      'Tab',
    ];
    if (!handledKeys.includes(event.code) || event.altKey || event.ctrlKey) {
      return;
    }

    event.preventDefault();
    event.stopPropagation();

    let intend: DashboardWidgetMoveIntend = DashboardWidgetMoveIntend.end;
    switch (event.code) {
      case 'Escape':
      case 'Enter':
      case 'Space':
        this.moveEnd();
        return;
      case 'ArrowUp':
        intend = DashboardWidgetMoveIntend.up;
        break;
      case 'ArrowDown':
        intend = DashboardWidgetMoveIntend.down;
        break;
      case 'ArrowLeft':
        intend = DashboardWidgetMoveIntend.left;
        break;
      case 'ArrowRight':
        intend = DashboardWidgetMoveIntend.right;
        break;
      default:
        return;
    }

    this.dispatchEvent(new DashboardWidgetMoveIntendEvent(
      this.loadedWidget.identifier,
      intend
    ));
  }

  private async editSettings(): Promise<void> {
    topLevelModuleImport('@typo3/backend/settings/editor.js');

    const formName = `widget_settings_form_${this.identifier}`;
    const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_widget_settings_get)
      .withQueryArguments({ widget: this.loadedWidget.identifier })
      .get({ cache: 'no-cache' });
    const data = await response.resolve();
    if (data.status !== 'ok') {
      throw new Error(data.message);
    }

    const content = html`
      <typo3-backend-settings-editor
        form-name="${formName}"
        categories="${data.categories}"
        mode="minimal"
      >
      </typo3-backend-settings-editor>
    `;

    Modal.advanced({
      type: Modal.types.default,
      title: labels.get('widget.settings'),
      size: Modal.sizes.default,
      severity: SeverityEnum.notice,
      content,
      callback: (currentModal: ModalElement): void => {
        const settingsEditor = currentModal.querySelector('typo3-backend-settings-editor');
        settingsEditor?.addEventListener(SettingsEditorSubmitEvent.eventName, async (event: SettingsEditorSubmitEvent): Promise<void> => {
          const { originalEvent, formData } = event;
          const { settings } = formData;
          originalEvent.preventDefault();
          try {
            const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.dashboard_widget_settings_update)
              .post({
                widget: this.loadedWidget.identifier,
                settings,
              });
            const data = await response.resolve();
            if (data.status === 'ok') {
              if (this.page !== 1) {
                this.page = 1;
              } else {
                this.handleRefresh();
              }
              currentModal.hideModal();
            } else if (data.status === 'info') {
              Notification.info('', data.message);
            } else {
              Notification.error('', data.message);
            }
          } catch (e: unknown) {
            if (e instanceof AjaxResponse) {
              Notification.error('', e.response.status + ' ' + e.response.statusText, 5);
              console.error(e);
            } else if (e instanceof Error) {
              Notification.error('', e.message);
              console.error(e);
            } else {
              throw e;
            }
          }
        });
      },
      buttons: [
        {
          text: labels.get('widget.settings.button.close'),
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (e, modal) => modal.hideModal(),
        },
        {
          text: labels.get('widget.settings.button.save'),
          btnClass: 'btn-primary',
          name: 'save',
          form: formName
        },
      ]
    });
  }

  private handleRefresh(): void {
    this.forceRefresh = true;
    this.fetchTask.run();
  }

  private handleRemove(): void {
    const modal = Modal.confirm(
      labels.get('widget.remove.confirm.title'),
      labels.get('widget.remove.confirm.message'),
      SeverityEnum.warning, [
        {
          text: labels.get('widget.remove.button.close'),
          active: true,
          btnClass: 'btn-default',
          name: 'cancel',
        },
        {
          text: labels.get('widget.remove.button.ok'),
          btnClass: 'btn-warning',
          name: 'delete',
        },
      ]
    );

    modal.addEventListener('button.clicked', (e: Event): void => {
      const target = e.target as HTMLButtonElement;
      if (target.getAttribute('name') === 'delete') {
        this.dispatchEvent(new DashboardWidgetRemoveEvent(this.identifier));
      }
      modal.hideModal();
    });
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-dashboard': Dashboard;
    'typo3-dashboard-widget': DashboardWidget;
  }
  interface DocumentEventMap {
    [DashboardAddEvent.eventName]: DashboardAddEvent;
  }
  interface HTMLElementEventMap {
    [DashboardWidgetContentRenderedEvent.eventName]: DashboardWidgetContentRenderedEvent;
    [DashboardWidgetMoveIntendEvent.eventName]: DashboardWidgetMoveIntendEvent;
    [DashboardWidgetRemoveEvent.eventName]: DashboardWidgetRemoveEvent;
    [DashboardWidgetRefreshEvent.eventName]: DashboardWidgetRefreshEvent;
    [DashboardAddEvent.eventName]: DashboardAddEvent;
    [DashboardEditEvent.eventName]: DashboardEditEvent;
    [DashboardUpdateEvent.eventName]: DashboardUpdateEvent;
    [DashboardDeleteEvent.eventName]: DashboardDeleteEvent;

    [newRecordWizardEventName]: CustomEvent<NewRecordWizardItemSelectedEventInterface>;
  }
}
