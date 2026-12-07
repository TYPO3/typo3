import { CKEditor5Element } from '@typo3/rte-ckeditor/ckeditor5.js';
import { Essentials } from '@ckeditor/ckeditor5-essentials';
import { Paragraph } from '@ckeditor/ckeditor5-paragraph';
import { List } from '@ckeditor/ckeditor5-list';
import { expect, waitUntil } from '@open-wc/testing';
import { spy, stub, type SinonStub } from 'sinon';
import { ClassicEditor } from '@ckeditor/ckeditor5-editor-classic';
import type { ModelElement } from '@ckeditor/ckeditor5-engine';
import type { } from 'mocha';

describe('@typo3/rte-ckeditor/ckeditor5-test', () => {
  let container: HTMLElement;
  let resolvePluginsStub: SinonStub;

  beforeEach(() => {
    // Plugins are imported statically, dynamic imports bypass the import map handling of the test server
    resolvePluginsStub = stub(CKEditor5Element.prototype as unknown as { resolvePlugins: () => Promise<unknown[]> }, 'resolvePlugins')
      .resolves([Essentials, Paragraph]);
    container = document.createElement('div');
    document.body.append(container);
  });

  afterEach(async () => {
    const editor = findEditor();
    if (editor) {
      await editor.destroy();
    }
    container.remove();
    resolvePluginsStub.restore();
    delete (document as unknown as Record<string, unknown>).readyState;
  });

  const findEditor = (): ClassicEditor | null => {
    const editable = container.querySelector<HTMLElement & { ckeditorInstance?: ClassicEditor }>('.ck-editor__editable');
    return editable?.ckeditorInstance ?? null;
  };

  it('reads the textarea value only after the document has been parsed', async () => {
    Object.defineProperty(document, 'readyState', { configurable: true, get: () => 'loading' });

    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>first part');
    element.append(textarea);
    container.append(element);

    // Simulate a stalled response: the rest of the textarea content arrives later
    await waitUntil(() => findEditor() !== null, '', { timeout: 2000 }).catch((): void => undefined);
    textarea.append(' and second part</p>');

    delete (document as unknown as Record<string, unknown>).readyState;
    document.dispatchEvent(new Event('DOMContentLoaded'));

    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    expect(findEditor()!.getData()).to.equal('<p>first part and second part</p>');
  });

  it('keeps its editor and its contents styles when the form moves it', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>kept</p>');
    element.append(textarea);
    container.append(element);
    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    const editor = findEditor();
    const target = document.createElement('div');
    container.append(target);
    const styleSheets = [...document.adoptedStyleSheets];

    (target as unknown as { moveBefore: (node: Node, child: Node | null) => void }).moveBefore(element, null);
    await new Promise((resolve) => setTimeout(resolve));

    expect(findEditor()).to.equal(editor);
    expect(editor!.state).to.equal('ready');
    expect(editor!.getData()).to.equal('<p>kept</p>');
    expect(document.adoptedStyleSheets).to.deep.equal(styleSheets);
  });

  it('is neither disconnected nor connected again when the form moves it with moveBefore', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    element.append(textarea);
    container.append(element);
    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    const lifecycle: string[] = [];
    element.addController({
      hostConnected: (): void => { lifecycle.push('connected'); },
      hostDisconnected: (): void => { lifecycle.push('disconnected'); },
    });
    lifecycle.length = 0;
    const target = document.createElement('div');
    container.append(target);

    (target as unknown as { moveBefore: (node: Node, child: Node | null) => void }).moveBefore(element, null);

    expect(lifecycle).to.deep.equal([]);
  });

  describe('with contents styles', () => {
    let fetchStub: SinonStub;

    beforeEach(() => {
      fetchStub = stub(window, 'fetch').callsFake(async () => new Response('p { color: red; }', { headers: { 'Content-Type': 'text/css' } }));
    });

    afterEach(() => {
      fetchStub.restore();
    });

    const createWithContentsCss = (): HTMLElement & { options: object } => {
      const element = document.createElement('typo3-rte-ckeditor-ckeditor5') as HTMLElement & { options: object };
      element.id = 'rte-with-styles';
      element.options = { contentsCss: ['/contents.css'], toolbar: { items: [] } };
      const textarea = document.createElement('textarea');
      textarea.slot = 'textarea';
      textarea.append('<p>styled</p>');
      element.append(textarea);
      return element;
    };

    const startWithContentsCss = async (): Promise<HTMLElement & { options: object }> => {
      const styleSheetCount = document.adoptedStyleSheets.length;
      const element = createWithContentsCss();
      container.append(element);
      await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
      await waitUntil(() => document.adoptedStyleSheets.length > styleSheetCount, 'The contents styles were not adopted');
      return element;
    };

    const respondLater = (): Array<() => void> => {
      const responses: Array<() => void> = [];
      fetchStub.callsFake(() => new Promise<Response>((resolve) => {
        responses.push(() => resolve(new Response('p { color: red; }', { headers: { 'Content-Type': 'text/css' } })));
      }));
      return responses;
    };

    it('keeps its editor and its contents styles and does not fetch them again when the form moves it traditionally (not with moveBefore)', async () => {
      const element = await startWithContentsCss();
      const editor = findEditor();
      const styleSheets = [...document.adoptedStyleSheets];
      const target = document.createElement('div');
      container.append(target);

      target.append(element);
      await new Promise((resolve) => setTimeout(resolve, 100));

      expect(findEditor()).to.equal(editor);
      expect(editor!.state).to.equal('ready');
      expect(editor!.getData()).to.equal('<p>styled</p>');
      expect(fetchStub.callCount).to.equal(1);
      expect(document.adoptedStyleSheets).to.deep.equal(styleSheets);
    });

    it('drops its contents styles when the form removes it', async () => {
      const styleSheets = [...document.adoptedStyleSheets];
      const element = await startWithContentsCss();

      element.remove();
      await new Promise((resolve) => setTimeout(resolve));

      expect(document.adoptedStyleSheets).to.deep.equal(styleSheets);
    });

    it('adopts no contents styles that arrive after the form removed it', async () => {
      const responses = respondLater();
      const styleSheets = [...document.adoptedStyleSheets];
      const element = createWithContentsCss();
      container.append(element);
      await waitUntil(() => responses.length === 1, 'The contents styles were not requested');

      element.remove();
      await new Promise((resolve) => setTimeout(resolve));
      responses[0]();
      await new Promise((resolve) => setTimeout(resolve, 100));

      expect(document.adoptedStyleSheets).to.deep.equal(styleSheets);
    });

    it('adopts its contents styles once when the form brings it back while they are still loading', async () => {
      const responses = respondLater();
      const styleSheetCount = document.adoptedStyleSheets.length;
      const element = createWithContentsCss();
      container.append(element);
      await waitUntil(() => responses.length === 1, 'The contents styles were not requested');

      element.remove();
      await new Promise((resolve) => setTimeout(resolve));
      container.append(element);
      await waitUntil(() => responses.length === 2, 'The contents styles were not requested again');
      responses.forEach((respond) => respond());
      await waitUntil(() => document.adoptedStyleSheets.length > styleSheetCount, 'The contents styles were not adopted');
      await new Promise((resolve) => setTimeout(resolve, 100));

      expect(document.adoptedStyleSheets).to.have.length(styleSheetCount + 1);
    });
  });

  it('starts an editor again, with what the old one held, when the form brings its element back after a removal', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>stored</p>');
    element.append(textarea);
    container.append(element);
    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    const editor = findEditor();
    editor!.setData('<p>typed</p>');

    element.remove();
    await waitUntil(() => editor!.state === 'destroyed', 'The editor is still running', { timeout: 10000 });
    container.append(element);

    await waitUntil(() => findEditor() !== null && findEditor() !== editor && findEditor()!.state === 'ready', 'The element got no editor again', { timeout: 10000 });
    expect(findEditor()!.getData()).to.equal('<p>typed</p>');
    expect(container.querySelectorAll('.ck-editor__editable')).to.have.length(1);
  });

  it('starts one editor only when the form brings its element back before the old editor is gone', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>stored</p>');
    element.append(textarea);
    container.append(element);
    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    const editor = findEditor();

    element.remove();
    // disconnectedCallback() destroys the editor in a microtask. The element comes back before destroy() has finished.
    await Promise.resolve();
    container.append(element);
    element.remove();
    await Promise.resolve();
    container.append(element);

    await waitUntil(() => editor!.state === 'destroyed' && findEditor() !== null && findEditor() !== editor && findEditor()!.state === 'ready', 'The element got no editor again', { timeout: 10000 });
    expect(container.querySelectorAll('.ck-editor__editable')).to.have.length(1);
    expect(findEditor()!.getData()).to.equal('<p>stored</p>');
  });

  it('starts its editor when the form brings back an element it removed while the editor was starting', async () => {
    let loadPlugins: (() => void) | null = null;
    resolvePluginsStub.callsFake(() => new Promise((resolve) => {
      loadPlugins = () => resolve([Essentials, Paragraph]);
    }));
    const create = spy(ClassicEditor, 'create');
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>stored</p>');
    element.append(textarea);
    container.append(element);
    await waitUntil(() => loadPlugins !== null, 'CKEditor has not been started', { timeout: 10000 });

    element.remove();
    loadPlugins!();
    await new Promise((resolve) => setTimeout(resolve, 100));
    const createdWhileRemoved = create.callCount;
    create.restore();
    resolvePluginsStub.resolves([Essentials, Paragraph]);
    container.append(element);
    await waitUntil(() => findEditor()?.state === 'ready', 'The element got no editor again', { timeout: 10000 });

    expect(createdWhileRemoved).to.equal(0);
    expect(findEditor()!.getData()).to.equal('<p>stored</p>');
    expect(container.querySelectorAll('.ck-editor__editable')).to.have.length(1);
  });

  it('starts one editor only when the form moves its element traditionally (not with moveBefore) while the editor is starting', async () => {
    const loadPlugins: Array<() => void> = [];
    resolvePluginsStub.callsFake(() => new Promise((resolve) => {
      loadPlugins.push(() => resolve([Essentials, Paragraph]));
    }));
    const create = spy(ClassicEditor, 'create');
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>moved</p>');
    element.append(textarea);
    container.append(element);
    await waitUntil(() => loadPlugins.length > 0, 'CKEditor has not been started', { timeout: 10000 });
    const target = document.createElement('div');
    container.append(target);

    target.append(element);
    await new Promise((resolve) => setTimeout(resolve));
    loadPlugins.forEach(load => load());
    await waitUntil(() => findEditor()?.state === 'ready', 'CKEditor has not been initialized', { timeout: 10000 });
    await new Promise((resolve) => setTimeout(resolve, 100));
    const createCount = create.callCount;
    create.restore();

    expect(createCount).to.equal(1);
    expect(container.querySelectorAll('.ck-editor__editable')).to.have.length(1);
    expect(findEditor()!.getData()).to.equal('<p>moved</p>');
  });

  it('starts its editor when the textarea is slotted in after the element was connected', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    container.append(element);
    await element.updateComplete;
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>late</p>');

    element.append(textarea);

    await waitUntil(() => findEditor()?.state === 'ready', 'CKEditor has not been initialized', { timeout: 10000 });
    expect(findEditor()!.getData()).to.equal('<p>late</p>');
  });

  it('starts one editor only when the form moves its element traditionally (not with moveBefore) right before the textarea is slotted in', async () => {
    const create = spy(ClassicEditor, 'create');
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    container.append(element);
    await element.updateComplete;
    const target = document.createElement('div');
    container.append(target);
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>late</p>');

    target.append(element);
    element.append(textarea);
    await waitUntil(() => findEditor()?.state === 'ready', 'CKEditor has not been initialized', { timeout: 10000 });
    await new Promise((resolve) => setTimeout(resolve, 100));
    const createCount = create.callCount;
    create.restore();

    expect(createCount).to.equal(1);
    expect(container.querySelectorAll('.ck-editor__editable')).to.have.length(1);
  });

  it('ends an editor that finishes starting after the form removed its element', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>removed</p>');
    element.append(textarea);
    const originalCreate = ClassicEditor.create.bind(ClassicEditor);
    let starting = null as Promise<ClassicEditor> | null;
    const create = stub(ClassicEditor, 'create').callsFake((...args: Parameters<typeof ClassicEditor.create>) => {
      starting = originalCreate(...args);
      element.remove();
      return starting;
    });
    container.append(element);
    await waitUntil(() => starting !== null, 'CKEditor has not been started', { timeout: 10000 });
    create.restore();

    const editor = await starting!;

    await waitUntil(() => editor.state === 'destroyed', 'The editor is still running', { timeout: 10000 });
  });

  it('initializes immediately when the document has already been parsed', async () => {
    const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
    const textarea = document.createElement('textarea');
    textarea.slot = 'textarea';
    textarea.append('<p>complete</p>');
    element.append(textarea);
    container.append(element);

    await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
    expect(findEditor()!.getData()).to.equal('<p>complete</p>');
  });

  describe('list item ids', () => {
    const createEditorWithList = async (): Promise<{ editor: ClassicEditor, textarea: HTMLTextAreaElement }> => {
      resolvePluginsStub.resolves([Essentials, Paragraph, List]);
      const element = document.createElement('typo3-rte-ckeditor-ckeditor5');
      const textarea = document.createElement('textarea');
      textarea.slot = 'textarea';
      textarea.append('<ul><li>first</li><li>second</li></ul>');
      element.append(textarea);
      container.append(element);
      await waitUntil(() => findEditor() !== null, 'CKEditor has not been initialized', { timeout: 10000 });
      return { editor: findEditor()!, textarea };
    };

    it('are not written to the textarea when the content changes', async () => {
      const { editor, textarea } = await createEditorWithList();

      editor.model.change((writer): void => {
        writer.insertText(' item', editor.model.document.getRoot()!.getChild(0) as ModelElement, 'end');
      });

      expect(textarea.value).to.equal('<ul><li>first item</li><li>second</li></ul>');
    });

    it('are not part of the editor data', async () => {
      const { editor } = await createEditorWithList();

      expect(editor.getData()).to.equal('<ul><li>first</li><li>second</li></ul>');
    });
  });
});
