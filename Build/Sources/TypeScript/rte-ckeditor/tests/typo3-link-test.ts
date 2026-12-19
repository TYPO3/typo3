import { getLinkContextPageId, Typo3LinkPreviewButtonView, type Typo3LinkConfig } from '@typo3/rte-ckeditor/plugin/typo3-link.js';
import { ButtonView, ToolbarView } from '@ckeditor/ckeditor5-ui';
import { Locale } from '@ckeditor/ckeditor5-utils';
import { expect } from '@open-wc/testing';
import type { Editor } from '@ckeditor/ckeditor5-core';
import type { } from 'mocha';

function editorWithLinkConfig(linkConfig: Typo3LinkConfig | undefined): Editor {
  return {
    config: {
      get: (name: string) => name === 'typo3link' ? linkConfig : undefined,
    },
  } as unknown as Editor;
}

describe('@typo3/rte-ckeditor/plugin/typo3-link', () => {
  describe('getLinkContextPageId', () => {
    it('reads the page id of the edited record', () => {
      const editor = editorWithLinkConfig({ routeUrl: '/typo3/rte/wizard/browselinks', pageId: 42 });
      expect(getLinkContextPageId(editor)).to.equal(42);
    });
    it('falls back to the root page without page id', () => {
      expect(getLinkContextPageId(editorWithLinkConfig({ routeUrl: '/typo3/rte/wizard/browselinks' }))).to.equal(0);
      expect(getLinkContextPageId(editorWithLinkConfig({ routeUrl: '/typo3/rte/wizard/browselinks', pageId: -1 }))).to.equal(0);
      expect(getLinkContextPageId(editorWithLinkConfig(undefined))).to.equal(0);
    });
  });

  describe('Typo3LinkPreviewButtonView', () => {
    it('is not a focusable item of the toolbar', () => {
      const locale = new Locale();
      const preview = new Typo3LinkPreviewButtonView(locale);
      const editButton = new ButtonView(locale);
      const toolbar = new ToolbarView(locale);
      toolbar.items.addMany([preview, editButton]);
      toolbar.render();
      document.body.append(toolbar.element!);

      expect(toolbar.focusables.length).to.equal(1);
      expect(toolbar.focusables.first).to.equal(editButton);
      toolbar.element!.remove();
      toolbar.destroy();
    });
  });
});
