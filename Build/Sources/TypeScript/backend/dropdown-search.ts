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

import { html, render } from 'lit';
import { ifDefined } from 'lit/directives/if-defined.js';
import { SearchResultHighlighter } from '@typo3/backend/utility/search-result-highlighter';
import { SearchAnnouncer, SearchableList } from '@typo3/backend/utility/searchable-list';

const disabledItem = ':disabled, .disabled, [aria-disabled="true"]';
const alwaysVisibleEntry = '[data-dropdown-search-always-visible]';

interface Labels {
  search: string;
  clear: string;
  results: (count: number) => string;
}

const fallbackLabels: Labels = {
  search: 'Search',
  clear: 'Clear',
  results: (count: number): string => count === 0 ? 'No results found' : `${count} results available`,
};

// Labels are imported lazily: this module is loaded on the login page as well,
// where label modules are not accessible and a static import would break it.
const loadLabels = async (): Promise<Labels> => {
  const [{ default: messages }, { default: altDoc }, { default: core }] = await Promise.all([
    import('~labels/backend.messages'),
    import('~labels/backend.alt_doc'),
    import('~labels/core.core'),
  ]);
  return {
    search: altDoc.get('tcatree.findItem'),
    clear: core.get('labels.inputfield.clearButton.title'),
    results: (count: number): string => messages.get('searchable_select.results', { count }),
  };
};

let idCounter = 0;

/**
 * This class adds a search to dropdown list menus that opt in with
 * data-dropdown-search="true". @typo3/backend/dropdown drives it.
 * Menu entries keep their original DOM and action handlers.
 *
 * @internal
 */
export class DropdownSearch {
  private static readonly instances = new WeakMap<HTMLElement, DropdownSearch>();
  private static labels: Labels | null = null;
  private static labelsRequest: Promise<Labels> | null = null;

  private readonly menu: HTMLElement;
  private readonly searchRow: HTMLLIElement;
  private readonly statusRow: HTMLLIElement;
  private readonly inputId = 'dropdown-search-' + idCounter++;
  private readonly highlighter = new SearchResultHighlighter();
  private readonly announcer = new SearchAnnouncer(message => {
    this.announcement = message;
    this.render();
  });
  private readonly originalVisibility = new Map<HTMLElement, HTMLElement['hidden']>();
  private query = '';
  private searchVisible = false;
  private announcement = '';

  private constructor(menu: HTMLElement) {
    this.menu = menu;
    this.searchRow = document.createElement('li');
    this.searchRow.className = 'dropdown-search';
    this.statusRow = document.createElement('li');
    this.statusRow.className = 'dropdown-search-status visually-hidden';
  }

  public get input(): HTMLInputElement | null {
    return this.searchRow.querySelector('input');
  }

  public get isSearchVisible(): boolean {
    return this.searchVisible;
  }

  /**
   * Returns the search of a top-level list menu that opts in with
   * data-dropdown-search="true".
   */
  public static for(menu: HTMLElement): DropdownSearch | null {
    if (!(menu instanceof HTMLUListElement)) {
      return null;
    }
    if (menu.dataset.dropdownSearch !== 'true') {
      return null;
    }
    if (menu.parentElement?.closest('.dropdown-menu')) {
      return null;
    }
    if (!menu.querySelector(':scope > li > .dropdown-item')) {
      return null;
    }
    let search = DropdownSearch.instances.get(menu);
    if (!search) {
      search = new DropdownSearch(menu);
      DropdownSearch.instances.set(menu, search);
    }
    return search;
  }

  private static isStructural(entry: HTMLElement): boolean {
    return entry.querySelector(':scope > .dropdown-header, :scope > .dropdown-divider') !== null;
  }

  private static isAlwaysVisible(entry: HTMLElement): boolean {
    return entry.matches(alwaysVisibleEntry) || entry.querySelector(alwaysVisibleEntry) !== null;
  }

  public prepare(): void {
    if (this.searchRow.parentElement !== this.menu) {
      this.menu.prepend(this.searchRow);
    }
    if (this.statusRow.parentElement !== this.menu) {
      this.menu.append(this.statusRow);
    }
    this.query = '';
    this.requestLabels();
    this.searchVisible = this.items().length >= SearchableList.threshold;
    this.render();
  }

  public reset(): void {
    this.highlighter.clear();
    this.announcer.cancel();
    this.query = '';
    this.announcement = '';
    this.originalVisibility.forEach((hidden, entry) => entry.hidden = hidden);
    this.originalVisibility.clear();
    this.render();
  }

  /**
   * Returns the visible entries of the menu, including the entries that
   * stay visible while searching.
   */
  public items(): HTMLElement[] {
    return Array.from(this.menu.querySelectorAll<HTMLElement>('.dropdown-item'))
      .filter(item => item.closest('.dropdown-menu') === this.menu && !item.closest('[hidden]'));
  }

  public focusInput(): void {
    this.input?.focus({ preventScroll: true });
    this.scrollToFocus();
  }

  public type(character: string): void {
    this.searchVisible = true;
    this.setQuery(this.query + character);
    this.focusInput();
  }

  public deleteCharacter(): void {
    this.searchVisible = true;
    this.setQuery(SearchableList.removeLastCharacter(this.query));
    this.focusInput();
  }

  /**
   * Clears the search term. Returns false when there was no search term.
   */
  public clearQuery(): boolean {
    if (this.query === '') {
      return false;
    }
    this.setQuery('');
    return true;
  }

  public activateFirstMatch(): void {
    if (this.query.trim() === '') {
      return;
    }
    this.matches().find(item => !item.matches(disabledItem))?.click();
  }

  /**
   * Keeps the focused entry visible below the sticky search field and
   * scrolls to the top for the first entry, so its group heading shows.
   */
  public scrollToFocus(): void {
    const active = document.activeElement;
    if (!(active instanceof HTMLElement)) {
      return;
    }
    if (active.closest('.dropdown-menu') !== this.menu) {
      return;
    }
    if (active === this.items().find(item => !item.matches(disabledItem)) || this.searchRow.contains(active)) {
      this.menu.scrollTop = 0;
      return;
    }
    const listTop = this.menu.getBoundingClientRect().top + this.menu.clientTop;
    const top = this.searchVisible ? Math.max(listTop, this.searchRow.getBoundingClientRect().bottom) : listTop;
    SearchableList.scrollIntoView(this.menu, active, top);
  }

  /**
   * Returns the visible entries that match the search term, without the
   * entries that stay visible while searching.
   */
  private matches(): HTMLElement[] {
    return this.items().filter(item => !DropdownSearch.isAlwaysVisible(item.closest('li') ?? item));
  }

  private setQuery(query: string): void {
    this.query = query;
    this.filter();
    this.announceResults();
    this.render();
  }

  private render(): void {
    const labels = DropdownSearch.labels ?? fallbackLabels;
    this.searchRow.hidden = !this.searchVisible;
    render(html`<div class="form-control-clearable-wrapper">
      <input type="search" id="${this.inputId}" class="form-control dropdown-search-input" autocomplete="off" autocapitalize="off"
        spellcheck="false" aria-controls="${ifDefined(this.menu.id || undefined)}" aria-label="${labels.search}"
        placeholder="${labels.search}" .value="${this.query}" @input="${this.handleInput}">
      <button type="button" class="close dropdown-search-clear" tabindex="-1" title="${labels.clear}" aria-label="${labels.clear}"
        ?hidden="${!this.query}" @mousedown="${(event: MouseEvent) => event.preventDefault()}" @click="${this.clear}"></button>
    </div>`, this.searchRow);
    render(html`<span role="status" aria-live="polite" aria-atomic="true">${this.announcement}</span>`, this.statusRow);
    this.statusRow.classList.toggle('visually-hidden', !this.query || this.matches().length > 0);
  }

  private requestLabels(): void {
    if (DropdownSearch.labels !== null) {
      return;
    }
    DropdownSearch.labelsRequest ??= loadLabels()
      .catch(() => fallbackLabels)
      .then(labels => DropdownSearch.labels = labels)
      .finally(() => DropdownSearch.labelsRequest = null);
    DropdownSearch.labelsRequest.then(() => this.render());
  }

  private filter(): void {
    this.highlighter.clear();
    const query = SearchResultHighlighter.normalize(this.query.trim());
    const entries = Array.from(this.menu.children).filter((entry): entry is HTMLElement =>
      entry instanceof HTMLElement && entry !== this.searchRow && entry !== this.statusRow);
    for (const entry of entries) {
      if (!this.originalVisibility.has(entry)) {
        this.originalVisibility.set(entry, entry.hidden);
      }
    }
    for (const entry of entries) {
      this.filterEntry(entry, query);
    }
    for (const [index, entry] of entries.entries()) {
      this.filterStructuralEntry(entry, query, entries.slice(0, index), entries.slice(index + 1));
    }
  }

  private filterEntry(entry: HTMLElement, query: string): void {
    if (DropdownSearch.isStructural(entry)) {
      return;
    }
    if (this.originalVisibility.get(entry)) {
      entry.hidden = true;
      return;
    }
    if (DropdownSearch.isAlwaysVisible(entry)) {
      entry.hidden = false;
      return;
    }
    const content = entry.cloneNode(true) as HTMLElement;
    content.querySelectorAll('[aria-hidden="true"], .icon').forEach(icon => icon.remove());
    entry.hidden = !SearchResultHighlighter.normalize(content.textContent).includes(query);
    if (query && !entry.hidden) {
      this.highlighter.highlight(entry, query);
    }
  }

  /**
   * Shows a heading only with a visible entry of its group, and a divider
   * only between visible entries.
   */
  private filterStructuralEntry(entry: HTMLElement, query: string, previous: HTMLElement[], following: HTMLElement[]): void {
    if (!DropdownSearch.isStructural(entry)) {
      return;
    }
    if (this.originalVisibility.get(entry)) {
      entry.hidden = true;
      return;
    }
    if (!query) {
      entry.hidden = false;
      return;
    }
    const isVisibleEntry = (option: HTMLElement): boolean => !option.hidden && !DropdownSearch.isStructural(option);
    if (entry.querySelector(':scope > .dropdown-header')) {
      const boundary = following.findIndex(option => DropdownSearch.isStructural(option));
      entry.hidden = !following.slice(0, boundary < 0 ? following.length : boundary).some(isVisibleEntry);
      return;
    }
    const visibleBefore = previous.filter(option => !option.hidden);
    if (visibleBefore.at(-1)?.querySelector(':scope > .dropdown-divider')) {
      entry.hidden = true;
      return;
    }
    entry.hidden = !visibleBefore.some(isVisibleEntry) || !following.some(isVisibleEntry);
  }

  private announceResults(): void {
    if (!this.query) {
      this.announcer.announce('');
      return;
    }
    const count = this.matches().length;
    const labels = DropdownSearch.labels ?? fallbackLabels;
    this.announcer.announce(labels.results(count), count === 0 ? 0 : 500);
  }

  private readonly handleInput = (event: Event): void => {
    event.stopPropagation();
    this.setQuery((event.target as HTMLInputElement).value);
  };

  private readonly clear = (): void => {
    this.clearQuery();
    this.input?.focus();
  };
}
