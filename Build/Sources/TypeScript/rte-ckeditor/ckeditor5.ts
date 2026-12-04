import { html, LitElement, type TemplateResult } from 'lit';
import { customElement, property, queryAssignedElements } from 'lit/decorators.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import DebounceEvent from '@typo3/core/event/debounce-event';
import DocumentService from '@typo3/core/document-service';
import { prefixAndRebaseCss } from '@typo3/rte-ckeditor/css-prefixer';
import { ClassicEditor } from '@ckeditor/ckeditor5-editor-classic';
import type { Editor, EditorConfig, PluginConstructor } from '@ckeditor/ckeditor5-core';
import type { WordCount, WordCountConfig } from '@ckeditor/ckeditor5-word-count';
import type { SourceEditing } from '@ckeditor/ckeditor5-source-editing';
import type { GeneralHtmlSupportConfig } from '@ckeditor/ckeditor5-html-support';
import type { TypingConfig } from '@ckeditor/ckeditor5-typing';
import type { EventInfo } from '@ckeditor/ckeditor5-utils';
import type { DataController, DataControllerGetEvent } from '@ckeditor/ckeditor5-engine';
import type { FullscreenConfig } from '@ckeditor/ckeditor5-fullscreen';

type PluginModuleDescriptor = {
  module: string,
  exports: string[],
};

type CKEditor5Config = Omit<EditorConfig, 'toolbar'> & {
  // in TYPO3 always `items` property is used, skipping `string[]`
  toolbar?: { items: string[], shouldNotGroupWhenFull?: boolean };
  importModules?: Array<string|PluginModuleDescriptor>;
  removeImportModules?: Array<string|PluginModuleDescriptor>;
  contentsCss?: string[];
  width?: string|number;
  height?: string|number;
  readOnly?: boolean;
  debug?: boolean;
};

type Typo3Plugin = PluginConstructor<Editor> & {overrides?: PluginConstructor<Editor>[]};
type PluginModule = Record<string, Typo3Plugin>;

const defaultPlugins: PluginModuleDescriptor[] = [
  { module: '@ckeditor/ckeditor5-block-quote', exports: ['BlockQuote'] },
  { module: '@ckeditor/ckeditor5-essentials', exports: ['Essentials'] },
  { module: '@ckeditor/ckeditor5-find-and-replace', exports: ['FindAndReplace'] },
  { module: '@ckeditor/ckeditor5-heading', exports: ['Heading'] },
  { module: '@ckeditor/ckeditor5-indent', exports: ['Indent', 'IndentBlock'] },
  { module: '@ckeditor/ckeditor5-link', exports: ['Link'] },
  { module: '@ckeditor/ckeditor5-list', exports: ['List'] },
  { module: '@ckeditor/ckeditor5-paragraph', exports: ['Paragraph'] },
  { module: '@ckeditor/ckeditor5-clipboard', exports: ['PastePlainText'] },
  { module: '@ckeditor/ckeditor5-paste-from-office', exports: ['PasteFromOffice'] },
  { module: '@ckeditor/ckeditor5-remove-format', exports: ['RemoveFormat'] },
  { module: '@ckeditor/ckeditor5-table', exports: ['Table', 'TableToolbar', 'TableProperties', 'TableCellProperties', 'TableCaption'] },
  { module: '@ckeditor/ckeditor5-typing', exports: ['TextTransformation'] },
  { module: '@ckeditor/ckeditor5-source-editing', exports: ['SourceEditing'] },
  { module: '@ckeditor/ckeditor5-alignment', exports: ['Alignment'] },
  { module: '@ckeditor/ckeditor5-style', exports: ['Style'] },
  { module: '@ckeditor/ckeditor5-html-support', exports: ['GeneralHtmlSupport'] },
  { module: '@ckeditor/ckeditor5-basic-styles', exports: ['Bold', 'Italic', 'Subscript', 'Superscript', 'Strikethrough', 'Underline'] },
  { module: '@ckeditor/ckeditor5-special-characters', exports: ['SpecialCharacters', 'SpecialCharactersEssentials'] },
  { module: '@ckeditor/ckeditor5-horizontal-line', exports: ['HorizontalLine'] },
];

/**
 * Module: @typo3/rte_ckeditor/ckeditor5
 *
 * @example
 * <typo3-rte-ckeditor-ckeditor5
 *    options="[JSON]"
 * ></typo3-rte-ckeditor-ckeditor5>
 */
@customElement('typo3-rte-ckeditor-ckeditor5')
export class CKEditor5Element extends LitElement {

  @property({ type: Object }) options: CKEditor5Config = {};

  @queryAssignedElements({ slot: 'textarea' }) target!: HTMLElement[];

  private readonly styleSheets: Map<CSSStyleSheet, true> = new Map();
  private editor: ClassicEditor | null = null;
  private isEditorStarting: boolean = false;
  private editorEnded: Promise<unknown> | null = null;
  private contentsCss: Promise<void> | null = null;
  private pendingFocus: { activeElement: Element | null, select: boolean } | null = null;

  public override connectedCallback(): void {
    super.connectedCallback();
    this.contentsCss ??= this.loadContentsCss();
    // firstUpdated() starts the editor on the first connect
    if (this.hasUpdated) {
      this.startEditorIfNeeded();
    }
  }

  /**
   * moveBefore() calls disconnectedCallback() and connectedCallback() in place of this
   * callback when the element does not define it, see
   * https://html.spec.whatwg.org/multipage/custom-elements.html#enqueue-a-custom-element-callback-reaction
   */
  public connectedMoveCallback(): void {
    // Intentionally empty: a move needs no handling. Defining it only spares moveBefore() the
    // detour through disconnectedCallback() and connectedCallback(), which handle a traditional move.
  }

  public override disconnectedCallback(): void {
    super.disconnectedCallback();
    // Sorting uses a traditional move (not moveBefore()), which connects the element again at once.
    // The microtask destroys the editor and its styles only after a removal.
    queueMicrotask((): void => {
      if (!this.isConnected) {
        document.adoptedStyleSheets = document.adoptedStyleSheets.filter(styleSheet => !this.styleSheets.has(styleSheet));
        this.styleSheets.clear();
        this.contentsCss = null;
        this.destroyEditor();
      }
    });
  }

  /**
   * Focuses the editing area. While the editor is still starting, the focus follows
   * once it is ready, unless it has been moved elsewhere in the meantime.
   */
  public override focus(): void {
    this.focusEditor(false);
  }

  /**
   * Focuses the editing area and selects its content.
   */
  public select(): void {
    this.focusEditor(true);
  }

  protected override firstUpdated(): void {
    this.renderRoot.querySelector('slot[name="textarea"]')?.addEventListener('slotchange', () => this.startEditorIfNeeded());
    this.startEditorIfNeeded();
  }

  protected async initCKEditor(): Promise<void> {
    if (!(this.target[0] instanceof HTMLTextAreaElement)) {
      throw new Error('No rich-text <textarea> content target found.');
    }
    this.isEditorStarting = true;

    // The textarea content may still be streamed in while the document is being parsed
    await DocumentService.ready();

    const {
      // options handled by this wrapper
      importModules,
      removeImportModules,
      width,
      height,
      readOnly,
      debug,

      // options forwarded to CKEditor 5
      toolbar,
      placeholder,
      htmlSupport,
      wordCount,
      typo3link,
      removePlugins,
      ...otherOptions
    } = this.options;

    if ('extraPlugins' in otherOptions) {
      // Drop CKEditor 4 style extraPlugins which we do not support for CKEditor 5
      // as this string-based list of plugin names works only for bundled plugins.
      // `config.importModules` is used for CKEditor 5 instead
      delete otherOptions.extraPlugins;
    }
    if ('contentsCss' in otherOptions) {
      // Consumed in connectedCallback
      delete otherOptions.contentsCss;
    }

    let fullscreenConfiguration: FullscreenConfig = {};
    if ('fullscreen' in otherOptions) {
      fullscreenConfiguration = otherOptions.fullscreen ?? {};
      delete otherOptions.fullscreen;
    }
    // Set `.module-body` as the parent container to let users reach controls, e.g. the "Save" button
    fullscreenConfiguration.container = document.querySelector('.module-body') ?? undefined;

    const plugins = await this.resolvePlugins(defaultPlugins, importModules, removeImportModules);
    if (!this.isConnected) {
      // The element was removed while its editor was starting. connectedCallback() starts the editor when the element comes back.
      this.isEditorStarting = false;
      return;
    }

    const config: EditorConfig = {
      licenseKey: 'GPL',
      ...otherOptions,
      // link.defaultProtocol: 'https://'
      toolbar,
      plugins,
      placeholder,
      wordCount,
      typo3link: typo3link ?? undefined,
      removePlugins: removePlugins || [],
      fullscreen: fullscreenConfiguration
    };

    if (htmlSupport !== undefined) {
      config.htmlSupport = convertPseudoRegExp(htmlSupport) as GeneralHtmlSupportConfig;
    }

    if (config?.typing?.transformations !== undefined) {
      // Implement variant of CKEditor's native buildQuotesRegExp() method.
      // This allows to convert a 'pattern' sub-object into the proper object.
      config.typing.transformations = convertPseudoRegExp(config.typing.transformations) as TypingConfig['transformations'];
    }

    ClassicEditor
      .create(this.target[0], config)
      .finally((): void => {
        this.isEditorStarting = false;
      })
      .then((editor: ClassicEditor) => {
        this.editor = editor;
        if (!this.isConnected) {
          this.destroyEditor();
          return;
        }
        this.applyEditableElementStyles(editor, width, height);
        this.handleWordCountPlugin(editor, wordCount);
        this.applyReadOnly(editor, readOnly ?? false);
        this.omitListItemIds(editor);
        if (this.pendingFocus !== null) {
          const { activeElement, select } = this.pendingFocus;
          this.pendingFocus = null;
          if (document.activeElement === activeElement) {
            this.focusEditor(select);
          }
        }
        editor.model.document.on('change:data', (): void => {
          editor.updateSourceElement();
          this.target[0].dispatchEvent(new Event('change', { bubbles: true, cancelable: true }));
        });
        if (editor.plugins.has('SourceEditing')) {
          const sourceEditingPlugin: SourceEditing = editor.plugins.get('SourceEditing');
          sourceEditingPlugin.on('change:isSourceEditingMode', (eventInfo: EventInfo, eventName: string, isEnabled: boolean): void => {
            for (const [ rootName ] of editor.editing.view.domRoots) {
              // Behold, CKEditor doesn't exposes events for the edit textarea that replaces the editor UI
              // therefore we have to register an `input` event handler ourselves.
              // The neat thing: if the user switches back to wysiwyg mode, the textarea is disposed,
              // we don't have to remove the event handler by ourselves.
              if (isEnabled) {
                const sourceEditingTextarea = editor.ui.getEditableElement(`sourceEditing:${rootName}`);
                if (sourceEditingTextarea instanceof HTMLTextAreaElement) {
                  new DebounceEvent('input', (): void => {
                    // Force editor model update on input, this will dispatch `change:data`
                    sourceEditingPlugin.updateEditorData();
                  }, 100).bindTo(sourceEditingTextarea);
                } else {
                  throw new Error('Cannot find textarea related to source editing. Has CKEditor been upgraded?');
                }
              }
            }
          });
        }

        if (debug) {
          import('@ckeditor/ckeditor5-inspector').then(({ default: CKEditorInspector }) => CKEditorInspector.attach(editor, { isCollapsed: true }));
        }
      });
  }

  protected override render(): TemplateResult {
    return html`
      <slot name="textarea"></slot>
      <slot></slot>
    `;
  }

  /**
   * The only place that starts an editor: on the first update, when a textarea is slotted in
   * and when the element is connected again. It waits until destroy() of an old editor has
   * finished and starts an editor only when the element has neither a running nor a starting one.
   */
  private async startEditorIfNeeded(): Promise<void> {
    await this.editorEnded;
    // The element may have been removed again while the old editor was destroyed
    if (!this.isConnected) {
      return;
    }
    // An editor is already running or starting, for example after a traditional move (not moveBefore())
    if (this.editor !== null || this.isEditorStarting) {
      return;
    }
    if (!(this.target[0] instanceof HTMLTextAreaElement)) {
      return;
    }
    this.editorEnded = null;
    this.initCKEditor();
  }

  private focusEditor(select: boolean): void {
    const editor = this.editor;
    if (editor === null) {
      this.pendingFocus = { activeElement: document.activeElement, select };
      return;
    }
    editor.focus();
    if (select) {
      editor.model.change((writer) => writer.setSelection(editor.model.document.getRoot()!, 'in'));
    }
  }

  private destroyEditor(): void {
    this.pendingFocus = null;
    if (this.editor !== null) {
      this.editorEnded = this.editor.destroy().catch((): void => undefined);
    }
    this.editor = null;
  }

  private async resolvePlugins(
    defaultPlugins: Array<PluginModuleDescriptor>,
    importModulesOption: Array<string|PluginModuleDescriptor>|undefined,
    removeImportModulesOption: Array<string|PluginModuleDescriptor>|undefined
  ): Promise<Array<PluginConstructor<Editor>>> {
    const removeImportModules: Array<PluginModuleDescriptor> = normalizeImportModules(removeImportModulesOption || []);
    const importModules: Array<PluginModuleDescriptor> = normalizeImportModules([
      ...defaultPlugins,
      ...(importModulesOption || []),
    ]).map((moduleDescriptor) => {
      const { module } = moduleDescriptor;
      let { exports } = moduleDescriptor;
      for (const toRemove of removeImportModules) {
        if (toRemove.module === module) {
          exports = exports.filter(el => !toRemove.exports.includes(el));
        }
      }
      return { module, exports };
    });

    const pluginModules: Array<{module: PluginModule | null, exports: string[]}> = await Promise.all(
      importModules
        .map(async (moduleDescriptor): Promise<{module: PluginModule | null, exports: string[]}> => {
          try {
            return {
              module: await import(moduleDescriptor.module) as PluginModule,
              exports: moduleDescriptor.exports,
            };
          } catch (e) {
            console.error(`Failed to load CKEditor 5 module ${moduleDescriptor.module}`, e);
            return {
              module: null,
              exports: []
            };
          }
        })
    );

    const declaredPlugins: Array<Typo3Plugin> = [];
    pluginModules.forEach(({ module, exports }) => {
      if (module === null) {
        return;
      }
      for (const exportName of exports) {
        if (exportName in module) {
          declaredPlugins.push(module[exportName]);
        } else {
          console.error(`CKEditor 5 plugin export "${exportName}" not available in`, module);
        }
      }
    });

    // plugins that were overridden by other custom plugin implementations
    const overriddenPlugins = declaredPlugins
      .filter(plugin => (plugin.overrides?.length ?? 0) > 0)
      .map(plugin => plugin.overrides)
      .flat(1);

    // plugins, without those that have been overridden
    return declaredPlugins
      .filter(plugin => !overriddenPlugins.includes(plugin as PluginConstructor<Editor>));
  }

  private loadContentsCss(): Promise<void> {
    const loading: Promise<void> = this.prefixAllContentsCss().then((styleSheets): void => {
      // A removal during loading discards this request. A later connect starts a new request.
      if (this.contentsCss !== loading) {
        return;
      }
      styleSheets.forEach(styleSheet => this.styleSheets.set(styleSheet, true));
      document.adoptedStyleSheets = [...document.adoptedStyleSheets, ...styleSheets];
    });
    return loading;
  }

  private async prefixAllContentsCss(): Promise<CSSStyleSheet[]> {
    if (!Array.isArray(this.options.contentsCss)) {
      return [];
    }
    const styleSheetStates = await Promise.allSettled(
      this.options.contentsCss.map(url => this.prefixContentsCss(url, this.getAttribute('id') ?? ''))
    );
    return styleSheetStates
      .map(state => state.status === 'fulfilled' ? state.value : null)
      .filter(v => v !== null);
  }

  private async prefixContentsCss(url: string, fieldId: string): Promise<CSSStyleSheet> {
    let content: string;
    try {
      const response = await new AjaxRequest(url).get();
      content = await response.resolve();
    } catch (e) {
      console.error(`Failed to fetch CSS content for CKEditor 5 prefixing: "${url}"`, e);
      throw new Error();
    }
    // see https://ckeditor.com/docs/ckeditor5/latest/installation/advanced/content-styles.html
    const newParents = [
      // Prefix custom stylesheets with id of the container element and a required `.ck-content` selector
      `#${fieldId} .ck-content`,
    ];

    if (this.options.toolbar?.items?.includes('fullscreen')) {
      // If the "fullscreen" action is available, prefix custom stylesheets with fullscreen class and a required `.ck-content` selector
      newParents.push('.ck-fullscreen__editable .ck-content');
    }
    let prefixedCss = '';
    for (const newParent of newParents) {
      prefixedCss += prefixAndRebaseCss(content, url, newParent);
    }

    const styleSheet = new CSSStyleSheet();
    await styleSheet.replace(
      prefixedCss
    );
    return styleSheet;
  }

  private applyEditableElementStyles(editor: Editor, width: string|number|undefined, height: string|number|undefined): void {
    const view = editor.editing.view;
    const styles: Record<string, string|number|undefined> = {
      'min-height': height,
      'min-width': width,
    };
    Object.keys(styles).forEach((key) => {
      const _assignment: string|number|undefined = styles[key];
      if (!_assignment) {
        return;
      }
      // @todo `Number(assignment)` was read before being assigned, so a numeric
      //       string never reached the `px` branch. Kept as-is, changing it
      //       would alter the rendered size.
      const assignment: string = typeof _assignment === 'number' ? `${_assignment}px` : _assignment;
      view.change((writer) => {
        const root = view.document.getRoot();
        if (root !== null) {
          writer.setStyle(key, assignment, root);
        }
      });
    });
  }

  /**
   * see https://ckeditor.com/docs/ckeditor5/latest/features/word-count.html
   */
  private handleWordCountPlugin(editor: Editor, wordCount: WordCountConfig|undefined): void {
    if (editor.plugins.has('WordCount') && (wordCount?.displayWords || wordCount?.displayCharacters)) {
      const wordCountPlugin: WordCount = editor.plugins.get('WordCount');
      this.appendChild(wordCountPlugin.wordCountContainer);
    }
  }

  /**
   * see https://ckeditor.com/docs/ckeditor5/latest/features/read-only.html
   */
  private applyReadOnly(editor: Editor, readOnly: boolean): void {
    if (readOnly) {
      editor.enableReadOnlyMode('typo3-lock');
    }
  }

  /**
   * CKEditor adds `data-list-item-id` to each `<li>` for its collaboration features,
   * which are not used in TYPO3. Missing ids are regenerated when content is loaded.
   */
  private omitListItemIds(editor: Editor): void {
    editor.data.on<DataControllerGetEvent>('get', (eventInfo: EventInfo, args: Parameters<DataController['get']>): void => {
      args[0] = { ...args[0], skipListItemIds: true };
    }, { priority: 'highest' });
  }
}

type PseudoRegExp = {
  pattern: string,
  flags?: string
};

function walkObj(data: unknown, proc: (value: unknown) => unknown): unknown {
  if (data !== null && typeof data === 'object') {
    if (Array.isArray(data)) {
      return data.map((element) => proc(element) ?? walkObj(element, proc));
    }
    const newData: Record<string, unknown> = {};
    for (const [key, value] of Object.entries(data)) {
      newData[key] = proc(value) ?? walkObj(value, proc);
    }
    return newData;
  }
  return data;
}

function convertPseudoRegExp(data: unknown): unknown {
  return walkObj(data, (entry: unknown): RegExp | null => {
    if (entry !== null && typeof entry === 'object' && 'pattern' in entry && typeof entry.pattern === 'string') {
      const pseudoRegExp = entry as PseudoRegExp;
      return new RegExp(pseudoRegExp.pattern, pseudoRegExp.flags || undefined);
    }
    return null;
  });
}

function normalizeImportModules(modules: Array<string|PluginModuleDescriptor>): Array<PluginModuleDescriptor> {
  return modules.map(moduleDescriptor => {
    if (typeof moduleDescriptor === 'string') {
      return {
        module: moduleDescriptor,
        exports: [ 'default' ],
      };
    }
    return moduleDescriptor;
  });
}

declare global {
  interface HTMLElementTagNameMap {
    'typo3-rte-ckeditor-ckeditor5': CKEditor5Element;
  }
}
