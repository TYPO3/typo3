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

import loginRefresh from '@typo3/backend/login-refresh.js';
import Modal, { type ModalElement } from '@typo3/backend/modal.js';
import { topDocument } from '@typo3/core/utility/top-window.js';
import { expect, waitUntil } from '@open-wc/testing';
import { render, type TemplateResult } from 'lit';
import { createSandbox, stub, type SinonSandbox, type SinonStub, type SinonFakeTimers } from 'sinon';
import type { } from 'mocha';

describe('@typo3/backend/login-refresh', (): void => {
  let originalTypo3: typeof window.TYPO3;

  beforeEach((): void => {
    originalTypo3 = window.TYPO3;
  });

  afterEach((): void => {
    loginRefresh.stopTask();
    window.TYPO3 = originalTypo3;
  });

  describe('login form', (): void => {
    let fetchStub: SinonStub;
    let advancedStub: SinonStub;
    let modal: ModalElement | null;

    beforeEach((): void => {
      window.TYPO3 = {
        settings: { ajaxUrls: { logout: '/logout', login: '/login', login_timedout: '/login-timedout' } },
        configuration: { username: 'editor', showRefreshLoginPopup: false },
      } as unknown as typeof window.TYPO3;
      fetchStub = stub(window, 'fetch').callsFake(async (input: RequestInfo | URL): Promise<Response> => {
        const request = input instanceof Request ? input : new Request(input);
        const path = new URL(request.url).pathname;
        if (path === '/logout') {
          return new Response('{}', { headers: { 'Content-Type': 'application/json' } });
        }
        if (path === '/token') {
          return new Response(JSON.stringify({ headerName: 'X-Request-Token', requestToken: 'the-token' }), {
            headers: { 'Content-Type': 'application/json' },
          });
        }
        return new Promise<Response>((): undefined => undefined);
      });
      modal = null;
      advancedStub = stub(Modal, 'advanced').callsFake((configuration): ModalElement => {
        modal = document.createElement('typo3-backend-modal');
        const content = document.createElement('div');
        render(configuration.content as TemplateResult, content);
        modal.append(content);
        return modal;
      });
    });

    afterEach((): void => {
      modal?.dispatchEvent(new Event('typo3-modal-hidden'));
      fetchStub.restore();
      advancedStub.restore();
    });

    it('sends the login form data together with the login status', async (): Promise<void> => {
      loginRefresh.initialize({ requestTokenUrl: '/token', intervalTime: 3600 });
      loginRefresh.stopTask();

      loginRefresh.showLoginForm();
      await waitUntil((): boolean => modal?.querySelector('form') instanceof HTMLFormElement);
      const form = modal!.querySelector('form')!;
      form.querySelector<HTMLInputElement>('input[name=p_field]')!.value = 'secret';
      form.dispatchEvent(new SubmitEvent('submit', { bubbles: true, cancelable: true }));

      const loginRequest = (): Request | undefined => fetchStub.getCalls()
        .map((call): Request => call.args[0])
        .find((request: Request): boolean => new URL(request.url).pathname === '/login');
      await waitUntil((): boolean => loginRequest() !== undefined);

      const request = loginRequest()!;
      const body = await request.formData();
      expect(request.headers.get('X-Request-Token')).to.equal('the-token');
      expect(body.get('login_status')).to.equal('login');
      expect(body.get('username')).to.equal('editor');
      expect(body.get('userident')).to.equal('secret');
      expect(body.get('p_field')).to.equal('');
    });
  });

  describe('session check', (): void => {
    let sandbox: SinonSandbox;
    let clock: SinonFakeTimers;
    let fetchStub: SinonStub<Parameters<typeof fetch>, Promise<Response>>;

    const jsonResponse = (body: object): Response => new Response(
      JSON.stringify(body),
      { headers: { 'Content-Type': 'application/json' } },
    );
    const sessionResponse = (expiresIn: number): Response => jsonResponse(
      { login: { timed_out: false, will_time_out: false, locked: false, expires_in: expiresIn } },
    );
    const timedOutResponse = (): Response => jsonResponse(
      { login: { timed_out: true, will_time_out: false, locked: false } },
    );

    beforeEach((): void => {
      sandbox = createSandbox();
      clock = sandbox.useFakeTimers();
      window.TYPO3 = {
        settings: { ajaxUrls: { login_timedout: '/ajax/login/timedout', logout: '/ajax/logout' } },
        configuration: { showRefreshLoginPopup: true },
      } as unknown as typeof window.TYPO3;
      fetchStub = sandbox.stub(window, 'fetch');
    });

    afterEach((): void => {
      loginRefresh.stopTask();
      sandbox.restore();
    });

    it('checks the session again shortly before it expires', async (): Promise<void> => {
      fetchStub.onFirstCall().resolves(sessionResponse(1000));
      fetchStub.onSecondCall().resolves(sessionResponse(1000));
      loginRefresh.initialize({ intervalTime: 60 });

      await clock.tickAsync(60_000);
      expect(fetchStub.callCount).to.equal(1);

      await clock.tickAsync(879_000);
      expect(fetchStub.callCount).to.equal(1);

      await clock.tickAsync(1_000);
      expect(fetchStub.callCount).to.equal(2);
    });

    it('checks the session at once when a request was unauthorized', async (): Promise<void> => {
      fetchStub.resolves(sessionResponse(1000));
      const showLoginForm = sandbox.stub(loginRefresh, 'showLoginForm');
      loginRefresh.initialize({ intervalTime: 60 });

      topDocument.dispatchEvent(new CustomEvent('typo3:ajax-request:unauthorized'));
      await clock.tickAsync(0);

      expect(fetchStub.callCount).to.equal(1);
      expect((fetchStub.firstCall.args[0] as Request).url).to.contain('/ajax/login/timedout');
      expect(showLoginForm.callCount).to.equal(0);
    });

    it('shows the login form when the session is gone after an unauthorized request', async (): Promise<void> => {
      fetchStub.resolves(timedOutResponse());
      const showLoginForm = sandbox.stub(loginRefresh, 'showLoginForm');
      loginRefresh.initialize({ intervalTime: 60 });

      topDocument.dispatchEvent(new CustomEvent('typo3:ajax-request:unauthorized'));
      await clock.tickAsync(0);

      expect(showLoginForm.callCount).to.equal(1);
    });

    it('ignores unauthorized requests while no session check is scheduled', async (): Promise<void> => {
      fetchStub.resolves(timedOutResponse());
      const showLoginForm = sandbox.stub(loginRefresh, 'showLoginForm');
      loginRefresh.initialize({ intervalTime: 60 });
      loginRefresh.stopTask();

      topDocument.dispatchEvent(new CustomEvent('typo3:ajax-request:unauthorized'));
      await clock.tickAsync(0);

      expect(fetchStub.callCount).to.equal(0);
      expect(showLoginForm.callCount).to.equal(0);
    });

    it('logs out only once while the login form is being prepared', async (): Promise<void> => {
      let finishLogout: (response: Response) => void = (): void => undefined;
      fetchStub.returns(new Promise((resolve): void => { finishLogout = resolve; }));
      const showLoginPopup = sandbox.stub(loginRefresh, 'showLoginPopup');

      loginRefresh.showLoginForm();
      loginRefresh.showLoginForm();
      loginRefresh.showLoginForm();
      expect(fetchStub.callCount).to.equal(1);

      finishLogout(jsonResponse({ logout: { success: true } }));
      await clock.tickAsync(0);
      expect(showLoginPopup.callCount).to.equal(1);
    });

    it('keeps checking the session when the logout before the login form fails', async (): Promise<void> => {
      fetchStub.onFirstCall().resolves(timedOutResponse());
      fetchStub.onSecondCall().rejects(new Error('network down'));
      fetchStub.onThirdCall().resolves(sessionResponse(1000));
      sandbox.stub(loginRefresh, 'showBackendLockedModal');
      loginRefresh.initialize({ intervalTime: 60 });

      await clock.tickAsync(60_000);
      expect(fetchStub.callCount).to.equal(2);

      await clock.tickAsync(60_000);
      expect(fetchStub.callCount).to.equal(3);
    });
  });
});
