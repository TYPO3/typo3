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

import Router from '@typo3/install/router.js';
import { expect, waitUntil } from '@open-wc/testing';
import { stub, type SinonStub } from 'sinon';
import type { } from 'mocha';

describe('@typo3/install/router', (): void => {
  let fetchStub: SinonStub<Parameters<typeof fetch>, Promise<Response>>;
  let rootContainer: HTMLElement;
  let originalTypo3: typeof window.TYPO3;

  beforeEach((): void => {
    originalTypo3 = window.TYPO3;
    window.TYPO3 = {} as typeof window.TYPO3;
    fetchStub = stub(window, 'fetch');
    rootContainer = document.createElement('div');
    rootContainer.classList.add('t3js-body');
    rootContainer.dataset.context = 'backend';
    rootContainer.dataset.controller = 'maintenance';
    rootContainer.innerHTML = '<div id="t3js-ui-block-detail"></div><div class="t3js-module-body-container"></div>';
    document.body.append(rootContainer);
  });

  afterEach((): void => {
    rootContainer.remove();
    fetchStub.restore();
    window.TYPO3 = originalTypo3;
  });

  it('stops the silent configuration update on a response that is not JSON', async (): Promise<void> => {
    fetchStub.callsFake(async (): Promise<Response> => new Response(
      '<html><body><a href="http://example.org/" id="referrer-refresh">&nbsp;</a></body></html>',
      { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    ));

    Router.initialize();

    await waitUntil(
      (): boolean => rootContainer.querySelector('typo3-install-infobox') !== null,
      'no error is shown',
      { timeout: 1000 }
    );
    expect(fetchStub.callCount).to.equal(1);
  });

  it('stops the silent template file update on a response that is not JSON', async (): Promise<void> => {
    fetchStub.onFirstCall().callsFake(async (): Promise<Response> => new Response(
      JSON.stringify({ success: true }),
      { status: 200, headers: { 'Content-Type': 'application/json' } }
    ));
    fetchStub.onSecondCall().callsFake(async (): Promise<Response> => new Response(
      '<html><body><a href="http://example.org/" id="referrer-refresh">&nbsp;</a></body></html>',
      { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    ));

    Router.initialize();

    await waitUntil(
      (): boolean => rootContainer.querySelector('typo3-install-infobox') !== null,
      'no error is shown',
      { timeout: 1000 }
    );
    expect(fetchStub.callCount).to.equal(2);
  });
});
