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

import { html, LitElement, type TemplateResult, nothing, type PropertyValues } from 'lit';
import { customElement, property, state } from 'lit/decorators.js';
import { live } from 'lit/directives/live.js';
import '@typo3/backend/element/spinner-element';
import '@typo3/backend/element/icon-element';
import Notification from '@typo3/backend/notification';
import DomHelper from '@typo3/backend/utility/dom-helper';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import { copyToClipboard } from '@typo3/backend/copy-to-clipboard';
import { markdown } from '@typo3/core/directive/markdown';
import '@typo3/backend/settings/editor/editable-setting';
import '@typo3/backend/number-input-wheel-guard';
import { SettingsMode, sanitizeSettingsMode } from '@typo3/backend/settings/enum/settings-mode.enum';
import '@typo3/backend/element/icon-element';
import labels from '~labels/backend.settingseditor';
import copyToClipboardLabels from '~labels/backend.copytoclipboard';

// preload known/common types
import '@typo3/backend/settings/type/bool';
import '@typo3/backend/settings/type/int';
import '@typo3/backend/settings/type/number';
import '@typo3/backend/settings/type/string';
import '@typo3/backend/settings/type/stringlist';

type ValueType = string|number|boolean|string[]|null;

export interface Category {
  key: string,
  label: string,
  description: string,
  icon: string,
  settings: EditableSetting[],
  categories: Category[],
}

interface FilteredCategory extends Category {
  settings: FilteredEditableSetting[],
  categories: FilteredCategory[],
  // runtime value calculated depending on filter (user entered search term)
  __hidden: boolean,
}

/** @see \TYPO3\CMS\Core\Settings\SettingDefinition */
export interface SettingDefinition {
  key: string,
  type: string,
  default: ValueType,
  label: string,
  description?: string|null,
  enum: ValueType[],
  categories: string[],
  tags: string[],
  options: Record<string, unknown>,
}

/** @see \TYPO3\CMS\Backend\Dto\Settings\EditableSetting */
export interface EditableSetting {
  definition: SettingDefinition,
  value: ValueType,
  systemDefault: ValueType,
  status: string,
  warnings: string[],
  typeImplementation: string,
}

interface FilteredEditableSetting extends EditableSetting {
  // runtime value calculated depending on filter (user entered search term)
  __hidden: boolean,
}

export type SettingsEditorNormalizedFormData = Record<string, string> & {
  settings: Record<string, string>;
};

export class SettingsEditorSubmitEvent extends Event {
  static readonly eventName = 'typo3:settings-editor:submit';

  constructor(
    public readonly originalEvent: SubmitEvent,
    public readonly formData: SettingsEditorNormalizedFormData,
  ) {
    super(SettingsEditorSubmitEvent.eventName, {
      bubbles: true,
      composed: true,
      cancelable: false,
    });
  }
}

@customElement('typo3-backend-settings-editor')
export class SettingsEditorElement extends LitElement {

  @property({ type: Array }) categories: Category[] = [];
  @property({ type: String, attribute: 'form-name' }) formName: string = 'settings_form';
  @property({ type: String, attribute: 'action-url' }) actionUrl: string = '';
  @property({ type: String, attribute: 'dump-url' }) dumpUrl: string = '';
  @property({ type: Object, attribute: 'custom-form-data' }) customFormData: Record<string, string> = {};
  @property({ type: String, converter: sanitizeSettingsMode }) mode: SettingsMode = SettingsMode.basic;

  @state() searchTerm: string = '';
  @state() activeCategory: string = '';

  private pinnedSelection: AbortController | null = null;
  private activeCategoryFrame: number | null = null;
  private scrollListener: AbortController | null = null;

  public override connectedCallback(): void {
    super.connectedCallback();
    this.scrollListener = new AbortController();
    DomHelper.scrollEventTarget(this).addEventListener('scroll', (): void => {
      this.adjustNavigationSize();
      this.scheduleActiveCategoryUpdate();
    }, { signal: this.scrollListener.signal });
  }

  public override disconnectedCallback() {
    super.disconnectedCallback();
    this.scrollListener?.abort();
    this.scrollListener = null;
    this.pinnedSelection?.abort();
    if (this.activeCategoryFrame !== null) {
      window.cancelAnimationFrame(this.activeCategoryFrame);
      this.activeCategoryFrame = null;
    }
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected adjustNavigationSize(): void {
    const scrollableParent = DomHelper.scrollableParent(this);
    const container = this.querySelector<HTMLElement>('.settings-navigation-inner');
    const settingsSearchElement = this.querySelector<HTMLElement>('.settings-search');
    const settingsNavigationElement = this.querySelector<HTMLElement>('.settings-navigation');
    if (settingsNavigationElement === null) {
      return;
    }

    if (container) {
      const scrollableParentRect = scrollableParent.getBoundingClientRect();
      const navigationRect = settingsNavigationElement.getBoundingClientRect();

      // For sticky elements, getBoundingClientRect() returns the actual visual position
      // which is what we need for calculating available space
      const startPosition = settingsSearchElement?.getBoundingClientRect().bottom ??
        Math.max(scrollableParentRect.top, container.getBoundingClientRect().top);

      // When scrollableParent is document.documentElement, its bottom can exceed viewport height
      // We need to consider both the viewport height and how much of the navigation is visible
      const viewportConstrainedBottom = Math.min(scrollableParentRect.bottom, window.innerHeight);
      const availableBottomSpace = Math.max(0, viewportConstrainedBottom - navigationRect.bottom);
      const maxHeight = viewportConstrainedBottom - startPosition - availableBottomSpace;

      container.style.maxHeight = `${maxHeight}px`;
    }
  }

  protected override updated(changedProperties: PropertyValues<this>): void {
    if (changedProperties.has('categories') || changedProperties.has('searchTerm') || changedProperties.has('mode')) {
      this.scheduleActiveCategoryUpdate();
    }

    this.adjustNavigationSize();

    if (changedProperties.has('activeCategory')) {
      const container = this.querySelector('.settings-navigation-inner');
      const activeElement = this.querySelector<HTMLElement>('.settings-navigation-item.active');
      if (container && activeElement) {
        const currentScrollPosition = container.scrollTop;
        const containerHeight = container.getBoundingClientRect().height;
        const nodeHeight = activeElement.getBoundingClientRect().height;
        const nodeFitsTop = activeElement.offsetTop >= currentScrollPosition;
        const nodeFitsBottom = activeElement.offsetTop + nodeHeight <= currentScrollPosition + containerHeight;
        if (!nodeFitsTop) {
          this.querySelector('.settings-navigation-inner')!.scrollTo({ top: Math.max(0, activeElement.offsetTop - nodeHeight), behavior: 'auto' });
        } else if (!nodeFitsBottom) {
          this.querySelector('.settings-navigation-inner')!.scrollTo({ top: Math.max(0, activeElement.offsetTop + nodeHeight), behavior: 'auto' });
        }
      }
    }
  }

  protected renderCategoryTree(categories: FilteredCategory[], level: number): TemplateResult {
    return html`
      <ul data-level=${level}>
        ${categories.map(category => html`
          <li ?hidden=${category.__hidden}>
            <button
              type="button"
              @click=${(event: PointerEvent) => { event.preventDefault(); this.selectCategory(category);}}
              class="settings-navigation-item ${this.activeCategory === category.key ? 'active' : ''}"
            >
                <span class="settings-navigation-item-icon">
                  <typo3-backend-icon identifier=${category.icon ? category.icon : 'actions-chevron-end'} size="small"></typo3-backend-icon>
                </span>
              <span class="settings-navigation-item-label">${category.label}</span>
            </button>
            ${category.categories.length === 0 ? nothing : html`
              ${this.renderCategoryTree(category.categories, level + 1)}
            `}
          </li>
        `)}
      </ul>
    `;
  }

  protected renderSettings(categories: FilteredCategory[], level: number): TemplateResult[] {
    return categories.map(category => html`
      <div class="settings-category-list" data-key=${category.key}>
        <div class="settings-category" data-key=${category.key} ?hidden=${category.__hidden}>
          ${this.renderHeadline(Math.min(level + 1, 6), `category-headline-${category.key}`, category.icon, html`${category.label}`)}
          <div class="settings-category-description">
            ${category.description ? markdown(category.description, 'minimal') : nothing}
          </div>
        </div>
        ${category.settings.map((setting): TemplateResult => html`
          <typo3-backend-editable-setting
              ?hidden=${setting.__hidden}
              .setting=${setting}
              .dumpuri=${this.dumpUrl}
              .mode=${this.mode}
          ></typo3-backend-editable-setting>
        `)}
      </div>
      ${category.categories.length === 0 ? nothing : html`
        ${this.renderSettings(category.categories, level + 1)}
      `}
    `);
  }

  protected renderHeadline(level: number, id: string, icon: string, content: TemplateResult): TemplateResult {
    switch (level) {
      case 1:
        return html`<h1 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h1>`;
      case 2:
        return html`<h2 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h2>`;
      case 3:
        return html`<h3 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h3>`;
      case 4:
        return html`<h4 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h4>`;
      case 5:
        return html`<h5 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h5>`;
      case 6:
        return html`<h6 class="settings-category-headline" id=${id}>${icon ? html`<typo3-backend-icon identifier=${icon}></typo3-backend-icon>` : nothing}${content}</h6>`;
      default:
        throw new Error(`Invalid header level: ${level}`);
    }
  }

  protected selectCategory(category: FilteredCategory): void {
    const target = this.querySelector<HTMLElement>(`#${CSS.escape(`category-headline-${category.key}`)}`);
    if (target === null) {
      return;
    }
    const scrollableParent = DomHelper.scrollableParent(this);
    scrollableParent.scrollTo({
      top: scrollableParent.scrollTop + target.getBoundingClientRect().top - this.getOffsetLine(),
      behavior: 'smooth',
    });
    this.activeCategory = category.key;
    this.pinSelectionUntilScrollEnd();
  }

  protected async onSubmit(e: SubmitEvent): Promise<void> {
    const form = e.target as HTMLFormElement;
    const formData = new FormData(form);
    const normalizedData = {
      settings: {},
    } as SettingsEditorNormalizedFormData;
    formData.forEach((value, key) => {
      const match = key.match(/^settings\[(.+?)\]$/);
      if (match) {
        normalizedData.settings[match[1]] = typeof value === 'string' ? value : value.name;
      } else {
        normalizedData[key] = typeof value === 'string' ? value : value.name;
      }
    });
    this.dispatchEvent(new SettingsEditorSubmitEvent(e, normalizedData));
    if (e.defaultPrevented) {
      return;
    }

    if ((e.submitter as HTMLButtonElement|null)?.value === 'export') {
      e.preventDefault();
      const formData = new FormData(form);
      const response = await new AjaxRequest(this.dumpUrl).post(formData);

      const result = await response.resolve();
      if (typeof result.yaml === 'string') {
        copyToClipboard(result.yaml);
      } else {
        console.warn('Value can not be copied to clipboard.', typeof result.yaml);
        Notification.error(copyToClipboardLabels.get('copyToClipboard.error'));
      }
    }
  }

  protected async onSearch(e: Event): Promise<void> {
    e.preventDefault();
    this.searchTerm = (e.currentTarget as HTMLInputElement).value;
  }

  protected override render(): TemplateResult {
    const categories = this.filterCategories();
    const hasVisibleCategories = categories.filter(c => !c.__hidden).length > 0;
    return html`
      <form class="settings-container"
            id=${this.formName}
            name=${this.formName}
            action=${this.actionUrl}
            method="post"
            @submit=${(e: SubmitEvent) => this.onSubmit(e)}
      >
        ${Object.entries(this.customFormData).map(([name, value]) => html`
          <input type="hidden" name=${name} value=${value}>
        `)}

        <div class="settings">

          ${this.mode !== SettingsMode.minimal ? html`
            <div class="settings-search">
              <label for="settings-search" class="visually-hidden">
                ${labels.get('settingseditor.search.searchTermVisuallyHiddenLabel')}
              </label>
              <input
                type="search"
                autocomplete="off"
                id="settings-search"
                class="form-control"
                placeholder=${labels.get('settingseditor.search.searchTermPlaceholder')}
                .value=${live(this.searchTerm)}
                @change=${(e: Event) => this.onSearch(e)}
                @input=${(e: Event) => this.onSearch(e)}>
            </div>
            ` : nothing }

          ${this.mode !== SettingsMode.minimal ? html`
            <div class="settings-navigation" ?hidden=${!hasVisibleCategories}>
              <div
                class="settings-navigation-inner"
                @transitionend="${() => this.adjustNavigationSize()}"
              >
                ${this.renderCategoryTree(categories ?? [], 1)}
              </div>
            </div>
            ` : nothing }

          <div class="settings-body" ?hidden=${!hasVisibleCategories}>
            <div class="settings-body-inner">
              ${this.renderSettings(categories ?? [], 1)}
            </div>
          </div>
        </div>

        ${hasVisibleCategories ? nothing : html`
          <div class="callout callout-info mt-3">
            <div class="callout-icon">
              <span class="icon-emphasized">
                <typo3-backend-icon identifier="actions-info" size="small"></typo3-backend-icon>
              </span>
            </div>
            <div class="callout-content">
              <div class="callout-title">${labels.get('settingseditor.search.noResultsTitle')}</div>
              <div class="callout-body">
                <p>${labels.get('settingseditor.search.noResultsMessage')}</p>
                <button
                    type="button"
                    class="btn btn-default"
                    @click=${() => this.searchTerm = ''}
                  >${labels.get('settingseditor.search.noResultsResetButtonLabel')}</button>
              </div>
            </div>
          </div>
        `}
      </form>
    `;
  }

  protected filterCategories(categories: Category[] | null = null): FilteredCategory[] {
    categories ??= this.categories;
    return categories.map(category => {
      const settings = this.filterSettings(category.settings);
      const subcategories = this.filterCategories(category.categories);
      const hasVisibleSettings = settings.filter(setting => !setting.__hidden).length > 0;
      const hasVisibleSubcategories = subcategories.filter(c => !c.__hidden).length > 0;
      return {
        ...category,
        settings,
        categories: subcategories,
        __hidden: !hasVisibleSettings && !hasVisibleSubcategories
      };
    });
  }

  protected filterSettings(settings: EditableSetting[]): FilteredEditableSetting[] {
    return settings.map((setting) => {
      return {
        ...setting,
        __hidden: !(
          this.matchesSearchTerm(setting.definition.key) ||
          this.matchesSearchTerm(setting.definition.label) ||
          this.matchesSearchTerm(setting.definition.description ?? '') ||
          this.valueMatchesSearchTerm(setting.value) ||
          setting.definition.tags.filter(tag => this.matchesSearchTerm(tag)).length > 0
        )
      };
    });
  }

  protected matchesSearchTerm(input: string): boolean {
    if (this.searchTerm === '') {
      return true;
    }
    return this.matchesSubstring(input, this.searchTerm);
  }

  protected valueMatchesSearchTerm(value: ValueType): boolean {
    if (typeof value === 'string') {
      return this.matchesSearchTerm(value);
    }
    if (Array.isArray(value)) {
      return value.filter(v => typeof v === 'string' && this.matchesSearchTerm(v)).length > 0;
    }
    return false;
  }

  protected matchesSubstring(input: string, searchString: string): boolean {
    return input.toLowerCase().includes(searchString.toLowerCase());
  }

  /**
   * Viewport position below the stuck search bar: `selectCategory()` scrolls a headline
   * to it, and the active category is the last one whose headline passed it.
   * The sticky offset of the search bar covers the module doc header or modal padding.
   */
  private getOffsetLine(): number {
    const searchElement = this.renderRoot.querySelector<HTMLElement>('.settings-search');
    const bodyElement = this.renderRoot.querySelector<HTMLElement>('.settings-body-inner');
    const scrollableParent = DomHelper.scrollableParent(this);
    const rootTop = scrollableParent === document.documentElement ? 0 : scrollableParent.getBoundingClientRect().top;
    const searchOffset = searchElement === null ? 0 : (parseFloat(window.getComputedStyle(searchElement).top) || 0) + searchElement.offsetHeight;
    const bodyOffset = bodyElement === null ? 0 : parseInt(window.getComputedStyle(bodyElement).paddingTop, 10);
    return rootTop + searchOffset + bodyOffset;
  }

  /**
   * Category elements are rendered in pre-order of the category tree, so their positions
   * ascend and the last one that passed the offset line is the most specific category being
   * read. Its headline may have left the viewport long ago, as its settings can fill the
   * whole screen, so visibility is no criterion. Before any category passed the line, the
   * first one is active.
   */
  private determineActiveCategory(): string {
    const offsetLine = Math.ceil(this.getOffsetLine());
    let active = '';
    for (const element of this.querySelectorAll<HTMLElement>('.settings-category:not([hidden])')) {
      if (active !== '' && Math.floor(element.getBoundingClientRect().top) > offsetLine) {
        break;
      }
      active = element.dataset.key ?? '';
    }
    return active;
  }

  private scheduleActiveCategoryUpdate(): void {
    if (this.activeCategoryFrame !== null || this.mode === SettingsMode.minimal) {
      return;
    }
    this.activeCategoryFrame = window.requestAnimationFrame((): void => {
      this.activeCategoryFrame = null;
      if (this.pinnedSelection === null) {
        this.activeCategory = this.determineActiveCategory() || this.activeCategory;
      }
    });
  }

  /**
   * Keeps the category picked in the navigation active until its smooth scrolling ended,
   * so the positions passed on the way do not overrule it. `scrollend` does not fire when
   * there was nothing to scroll, hence the timeout.
   */
  private pinSelectionUntilScrollEnd(): void {
    this.pinnedSelection?.abort();
    const pin = new AbortController();
    const signal = AbortSignal.any([pin.signal, AbortSignal.timeout(1000)]);
    signal.addEventListener('abort', (): void => {
      if (this.pinnedSelection === pin) {
        this.pinnedSelection = null;
      }
    }, { once: true });
    DomHelper.scrollEventTarget(this).addEventListener('scrollend', (): void => pin.abort(), { once: true, signal });
    this.pinnedSelection = pin;
  }
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-backend-settings-editor': SettingsEditorElement;
  }
  interface HTMLElementEventMap {
    [SettingsEditorSubmitEvent.eventName]: SettingsEditorSubmitEvent;
  }
}
