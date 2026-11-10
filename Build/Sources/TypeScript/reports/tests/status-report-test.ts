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

import { StatusReport } from '@typo3/reports/status-report.js';
import { expect, waitUntil } from '@open-wc/testing';
import { stub, type SinonStub } from 'sinon';
import type { } from 'mocha';

describe('@typo3/reports/status-report', (): void => {
  let originalTypo3: typeof window.TYPO3;
  let fetchStub: SinonStub<Parameters<typeof fetch>, Promise<Response>>;
  let container: HTMLElement;
  let loadedGroups: string[];

  const jsonResponse = (data: object): Response => new Response(JSON.stringify(data), {
    status: 200,
    headers: { 'Content-Type': 'application/json' },
  });

  const createWrapper = (group: string, adminCmd: string = ''): HTMLElement => {
    const wrapper = document.createElement('div');
    wrapper.setAttribute('aria-busy', 'true');
    wrapper.dataset.statusProviderGroup = group;
    wrapper.dataset.statusProviderAdminCmd = adminCmd;
    wrapper.dataset.statusProviderError = 'Status check failed';
    wrapper.textContent = 'loading';
    container.append(wrapper);
    return wrapper;
  };

  const requestedGroup = (call: number): string | null => {
    return new URL((fetchStub.getCall(call).args[0] as Request).url).searchParams.get('group');
  };

  beforeEach((): void => {
    originalTypo3 = window.TYPO3;
    window.TYPO3 = {
      settings: { ajaxUrls: { reports_status_provider: '/reports/status/provider' } },
    } as unknown as typeof window.TYPO3;
    fetchStub = stub(window, 'fetch');
    container = document.createElement('div');
    document.body.append(container);
    loadedGroups = [];
    container.addEventListener('typo3:reports:status-provider-loaded', (event: Event): void => {
      loadedGroups.push((event as CustomEvent<{ group: string }>).detail.group);
    });
  });

  afterEach((): void => {
    fetchStub.restore();
    container.remove();
    window.TYPO3 = originalTypo3;
  });

  it('inserts the statuses of each group and dispatches an event per group', async (): Promise<void> => {
    fetchStub.callsFake(async (input: RequestInfo | URL): Promise<Response> => {
      const group = new URL((input as Request).url).searchParams.get('group');
      return jsonResponse({ html: `<p class="statusreport">${group}</p>`, javaScriptItems: [] });
    });
    const security = createWrapper('security', 'remove_ENABLE_INSTALL_TOOL');
    const system = createWrapper('system');

    await new StatusReport().load([security, system]);

    expect(security.innerHTML).to.equal('<p class="statusreport">security</p>');
    expect(system.innerHTML).to.equal('<p class="statusreport">system</p>');
    expect(security.hasAttribute('aria-busy')).to.equal(false);
    expect(system.hasAttribute('aria-busy')).to.equal(false);
    expect(loadedGroups).to.deep.equal(['security', 'system']);
    const securityUrl = new URL((fetchStub.getCall(0).args[0] as Request).url);
    expect(securityUrl.searchParams.get('adminCmd')).to.equal('remove_ENABLE_INSTALL_TOOL');
    const systemUrl = new URL((fetchStub.getCall(1).args[0] as Request).url);
    expect(systemUrl.searchParams.has('adminCmd')).to.equal(false);
  });

  it('renders an error callout for a failed request and continues with the other groups', async (): Promise<void> => {
    fetchStub.callsFake(async (input: RequestInfo | URL): Promise<Response> => {
      if (new URL((input as Request).url).searchParams.get('group') === 'failing') {
        return new Response(null, { status: 500 });
      }
      return jsonResponse({ html: '<p>ok</p>', javaScriptItems: [] });
    });
    const failing = createWrapper('failing');
    const other = createWrapper('other');

    await new StatusReport(1).load([failing, other]);

    expect(failing.querySelector('.callout-danger .callout-title')?.textContent).to.equal('Status check failed');
    expect(failing.textContent).to.not.contain('loading');
    expect(failing.hasAttribute('aria-busy')).to.equal(false);
    expect(other.innerHTML).to.equal('<p>ok</p>');
    expect(loadedGroups).to.deep.equal(['other']);
  });

  it('runs at most the configured number of requests at the same time', async (): Promise<void> => {
    const pending: Array<() => void> = [];
    fetchStub.callsFake((): Promise<Response> => new Promise((resolve): void => {
      pending.push((): void => resolve(jsonResponse({ html: '', javaScriptItems: [] })));
    }));
    const wrappers = ['a', 'b', 'c'].map((group: string): HTMLElement => createWrapper(group));

    const loading = new StatusReport(2).load(wrappers);
    await waitUntil((): boolean => fetchStub.callCount === 2);
    await new Promise((resolve): number => setTimeout(resolve, 50));
    expect(fetchStub.callCount).to.equal(2);
    expect([requestedGroup(0), requestedGroup(1)]).to.deep.equal(['a', 'b']);

    pending.shift()?.();
    await waitUntil((): boolean => fetchStub.callCount === 3);
    expect(requestedGroup(2)).to.equal('c');

    pending.forEach((resolve: () => void): void => resolve());
    await loading;
    expect(loadedGroups).to.have.members(['a', 'b', 'c']);
  });
});
