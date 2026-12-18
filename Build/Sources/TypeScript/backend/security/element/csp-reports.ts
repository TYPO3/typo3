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

import { customElement, property, state } from 'lit/decorators.js';
import { html, LitElement, nothing, type TemplateResult } from 'lit';
import { classMap } from 'lit/directives/class-map.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import RegularEvent from '@typo3/core/event/regular-event';
import labels from '~labels/backend.modules.content_security_policy';
import type { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import 'bootstrap'; // for data-bs-toggle="dropdown"

enum CspReportAttribute {
  fixable= 'fixable',
  irrelevant = 'irrelevant',
  suspicious = 'suspicious',
}

interface CspReportUuids {
  uuids: string[]
}

interface SummarizedCspReport {
  uuid: string,
  scope: string;
  created: Date;
  requestTime: number;
  summary: string;
  count: number,
  attributes: CspReportAttribute[],
  mutationHashes: string[];
  meta: {
    addr: string,
    agent: string,
  };
  details: {
    // https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP#violation_report_syntax
    disposition: 'enforce' | 'report',

    blockedUri: string,
    documentUri: string,
    statusCode: number,
    referrer?: string,

    originalPolicy: string,
    effectiveDirective: string,
    /**
     * @deprecated historical alias of effectiveDirective
     * see https://w3c.github.io/webappsec-csp/#violation-events
     */
    violatedDirective: string,

    sourceFile?: string,
    scriptSample?: string,
    columnNumber?: number,
    lineNumber?: number,
  };
}

interface MutationSuggestion {
  collection: MutationCollection;
  identifier: string;
  priority?: number;
  label?: string;
  hash: string;
  hmac: string;
}

interface MutationCollection {
  mutations: Mutation[];
}

interface Mutation {
  directive: string;
  mode: string,
  sources: string[]
}

@customElement('typo3-backend-security-csp-reports')
export class CspReports extends LitElement {
  @property({ type: Array }) scopes: string[] = [];
  @property({ type: String }) controlUri: string = '';
  @state() selectedScope: string | null = null;

  @state() reports: SummarizedCspReport[] = [];
  @state() selectedReport: SummarizedCspReport | null = null;
  @state() suggestions: MutationSuggestion[] = [];

  private peripheralEvent!: RegularEvent<Event, HTMLElement>;
  private previouslyFocusedRow: HTMLElement | null = null;

  public override connectedCallback(): void {
    super.connectedCallback();
    this.fetchReports();
    this.peripheralEvent = new RegularEvent('click', (evt: Event, target: HTMLElement) => {
      if (target.dataset.cspReportsHandler === 'refresh') {
        evt.preventDefault();
        this.fetchReports();
      }
    });
    this.peripheralEvent.delegateTo(document, '[data-csp-reports-handler]');
  }

  public override disconnectedCallback(): void {
    super.disconnectedCallback();
    this.peripheralEvent?.release();
  }

  protected override updated(changedProperties: Map<string, any>): void {
    super.updated(changedProperties);
    if (changedProperties.has('selectedReport') && this.selectedReport !== null) {
      // Focus the details panel when a report is selected
      this.updateComplete.then(() => {
        const detailsPanel = this.querySelector<HTMLElement>('#report-details');
        detailsPanel?.focus();
      });
    }
    if (changedProperties.has('suggestions') && this.selectedReport !== null && this.suggestions.length > 0) {
      // Suggestions are loaded asynchronously and enlarge the details panel after it
      // has been focused, bring the complete panel including its actions into view
      const detailsRecord = this.querySelector<HTMLElement>('.infolist-info-record');
      detailsRecord?.scrollIntoView({ block: 'nearest' });
    }
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected override render(): TemplateResult {
    return html`
      <div class="infolist-container">
        <div class="infolist">
          <div class="infolist-header">
            ${this.renderNavigation()}
          </div>
          <div class="infolist-content">
            <div class="table-fit mb-0">
              <table class="table table-striped">
                <thead>
                <tr>
                  <th>${labels.get('module.label.created')}</th>
                  <th>${labels.get('module.label.scope')}</th>
                  <th>${labels.get('module.label.violation')}</th>
                  <th>${labels.get('module.label.uri')}</th>
                  <th></th>
                </tr>
                </thead>
                <tbody>
                ${this.reports.length === 0 ? html`
                  <tr><td colspan="5">${labels.get('module.label.noEntriesAvailable')}</td></tr>
                ` : nothing}
                ${this.reports.map((report) => html`
                  <tr class=${classMap({ 'table-info': this.selectedReport === report })} data-mutation-group=${report.mutationHashes.join('-')}
                      @click=${() => this.selectReport(report)}
                      @keydown=${(e: KeyboardEvent) => this.handleReportKeydown(e, report)}
                      tabindex="0"
                      role="button"
                      aria-label="${labels.get('module.label.showDetails', [report.details.effectiveDirective, report.details.blockedUri])}">
                    <td>${report.created}</td>
                    <td>${report.scope}</td>
                    <td>
                      <span class="badge badge-warning">${report.count}</span>
                      ${report.details.effectiveDirective}
                    </td>
                    <td>${this.shortenUri(report.details.blockedUri)}</td>
                    <td>${report.attributes.join(', ')}</td>
                  </tr>
                `)}
                </tbody>
              </table>
            </div>
          </div>
          <div class="infolist-info${this.selectedReport ? ' infolist-info-showrecord' : ''}">
            ${this.renderGuide()}
            ${this.renderSelectedReport()}
          </div>
        </div>
      </div>
    `;
  }

  protected renderNavigation(): TemplateResult {
    return html`
      <div class="btn-toolbar">
        <button type="button" class="btn btn-default dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="${labels.get('module.label.scope')}">
          ${null === this.selectedScope ? labels.get('module.label.all') : this.selectedScope}
        </button>
        <ul class="dropdown-menu">
          <button class="dropdown-item dropdown-item-spaced" title="${labels.get('module.label.all')}" @click=${() => this.selectScope(null!)}>
            <span class="${null === this.selectedScope ? 'text-primary' : '' }">
              <typo3-backend-icon identifier="${null === this.selectedScope ? 'actions-dot' : 'empty-empty'}" size="small"></typo3-backend-icon>
            </span>
            ${labels.get('module.label.all')}
          </button>
          ${this.scopes.map((scope) => html`
            <li>
              <button class="dropdown-item dropdown-item-spaced" title="${scope}" @click=${() => this.selectScope(scope)}>
                <span class="${scope === this.selectedScope ? 'text-primary' : '' }">
                  <typo3-backend-icon identifier="${scope === this.selectedScope ? 'actions-dot' : 'empty-empty'}" size="small"></typo3-backend-icon>
                </span>
                ${scope}
              </button>
            </li>`)}
        </ul>
        <button type="button" class="btn btn-danger" title="${labels.get('module.label.removeAll')}" @click=${() => this.invokeDeleteReportsAction()}>
          ${labels.get('module.label.removeAll')}
          ${this.selectedScope !== null ? html`"${this.selectedScope}"` : nothing}
        </button>
      </div>`;
  }

  protected renderGuide(): TemplateResult {
    return html`${!this.selectedReport ? html`
      <div class="infolist-info-norecord">
        <div class="card mb-0">
          <div class="card-body">
            <p>${labels.get('module.label.guide.no_record_selected')}</p>
          </div>
        </div>
      </div>
    ` : nothing }`;
  }

  protected renderSelectedReport(): TemplateResult {
    const report = this.selectedReport;
    return html`${report ? html`
      <div class="infolist-info-record">
        <div class="card mb-0" tabindex="-1" id="report-details" @keydown=${(e: KeyboardEvent) => this.handleDetailsKeydown(e)}>
          <div class="card-header">
            <h3>${labels.get('module.label.details')}</h3>
          </div>
          <div class="card-body">
            <dl>
              <dt>${labels.get('module.label.directive')} / ${labels.get('module.label.disposition')}</dt>
              <dd>${report.details.effectiveDirective} / ${report.details.disposition}</dd>

              <dt>${labels.get('module.label.document_uri')}</dt>
              <dd>${report.details.documentUri} ${this.renderCodeLocation(report)}</dd>

              ${report.details.sourceFile && report.details.sourceFile !== report.details.documentUri ? html`
                <dt>${labels.get('module.label.source_file')}</dt>
                <dd>${report.details.sourceFile}</dd>
              ` : nothing}

              <dt>${labels.get('module.label.blocked_uri')}</dt>
              <dd>${report.details.blockedUri}</dd>

              ${report.details.scriptSample ? html`
                <dt>${labels.get('module.label.sample')}</dt>
                <dd><code>${report.details.scriptSample}</code></dd>
              ` : nothing}

              ${report.meta.agent ? html`
                <dt>${labels.get('module.label.user_agent')}</dt>
                <dd><code>${report.meta.agent}</code></dd>
              ` : nothing}

              <dt>${labels.get('module.label.uuid')}</dt>
              <dd><code>${report.uuid}</code></dd>

              <dt>${labels.get('module.label.summary')}</dt>
              <dd><code>${report.summary}</code></dd>
            </dl>
          </div>
          ${this.suggestions.length > 0 ? html`
            <div class="card-header">
              <h3>${labels.get('module.label.suggestions')}</h3>
            </div>
          ` : nothing}
          ${this.suggestions.map((suggestion) => html`
            <div class="card-body">
              <h4>${suggestion.label || suggestion.identifier}</h4>
              ${suggestion.collection.mutations.map((mutation) => html`
                <p>
                  <i>${mutation.mode}</i>
                  <code>${mutation.directive}: ${mutation.sources.join(' ')}</code>
                </p>
              `)}
              <button class="btn btn-primary" @click=${() => this.invokeMutateReportAction(report, suggestion)}>
                <typo3-backend-icon identifier="actions-check" size="small"></typo3-backend-icon>
                ${labels.get('module.button.apply')}
              </button>
            </div>
          `)}

          <div class="card-footer">
            <button class="btn btn-default" @click=${() => this.selectReport(null!)}>
              <typo3-backend-icon identifier="actions-close" size="small"></typo3-backend-icon>
              ${labels.get('module.button.close')}
            </button>
            <button class="btn btn-default" @click=${() => this.invokeMuteReportAction(report)}>
              <typo3-backend-icon identifier="actions-ban" size="small"></typo3-backend-icon>
              ${labels.get('module.button.mute')}
            </button>
            <button class="btn btn-default" @click=${() => this.invokeDeleteReportAction(report)}>
              <typo3-backend-icon identifier="actions-delete" size="small"></typo3-backend-icon>
              ${labels.get('module.button.delete')}
            </button>
          </div>
        </div>
      </div>
    ` : nothing }`;
  }

  private renderCodeLocation(report: SummarizedCspReport): TemplateResult|symbol {
    if (!report.details.lineNumber) {
      return nothing;
    }
    const parts = [report.details.lineNumber];
    if (report.details.columnNumber) {
      parts.push(report.details.columnNumber);
    }
    return html`(${parts.join(':')})`;
  }

  private selectReport(report: SummarizedCspReport): void {
    this.suggestions = [];
    if (report !== null && this.selectedReport !== report) {
      // Store the currently focused element before changing selection
      this.previouslyFocusedRow = document.activeElement as HTMLElement;
      this.selectedReport = report;
      this.invokeHandleReportAction(report)
        .then((suggestions: MutationSuggestion[]) => this.suggestions = suggestions);
    } else {
      this.selectedReport = null;
      // Restore focus to the previously focused row when closing
      if (this.previouslyFocusedRow) {
        this.updateComplete.then(() => {
          this.previouslyFocusedRow?.focus();
          this.previouslyFocusedRow = null;
        });
      }
    }
  }

  private handleReportKeydown(event: KeyboardEvent, report: SummarizedCspReport): void {
    // Handle Enter/Space to select report
    if (event.key === 'Enter' || event.key === 'Space' || event.key === ' ') {
      event.preventDefault();
      this.selectReport(report);
      return;
    }

    // Arrow key navigation
    const currentRow = event.currentTarget as HTMLElement;
    let targetRow: HTMLElement | null = null;

    switch (event.key) {
      case 'ArrowDown':
        event.preventDefault();
        targetRow = currentRow.nextElementSibling as HTMLElement;
        break;
      case 'ArrowUp':
        event.preventDefault();
        targetRow = currentRow.previousElementSibling as HTMLElement;
        break;
      case 'Home':
        event.preventDefault();
        targetRow = currentRow.parentElement?.firstElementChild as HTMLElement;
        break;
      case 'End':
        event.preventDefault();
        targetRow = currentRow.parentElement?.lastElementChild as HTMLElement;
        break;
      default:
        return;
    }

    if (targetRow && targetRow.hasAttribute('tabindex')) {
      targetRow.focus();
    }
  }

  private handleDetailsKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
      event.preventDefault();
      this.selectReport(null!);
    }
  }

  private focusFirstReportRow(): void {
    this.updateComplete.then(() => {
      const firstRow = this.querySelector<HTMLElement>('tbody tr[tabindex="0"]');
      firstRow?.focus();
    });
  }

  private selectScope(scope: string): void {
    this.selectedScope = scope;
    this.fetchReports();
  }

  private fetchReports(): void {
    this.invokeFetchReportsAction().then((reports: SummarizedCspReport[]) => this.reports = reports);
  }

  /*
   * Remote API calls
   */

  private filterReports(...uuids: string[]): void {
    if (this.selectedReport !== null && uuids.includes(this.selectedReport.uuid)) {
      this.selectedReport = null;
    }
    this.reports = this.reports.filter((report) => !uuids.includes(report.uuid));
  }

  private invokeFetchReportsAction(): Promise<SummarizedCspReport[]> {
    return (new AjaxRequest(this.controlUri))
      .post({ action: 'fetchReports', scope: this.selectedScope || '' })
      .then((response: AjaxResponse) => response.resolve('application/json'));
  }

  private invokeHandleReportAction(report: SummarizedCspReport) {
    return (new AjaxRequest(this.controlUri))
      .post({ action: 'handleReport', uuid: report.uuid })
      .then((response: AjaxResponse) => response.resolve('application/json'));
  }

  private invokeMutateReportAction(report: SummarizedCspReport, suggestion: MutationSuggestion) {
    const summaries = this.reports
      .filter((other) => other.mutationHashes.includes(suggestion.hash))
      .map((other) => other.summary);
    return (new AjaxRequest(this.controlUri))
      .post({ action: 'mutateReport', scope: report.scope, hmac: suggestion.hmac, suggestion, summaries })
      .then((response: AjaxResponse) => response.resolve('application/json'))
      .then((response: CspReportUuids) => this.filterReports(...response.uuids));
  }

  private invokeMuteReportAction(report: SummarizedCspReport): void {
    (new AjaxRequest(this.controlUri))
      .post({ action: 'muteReport', summaries: [report.summary] })
      .then((response: AjaxResponse) => response.resolve('application/json'))
      .then((response: CspReportUuids) => this.filterReports(...response.uuids))
      .then(() => this.focusFirstReportRow());
  }

  private invokeDeleteReportAction(report: SummarizedCspReport): void {
    (new AjaxRequest(this.controlUri))
      .post({ action: 'deleteReport', summaries: [report.summary] })
      .then((response: AjaxResponse) => response.resolve('application/json'))
      .then((response: CspReportUuids) => this.filterReports(...response.uuids))
      .then(() => this.focusFirstReportRow());
  }

  private invokeDeleteReportsAction(): void {
    (new AjaxRequest(this.controlUri))
      .post({ action: 'deleteReports', scope: this.selectedScope || '' })
      .then((response: AjaxResponse) => response.resolve('application/json'))
      .then(() => this.fetchReports())
      .then(() => this.selectReport(null!));
  }

  /*
   * Helper methods
   */

  private shortenUri(value: string): string
  {
    if (value === 'inline') {
      return value;
    }
    try {
      const uri = new URL(value);
      return uri.hostname;
    } catch {
      return value;
    }
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-backend-security-csp-reports': CspReports;
  }
}
