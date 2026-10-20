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
import { customElement, property, state } from 'lit/decorators.js';
import { ifDefined } from 'lit/directives/if-defined.js';
import { unsafeHTML } from 'lit/directives/unsafe-html.js';
import labels from '~labels/backend.messages';
import altDocLabels from '~labels/backend.alt_doc';
import coreLabels from '~labels/core.core';
import { SearchResultHighlighter } from '@typo3/backend/utility/search-result-highlighter';
import { SearchAnnouncer, SearchableList } from '@typo3/backend/utility/searchable-list';
import '@typo3/backend/element/icon-element';

interface SearchableOption {
  id: string;
  label: string;
  term: string;
  disabled: boolean;
  group: SearchableGroup | null;
  element: HTMLOptionElement;
}

interface SearchableGroup {
  id: string;
  label: string;
  options: SearchableOption[];
}

type Entry = SearchableOption | SearchableGroup;
let idCounter = 0;

/**
 * Searchable replacement for the popup of a native single select.
 * The source select owns form values and dispatches the native events.
 */
@customElement('typo3-backend-searchable-select')
export class SearchableSelectElement extends LitElement {
  @property({ type: String }) public label = '';
  @state() private isOpen = false;
  @state() private query = '';
  @state() private searchVisible = false;
  @state() private highlightedId: string | null = null;
  @state() private entries: Entry[] = [];
  @state() private announcement = '';

  private select: HTMLSelectElement | null = null;
  private controller: AbortController | null = null;
  private observer: MutationObserver | null = null;
  private readonly internalId = 'searchable-select-' + idCounter++;
  private readonly highlighter = new SearchResultHighlighter();
  private readonly announcer = new SearchAnnouncer(message => this.announcement = message);
  private term = '';
  private originalTabindex: string | null = null;
  private originalAriaHidden: string | null = null;
  private lastAnnouncedGroup: SearchableGroup | null = null;
  private scrollToHighlight = false;

  public get value(): string {
    return this.select?.value ?? '';
  }

  public set value(value: string) {
    if (this.select) {
      this.select.value = value;
      this.syncWithSelect();
    }
  }

  public override connectedCallback(): void {
    super.connectedCallback();
    queueMicrotask(() => this.initialize());
  }

  public override disconnectedCallback(): void {
    super.disconnectedCallback();
    this.close(false);
    this.controller?.abort();
    this.controller = null;
    this.observer?.disconnect();
    this.highlighter.clear();
    if (this.select) {
      this.select.classList.remove('searchable-select-native');
      for (const [name, value] of [['tabindex', this.originalTabindex], ['aria-hidden', this.originalAriaHidden]] as const) {
        if (value === null) {
          this.select.removeAttribute(name);
        } else {
          this.select.setAttribute(name, value);
        }
      }
    }
  }

  public override focus(options?: FocusOptions): void {
    this.getTrigger()?.focus(options);
  }

  protected override createRenderRoot(): HTMLElement {
    return this;
  }

  protected override willUpdate(): void {
    this.highlighter.clear();
  }

  protected override updated(): void {
    if (this.isOpen && this.term) {
      this.querySelectorAll<HTMLElement>('.searchable-select-option-label').forEach(label => this.highlighter.highlight(label, this.term));
    }
    if (this.isOpen && this.scrollToHighlight && this.highlightedId) {
      this.scrollToActiveOption();
    }
    this.scrollToHighlight = false;
  }

  protected override render(): TemplateResult | typeof nothing {
    if (!this.select) {
      return nothing;
    }
    const labelIds = this.getLabelIds(this.select);
    const name = labelIds === null ? this.getAccessibleName(this.select) : undefined;
    const listboxId = this.internalId + '-listbox';
    return html`
      <button type="button" class="${this.select.className.replace('searchable-select-native', '')} searchable-select-trigger"
        role="combobox" aria-haspopup="listbox" aria-expanded="${this.isOpen}" aria-controls="${ifDefined(this.isOpen ? listboxId : undefined)}"
        aria-activedescendant="${ifDefined(this.isOpen ? this.highlightedId ?? undefined : undefined)}"
        aria-labelledby="${ifDefined(labelIds ?? undefined)}" aria-label="${ifDefined(name)}"
        aria-describedby="${ifDefined(this.select.getAttribute('aria-describedby') ?? undefined)}"
        aria-invalid="${ifDefined(this.select.getAttribute('aria-invalid') ?? undefined)}"
        aria-required="${this.select.required}" ?disabled="${this.select.matches(':disabled')}"
        @click="${() => this.isOpen ? this.close() : this.open()}">${this.select.selectedOptions[0]?.label ?? ''}</button>
      <div class="searchable-select-popup" popover="manual">
        ${this.renderSearch(listboxId)}
        ${this.isOpen ? html`
          <div class="searchable-select-options" id="${listboxId}" role="listbox" tabindex="0"
            aria-labelledby="${ifDefined(labelIds ?? undefined)}" aria-label="${ifDefined(name)}">
            ${this.entries.map(entry => 'options' in entry ? this.renderGroup(entry) : this.renderOption(entry))}
          </div>` : nothing}
        <div class="searchable-select-status ${this.isOpen && this.getVisibleOptions().length === 0 ? '' : 'visually-hidden'}"
          role="status" aria-live="polite" aria-atomic="true">${this.announcement}</div>
        ${this.isOpen ? this.renderSizer() : nothing}
      </div>
    `;
  }

  private initialize(): void {
    if (!this.isConnected || this.controller) {
      return;
    }
    const select = this.querySelector<HTMLSelectElement>(':scope > select');
    if (select === null) {
      return;
    }
    if (!this.canEnhance(select)) {
      return;
    }
    this.select = select;
    this.controller = new AbortController();
    const options = { signal: this.controller.signal };
    this.addEventListener('keydown', this.handleKeydown, { ...options, capture: true });
    window.addEventListener('resize', this.positionListbox, options);
    window.addEventListener('scroll', this.positionListbox, { ...options, capture: true });
    window.visualViewport?.addEventListener('resize', this.positionListbox, options);
    window.visualViewport?.addEventListener('scroll', this.positionListbox, options);
    window.addEventListener('blur', () => this.close(false), options);
    this.originalTabindex = this.select.getAttribute('tabindex');
    this.originalAriaHidden = this.select.getAttribute('aria-hidden');
    this.select.classList.add('searchable-select-native');
    this.select.tabIndex = -1;
    this.select.setAttribute('aria-hidden', 'true');
    this.select.addEventListener('change', () => this.syncWithSelect(), options);
    this.select.addEventListener('focus', () => this.focus(), options);
    this.select.addEventListener('invalid', () => this.focus(), options);
    this.select.form?.addEventListener('reset', () => queueMicrotask(() => {
      this.close(false);
      this.syncWithSelect();
    }), options);
    document.addEventListener('pointerdown', this.handleOutsidePointerdown, options);
    this.addEventListener('focusout', () => queueMicrotask(() => {
      if (!this.contains(document.activeElement)) {
        this.close(false);
      }
    }), options);
    this.observer = new MutationObserver(() => this.syncWithSelect());
    this.observer.observe(this.select, { subtree: true, childList: true, characterData: true, attributes: true });
    this.syncWithSelect();
  }

  /**
   * Multiple selects and listboxes stay native, and so do selects on touch
   * devices, which show their own picker.
   */
  private canEnhance(select: HTMLSelectElement): boolean {
    if (select.multiple || select.size > 1) {
      return false;
    }
    return !window.matchMedia('(pointer: coarse) and (hover: none)').matches;
  }

  private renderSearch(listboxId: string): TemplateResult {
    const clearLabel = coreLabels.get('labels.inputfield.clearButton.title');
    return html`<div class="form-control-clearable-wrapper searchable-select-search-field" ?hidden="${!this.searchVisible}">
      <input type="search" id="${this.internalId}-search" class="form-control searchable-select-search" autocomplete="off"
        autocapitalize="off" spellcheck="false" aria-autocomplete="list" aria-controls="${ifDefined(this.isOpen ? listboxId : undefined)}"
        aria-activedescendant="${ifDefined(this.isOpen ? this.highlightedId ?? undefined : undefined)}"
        aria-label="${altDocLabels.get('tcatree.findItem')}" placeholder="${altDocLabels.get('tcatree.findItem')}"
        ?hidden="${!this.searchVisible}" .value="${this.query}" @input="${this.handleInput}">
      <button type="button" class="close searchable-select-clear" tabindex="-1" title="${clearLabel}" aria-label="${clearLabel}"
        ?hidden="${!this.query}" @mousedown="${(event: MouseEvent) => event.preventDefault()}" @click="${this.clearSearch}"></button>
    </div>`;
  }

  /**
   * Renders all entries invisibly and unwrapped, so the popup width fits the
   * longest entry and does not change while filtering.
   */
  private renderSizer(): TemplateResult {
    const hasIcons = this.getOptions().some(option => option.element.dataset.icon);
    const renderEntry = (label: string, isGroup = false): TemplateResult => html`
      <div class="searchable-select-sizer-entry ${isGroup ? 'searchable-select-sizer-group' : ''}">
        ${hasIcons && !isGroup ? html`<span class="searchable-select-sizer-icon"></span>` : nothing}
        <span>${label}</span>
        <span class="searchable-select-sizer-icon"></span>
      </div>`;
    const entries = this.entries.flatMap(entry => 'options' in entry
      ? [renderEntry(entry.label, true), ...entry.options.map(option => renderEntry(option.label))]
      : [renderEntry(entry.label)]);
    return html`<div class="searchable-select-sizer" aria-hidden="true">${entries}</div>`;
  }

  private renderGroup(group: SearchableGroup): TemplateResult {
    return html`<div class="searchable-select-group" role="group" aria-labelledby="${group.id}" ?hidden="${!group.options.some(option => this.isVisible(option))}">
      <div class="searchable-select-group-label" id="${group.id}">${group.label}</div>
      ${group.options.map(option => this.renderOption(option))}
    </div>`;
  }

  private renderOption(option: SearchableOption): TemplateResult | typeof nothing {
    if (!this.isVisible(option)) {
      return nothing;
    }
    return html`<div class="searchable-select-option" id="${option.id}" role="option"
      aria-selected="${option.element.selected}" aria-disabled="${ifDefined(option.disabled ? 'true' : undefined)}"
      ?data-active="${option.id === this.highlightedId}" @mouseenter="${() => !option.disabled && this.highlight(option, false)}"
      @mousedown="${(event: MouseEvent) => event.preventDefault()}"
      @click="${() => this.commit(option)}">
      ${option.element.dataset.icon ? html`<span class="searchable-select-option-icon" aria-hidden="true">${unsafeHTML(option.element.dataset.icon)}</span>` : nothing}
      <span class="searchable-select-option-label">${option.label}</span>
      ${option.element.selected ? html`<span class="searchable-select-option-indicator" aria-hidden="true"><typo3-backend-icon identifier="actions-check" size="small"></typo3-backend-icon></span>` : nothing}
    </div>`;
  }

  /**
   * Returns the IDs of the elements that name the select, as in the
   * select-only combobox pattern. Labels without an ID get one.
   */
  private getLabelIds(select: HTMLSelectElement): string | null {
    const labelledBy = select.getAttribute('aria-labelledby');
    if (labelledBy) {
      return labelledBy;
    }
    if (select.hasAttribute('aria-label')) {
      return null;
    }
    const selectLabels = Array.from(select.labels ?? []);
    if (selectLabels.length === 0) {
      return null;
    }
    return selectLabels.map((label, index) => {
      label.id ||= `${this.internalId}-label-${index}`;
      return label.id;
    }).join(' ');
  }

  private getAccessibleName(select: HTMLSelectElement): string {
    return select.getAttribute('aria-label') || this.label || select.name;
  }

  /**
   * Updates the closed trigger only. The option list is read again only
   * while it is open.
   */
  private syncWithSelect(): void {
    if (this.select!.matches(':disabled')) {
      this.close();
    }
    if (this.isOpen) {
      this.readSelect();
      return;
    }
    this.requestUpdate();
  }

  private readSelect(): void {
    const entries: Entry[] = [];
    let count = 0;
    const createOption = (element: HTMLOptionElement, group: SearchableGroup | null): SearchableOption => ({
      id: `${this.internalId}-option-${count++}`,
      label: element.label,
      term: SearchResultHighlighter.normalize(element.label),
      group,
      element,
      disabled: element.disabled || (element.parentElement instanceof HTMLOptGroupElement && element.parentElement.disabled),
    });
    for (const child of Array.from(this.select!.children)) {
      if (child instanceof HTMLOptionElement && !child.hidden) {
        entries.push(createOption(child, null));
        continue;
      }
      if (!(child instanceof HTMLOptGroupElement) || child.hidden) {
        continue;
      }
      const group: SearchableGroup = { id: `${this.internalId}-group-${entries.length}`, label: child.label, options: [] };
      group.options = Array.from(child.children)
        .filter((option): option is HTMLOptionElement => option instanceof HTMLOptionElement && !option.hidden)
        .map(option => createOption(option, group));
      entries.push(group);
    }
    this.entries = entries;
  }

  private setQuery(query: string): void {
    this.query = query;
    this.term = SearchResultHighlighter.normalize(query.trim());
  }

  private getOptions(): SearchableOption[] {
    return this.entries.flatMap(entry => 'options' in entry ? entry.options : [entry]);
  }

  private isVisible(option: SearchableOption): boolean {
    return option.term.includes(this.term);
  }

  private getVisibleOptions(): SearchableOption[] {
    return this.getOptions().filter(option => this.isVisible(option));
  }

  private getTrigger(): HTMLElement | null {
    return this.querySelector('.searchable-select-trigger');
  }

  private getInput(): HTMLInputElement | null {
    return this.querySelector('.searchable-select-search');
  }

  private async open(initial = ''): Promise<void> {
    if (this.select?.matches(':disabled')) {
      return;
    }
    this.setQuery(initial);
    this.lastAnnouncedGroup = null;
    this.readSelect();
    this.searchVisible = initial !== '' || this.getOptions().length >= SearchableList.threshold;
    this.isOpen = true;
    this.highlight(this.getVisibleOptions().find(option => option.element.selected && !option.disabled)
      ?? this.getVisibleOptions().find(option => !option.disabled) ?? null, false);
    await this.updateComplete;
    if (!this.isOpen || !this.isConnected) {
      return;
    }
    this.querySelector<HTMLElement>('.searchable-select-popup')!.showPopover();
    this.positionListbox();
    this.announceResults();
    if (this.searchVisible) {
      const input = this.getInput();
      input?.focus();
      input?.setSelectionRange(this.query.length, this.query.length);
    } else {
      this.getTrigger()?.focus();
    }
  }

  private close(restoreFocus = true): void {
    this.highlighter.clear();
    this.announcer.cancel();
    const wasOpen = this.isOpen;
    this.isOpen = false;
    this.setQuery('');
    this.highlightedId = null;
    this.announcement = '';
    const popup = this.querySelector<HTMLElement>('.searchable-select-popup');
    if (popup?.matches(':popover-open')) {
      popup.hidePopover();
    }
    if (restoreFocus && wasOpen) {
      this.focus();
    }
  }

  private commit(option: SearchableOption): void {
    if (option.disabled) {
      return;
    }
    const hasChanged = !option.element.selected;
    option.element.selected = true;
    this.close();
    this.requestUpdate();
    if (hasChanged) {
      this.select!.dispatchEvent(new Event('input', { bubbles: true }));
      this.select!.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  private highlight(option: SearchableOption | null, announceGroup: boolean): void {
    this.highlightedId = option?.id ?? null;
    this.scrollToHighlight = true;
    this.requestUpdate();
    if (announceGroup && option?.group && option.group !== this.lastAnnouncedGroup) {
      this.announcer.announce(labels.get('searchable_select.group', { group: option.group.label, count: option.group.options.filter(item => this.isVisible(item)).length }));
    }
    this.lastAnnouncedGroup = option?.group ?? null;
  }

  private highlightFirstOption(): void {
    this.highlight(this.getVisibleOptions().find(option => !option.disabled) ?? null, false);
  }

  private scrollToActiveOption(): void {
    const list = this.querySelector<HTMLElement>('.searchable-select-options');
    const active = this.highlightedId ? this.querySelector<HTMLElement>('#' + CSS.escape(this.highlightedId)) : null;
    if (!list || !active || !list.contains(active)) {
      return;
    }
    if (active === list.querySelector('.searchable-select-option:not([aria-disabled="true"])')) {
      list.scrollTop = 0;
      return;
    }
    SearchableList.scrollIntoView(list, active, list.getBoundingClientRect().top + list.clientTop);
  }

  private announceResults(): void {
    if (!this.query) {
      this.announcer.announce('');
      return;
    }
    const count = this.getVisibleOptions().length;
    this.announcer.announce(labels.get('searchable_select.results', { count }), count === 0 ? 0 : 500);
  }

  private readonly handleOutsidePointerdown = (event: PointerEvent): void => {
    if (!this.isOpen) {
      return;
    }
    if (this.contains(event.target as Node)) {
      return;
    }
    this.close(false);
  };

  private readonly positionListbox = (event?: Event): void => {
    if (!this.isOpen || !this.select) {
      return;
    }
    if (event?.type === 'scroll' && event.target instanceof Node && this.contains(event.target)) {
      return;
    }
    const popup = this.querySelector<HTMLElement>('.searchable-select-popup')!;
    const trigger = this.getTrigger()!;
    const rect = trigger.getBoundingClientRect();
    const viewport = window.visualViewport;
    const top = viewport?.offsetTop ?? 0;
    const left = viewport?.offsetLeft ?? 0;
    const width = viewport?.width ?? window.innerWidth;
    const below = top + (viewport?.height ?? window.innerHeight) - rect.bottom - 8;
    const above = rect.top - top - 8;
    const upwards = below < 240 && above > below;
    popup.style.minWidth = `${Math.min(rect.width, width - 16)}px`;
    popup.style.maxWidth = `${width - 16}px`;
    const popupWidth = popup.getBoundingClientRect().width;
    const start = getComputedStyle(trigger).direction === 'rtl' ? rect.right - popupWidth : rect.left;
    popup.style.left = `${Math.max(left + 8, Math.min(start, left + width - popupWidth - 8))}px`;
    popup.style.maxHeight = `${Math.max(0, upwards ? above : below)}px`;
    popup.style.top = upwards ? 'auto' : `${rect.bottom + 4}px`;
    popup.style.bottom = upwards ? `${window.innerHeight - rect.top + 4}px` : 'auto';
    this.scrollToActiveOption();
  };

  private readonly clearSearch = (): void => {
    const input = this.getInput()!;
    input.value = '';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
  };

  private readonly handleInput = (event: InputEvent): void => {
    event.stopPropagation();
    this.highlighter.clear();
    this.setQuery((event.target as HTMLInputElement).value);
    this.highlightFirstOption();
    this.announceResults();
  };

  private readonly handleKeydown = (event: KeyboardEvent): void => {
    const target = event.target as HTMLElement;
    const input = target === this.getInput();
    if (target instanceof HTMLInputElement && !input || target instanceof HTMLTextAreaElement || target.isContentEditable) {
      return;
    }
    if (event.isComposing) {
      if (input) {
        event.stopPropagation();
      }
      return;
    }
    if (event.key === 'Tab') {
      this.close();
      return;
    }
    if (event.key === 'Escape' && this.isOpen) {
      event.preventDefault();
      event.stopPropagation();
      this.handleEscape();
      return;
    }
    if (['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End'].includes(event.key) && (!input || !['Home', 'End'].includes(event.key))) {
      event.preventDefault();
      event.stopPropagation();
      if (!this.isOpen) {
        void this.open();
      } else {
        const options = this.getVisibleOptions().filter(option => !option.disabled);
        const index = options.findIndex(option => option.id === this.highlightedId);
        this.highlight(options[this.nextIndex(event.key, index, options.length)] ?? null, true);
      }
      return;
    }
    if (event.key === 'Enter' && !target.closest('.searchable-select-clear')) {
      event.preventDefault();
      event.stopPropagation();
      if (!this.isOpen) {
        void this.open();
      } else {
        const option = this.getVisibleOptions().find(option => option.id === this.highlightedId);
        if (option) {
          this.commit(option);
        }
      }
      return;
    }
    const backspace = event.key === 'Backspace' && this.isOpen;
    if (!input && ((event.key.length === 1 && event.key !== ' ') || backspace) && !event.ctrlKey && !event.metaKey && !event.altKey) {
      event.preventDefault();
      event.stopPropagation();
      if (!this.isOpen) {
        void this.open(event.key);
      } else {
        this.searchVisible = true;
        this.setQuery(backspace ? SearchableList.removeLastCharacter(this.query) : this.query + event.key);
        this.highlightFirstOption();
        void this.updateComplete.then(() => this.getInput()?.focus());
      }
    }
    if (input) {
      event.stopPropagation();
    }
  };

  /**
   * Clears the search term first, like a search field does. Without a
   * search term, Escape closes the list.
   */
  private handleEscape(): void {
    if (this.query === '') {
      this.close();
      return;
    }
    this.setQuery('');
    this.scrollToHighlight = true;
    this.announceResults();
  }

  private nextIndex(key: string, index: number, length: number): number {
    if (key === 'Home') {
      return 0;
    }
    if (key === 'End') {
      return length - 1;
    }
    const step = key.endsWith('Down') ? (key === 'PageDown' ? 10 : 1) : (key === 'PageUp' ? -10 : -1);
    return index < 0 ? (step > 0 ? 0 : length - 1) : Math.max(0, Math.min(length - 1, index + step));
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-backend-searchable-select': SearchableSelectElement;
  }
}
