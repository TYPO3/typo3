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

import { expect, fixtureSync } from '@open-wc/testing';
import { createSandbox } from 'sinon';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Icons from '@typo3/backend/icons.js';
import type { } from 'mocha';

describe('@typo3/backend/form-engine/container/inline-control-container', (): void => {
  const sandbox = createSandbox();
  const group = 'data-1-tt_content-4-tx_child';

  before(async (): Promise<void> => {
    window.TYPO3 = {
      ...window.TYPO3,
      settings: {
        ...window.TYPO3?.settings,
        ajaxUrls: { record_inline_create: '/create', record_inline_synchronizelocalize: '/localize' },
        FormEngineInline: { config: {} },
      },
    } as unknown as typeof window.TYPO3;
    await import('@typo3/backend/form-engine/container/inline-control-container.js');
  });

  afterEach((): void => {
    sandbox.restore();
    document.querySelectorAll('typo3-notification-message').forEach((message) => message.remove());
  });

  const notificationsTitled = (title: string): number => Array.from(document.querySelectorAll<HTMLElement & { notificationTitle: string }>('typo3-notification-message'))
    .filter((message) => message.notificationTitle === title).length;

  const record = (uid: string): string => `<div class="form-irre-object" data-object-id="${group}-${uid}" data-object-uid="${uid}" data-object-parent-group="${group}" data-placeholder-record="0" data-field-name="[tx_child][${uid}]">`
    + '<div class="panel-heading"><button type="button" class="panel-button"></button>'
    + '<div class="t3js-formengine-irre-control">'
    + '<button type="button" data-action="sort" data-direction="up"><span class="t3js-icon"></span></button>'
    + '<button type="button" data-action="sort" data-direction="down"><span class="t3js-icon"></span></button>'
    + '<button type="button" class="t3js-toggle-visibility-button" data-hidden-field="hidden"><span class="t3js-icon"></span></button>'
    + '</div></div></div>';

  const render = async (): Promise<HTMLElement> => {
    const container = fixtureSync<HTMLElement>(
      `<typo3-formengine-container-inline id="${group}" data-object-group="${group}" data-form-field="data[tt_content][4][tx_child]">`
      + '<button type="button" class="t3js-create-new-button">New</button>'
      + '<select class="t3js-create-new-selector"><option value=""></option><option value="5">Five</option></select>'
      + '<select class="t3js-create-new-preset"><option value=""></option><option value="preset">Preset</option></select>'
      + '<button type="button" class="t3js-synchronizelocalize-button" data-type="localize">Localize</button>'
      + `<div id="${group}_records">${record('7')}${record('8')}</div>`
      + '<input type="hidden" class="inlineRecord" name="data[tt_content][4][tx_child]" value="7,8">'
      + '</typo3-formengine-container-inline>'
    );
    await new Promise((resolve) => setTimeout(resolve, 0));
    return container;
  };

  const unhandledRejectionsOf = async (action: () => void): Promise<unknown[]> => {
    const unhandled: unknown[] = [];
    const listener = (event: PromiseRejectionEvent): void => {
      unhandled.push(event.reason);
      event.preventDefault();
    };
    window.addEventListener('unhandledrejection', listener);
    action();
    await new Promise((resolve) => setTimeout(resolve, 100));
    window.removeEventListener('unhandledrejection', listener);
    return unhandled;
  };

  const failingRequests: Record<string, (container: HTMLElement) => void> = {
    'the button for a new record': (container) => container.querySelector<HTMLElement>('.t3js-create-new-button')!.click(),
    'the selector of an existing record': (container) => {
      const select = container.querySelector<HTMLSelectElement>('.t3js-create-new-selector')!;
      select.value = '5';
      select.dispatchEvent(new Event('change', { bubbles: true }));
    },
    'the selector of a preset': (container) => {
      const select = container.querySelector<HTMLSelectElement>('.t3js-create-new-preset')!;
      select.value = 'preset';
      select.dispatchEvent(new Event('change', { bubbles: true }));
    },
    'the button to localize': (container) => container.querySelector<HTMLElement>('.t3js-synchronizelocalize-button')!.click(),
  };

  for (const [trigger, action] of Object.entries(failingRequests)) {
    it(`reports a failed request of ${trigger} once, and leaves no rejection unhandled`, async (): Promise<void> => {
      sandbox.stub(AjaxRequest.prototype, 'post').rejects(new Error('Server error'));
      const container = await render();

      const unhandled = await unhandledRejectionsOf(() => action(container));

      expect(unhandled).to.deep.equal([]);
      expect(notificationsTitled('Error Server error')).to.equal(1);
    });

    it(`does not swallow an error that follows a successful request of ${trigger}`, async (): Promise<void> => {
      const responseWithoutCompilerInput = { hasErrors: false, messages: [], stylesheetFiles: [], inlineData: {}, data: '' };
      sandbox.stub(AjaxRequest.prototype, 'post').resolves({ resolve: async () => responseWithoutCompilerInput } as never);
      const container = await render();

      const unhandled = await unhandledRejectionsOf(() => action(container));

      expect(unhandled).to.have.lengthOf(1);
      expect(unhandled[0]).to.be.instanceOf(TypeError);
    });
  }

  it('prefixes the collapse toggle name while the record is hidden', async (): Promise<void> => {
    sandbox.stub(Icons, 'getIcon').resolves('<span class="t3js-icon"></span>');
    const container = await render();
    const recordContainer = container.querySelector<HTMLElement>('[data-object-uid="7"]')!;
    const toggle = recordContainer.querySelector<HTMLElement>('.t3js-toggle-visibility-button')!;

    expect(recordContainer.querySelector('.t3js-hidden-record-prefix')).to.equal(null);

    toggle.click();

    expect(recordContainer.classList.contains('panel-hidden')).to.equal(true);
    expect(recordContainer.querySelector('.t3js-hidden-record-prefix')?.textContent).to.equal('labels.hidden: ');

    toggle.click();

    expect(recordContainer.classList.contains('panel-hidden')).to.equal(false);
    expect(recordContainer.querySelector('.t3js-hidden-record-prefix')).to.equal(null);
  });

  it('leaves no rejection unhandled when the icon of the visibility toggle fails to load', async (): Promise<void> => {
    sandbox.stub(Icons, 'getIcon').rejects(new Error('No icon'));
    const container = await render();

    const unhandled = await unhandledRejectionsOf(() => container.querySelector<HTMLElement>('[data-object-uid="7"] .t3js-toggle-visibility-button')!.click());

    expect(unhandled).to.deep.equal([]);
    expect(container.querySelector('[data-object-uid="7"]')!.classList.contains('panel-hidden')).to.equal(true);
  });

  it('leaves no rejection unhandled when the icons of the sort buttons fail to load', async (): Promise<void> => {
    sandbox.stub(Icons, 'getIcon').rejects(new Error('No icon'));
    const container = await render();

    const unhandled = await unhandledRejectionsOf(() => container.querySelector<HTMLElement>('[data-object-uid="7"] [data-direction="down"]')!.click());

    expect(unhandled).to.deep.equal([]);
    expect(Array.from(container.querySelectorAll<HTMLElement>('[data-object-uid]'), (child) => child.dataset.objectUid)).to.deep.equal(['8', '7']);
  });
});
