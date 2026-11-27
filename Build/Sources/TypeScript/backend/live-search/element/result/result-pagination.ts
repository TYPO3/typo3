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

import { customElement, property } from 'lit/decorators.js';
import { html, LitElement, nothing, type TemplateResult } from 'lit';
import { classMap } from 'lit/directives/class-map.js';
import '@typo3/backend/element/icon-element';
import type { SelectPageEventData } from '@typo3/backend/live-search/live-search';

export type Pagination = {
  itemsPerPage: number,
  currentPage: number,
  firstPage: number,
  lastPage: number,
  allPageNumbers: number[],
  previousPageNumber: number|null,
  nextPageNumber: number|null,
  hasMorePages: boolean,
  hasLessPages: boolean,
};

@customElement('typo3-backend-live-search-result-pagination')
export class ResultPagination extends LitElement {
  @property({ type: Object }) pagination: Pagination|null = null;
  @property({ type: Boolean, attribute: false }) loading: boolean = false;

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    // Avoid shadow DOM for Bootstrap CSS to be applied
    return this;
  }

  protected override render(): TemplateResult | symbol {
    const pagination = this.pagination;
    if (this.loading || pagination === null || pagination.allPageNumbers.length <= 1) {
      return nothing;
    }

    const hasPreviousPage = pagination.previousPageNumber !== null && pagination.previousPageNumber >= pagination.firstPage;
    const hasNextPage = pagination.nextPageNumber !== null && pagination.nextPageNumber <= pagination.lastPage;

    return html`<nav>
      <ul class="pagination">
        <li class="page-item">
          ${this.renderButton(pagination.previousPageNumber, html`<typo3-backend-icon identifier="actions-view-paging-previous" size="small"></typo3-backend-icon>`, !hasPreviousPage)}
        </li>
        ${!pagination.allPageNumbers.includes(pagination.firstPage) ? html`
          <li class="page-item">
            ${this.renderButton(pagination.firstPage, pagination.firstPage)}
          </li>` : nothing}
        ${pagination.hasLessPages ? html`<li class="page-item disabled"><span class="page-link disabled">&hellip;</span></li>` : nothing}
        ${pagination.allPageNumbers.map((page) => html`
          <li class="page-item">
            ${this.renderButton(page, page, false, pagination.currentPage === page)}
          </li>
        `)}
        ${pagination.hasMorePages ? html`<li class="page-item"><span class="page-link disabled">&hellip;</span></li>` : nothing}
        ${!pagination.allPageNumbers.includes(pagination.lastPage) ? html`
          <li class="page-item">
            ${this.renderButton(pagination.lastPage, pagination.lastPage)}
          </li>` : nothing}
        <li class="page-item">
          ${this.renderButton(pagination.nextPageNumber, html`<typo3-backend-icon identifier="actions-view-paging-next" size="small"></typo3-backend-icon>`, !hasNextPage)}
        </li>
      </ul>
    </nav>`;
  }

  private renderButton(page: number|null, content: TemplateResult|number, disabled: boolean = false, active: boolean = false): TemplateResult {
    const isDisabled = disabled || page === null;
    return html`<button
      type="button"
      class=${classMap({ 'page-link': true, active, disabled: isDisabled })}
      aria-current=${active ? 'page' : nothing}
      ?disabled=${isDisabled}
      @click=${(): void => this.dispatchPaginationEvent(page!)}
    >${content}</button>`;
  }

  private dispatchPaginationEvent(page: number): void {
    const liveSearchContainer = this.closest('typo3-backend-live-search')!;
    liveSearchContainer.dispatchEvent(new CustomEvent<SelectPageEventData>('livesearch:pagination-selected', {
      detail: {
        offset: (page - 1) * this.pagination!.itemsPerPage,
      }
    }));
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-backend-live-search-result-pagination': ResultPagination;
  }
}
