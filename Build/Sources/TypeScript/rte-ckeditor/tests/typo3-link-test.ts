import { Typo3LinkPreviewButtonView } from '@typo3/rte-ckeditor/plugin/typo3-link.js';
import { ButtonView, ToolbarView } from '@ckeditor/ckeditor5-ui';
import { Locale } from '@ckeditor/ckeditor5-utils';
import { expect } from '@open-wc/testing';
import type { } from 'mocha';

describe('@typo3/rte-ckeditor/plugin/typo3-link', () => {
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
