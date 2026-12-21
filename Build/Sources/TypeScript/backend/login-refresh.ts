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

import { html, LitElement, type TemplateResult } from 'lit';
import { customElement, state } from 'lit/decorators.js';
import Modal, { type ModalElement, Styles, Sizes } from '@typo3/backend/modal';
import { SeverityEnum } from './enum/severity';
import AjaxRequest from '@typo3/core/ajax/ajax-request';
import { AjaxResponse } from '@typo3/core/ajax/ajax-response';
import Notification from '@typo3/backend/notification';
import '@typo3/backend/element/progress-bar-element';
import coreLabels from '~labels/core.core';
import { openerTopWindow, topDocument, topWindow } from '@typo3/core/utility/top-window';

enum MarkupIdentifiers {
  loginrefresh = 't3js-modal-loginrefresh',
  lockedModal = 't3js-modal-backendlocked',
  loginFormModal = 't3js-modal-backendloginform',
}

enum UnavailableReason {
  locked = 'locked',
  accessDenied = 'accessDenied',
  unreachable = 'unreachable',
}

interface LoginRefreshOptions {
  intervalTime?: number;
  requestTokenUrl?: string;
  loginFramesetUrl?: string;
  logoutUrl?: string;
}

interface RequestTokenResponseData {
  headerName?: string;
  requestToken?: string;
}

/**
 * Module: @typo3/backend/login-refresh
 * @exports @typo3/backend/login-refresh
 */
class LoginRefresh {
  private intervalTime: number = 60;
  private readonly recoveryIntervalTime: number = 60;
  private timeoutId: number | null = null;
  private timeoutModal: ModalElement | null = null;
  private backendUnavailableModal: ModalElement | null = null;
  private loginForm: ModalElement | null = null;
  private loginFormPending: boolean = false;
  private requestTokenUrl: string = '';
  private loginFramesetUrl: string = '';
  private logoutUrl: string = '';

  /**
   * Initialize login refresh
   */
  public initialize(options?: LoginRefreshOptions): void {
    if (typeof options === 'object') {
      this.applyOptions(options);
    }
    topDocument.addEventListener('typo3:ajax-request:unauthorized', this.handleUnauthorizedRequest);
    this.startTask();
  }

  public startTask(delaySeconds: number = this.intervalTime): void {
    if (this.timeoutId !== null) {
      return;
    }
    this.timeoutId = window.setTimeout(this.checkActiveSession, delaySeconds * 1000);
  }

  public stopTask(): void {
    clearTimeout(this.timeoutId!);
    this.timeoutId = null;
  }

  /**
   * Set interval time
   *
   * @param {number} intervalTime
   */
  public setIntervalTime(intervalTime: number): void {
    // To avoid the integer overflow in setTimeout, we limit the interval time to be one request per day
    this.intervalTime = Math.min(intervalTime, 86400);
  }

  /**
   * Set the logout URL
   *
   * @param {string} logoutUrl
   */
  public setLogoutUrl(logoutUrl: string): void {
    this.logoutUrl = logoutUrl;
  }

  /**
   * Set login frameset url
   */
  public setLoginFramesetUrl(loginFramesetUrl: string): void {
    this.loginFramesetUrl = loginFramesetUrl;
  }

  /**
   * Shows the timeout dialog. If the backend is not focused, a Web Notification
   * is displayed, too.
   */
  public showTimeoutModal(): void {
    this.timeoutModal = this.createTimeoutModal();
    this.timeoutModal.addEventListener('typo3-modal-hidden', () => this.timeoutModal = null);
    this.timeoutModal.addEventListener('show-login-form', () => {
      this.timeoutModal!.hideModal();
      this.showLoginForm();
    });
  }

  /**
   * Hides the timeout dialog. If a Web Notification is displayed, close it too.
   */
  public hideTimeoutModal(): void {
    this.timeoutModal?.hideModal();
  }

  /**
   * Shows the "backend locked" dialog.
   */
  public showBackendLockedModal(): void {
    this.showBackendUnavailableModal(UnavailableReason.locked);
  }

  /**
   * Hides the "backend locked" dialog, regardless of the reason it is shown for.
   */
  public hideBackendLockedModal(): void {
    this.backendUnavailableModal?.hideModal();
  }

  /**
   * Shows the login form.
   */
  public async showLoginForm(): Promise<void> {
    if (this.loginForm || this.loginFormPending) {
      return;
    }
    this.loginFormPending = true;
    try {
      // log off for sure
      await new AjaxRequest(TYPO3.settings.ajaxUrls.logout).post({});
      if (TYPO3.configuration.showRefreshLoginPopup) {
        this.showLoginPopup();
        return;
      }
      this.loginForm = this.createLoginFormModal();
      this.loginForm.addEventListener('typo3-modal-hidden', () => this.loginForm = null);
    } finally {
      this.loginFormPending = false;
    }
  }

  /**
   * Opens the login form in a new window.
   */
  public showLoginPopup(): void {
    const vHWin = window.open(
      this.loginFramesetUrl,
      'relogin_' + Math.random().toString(16).slice(2),
      'height=450,width=700,status=0,menubar=0,location=1',
    );
    if (vHWin) {
      vHWin.focus();
    }
  }

  /**
   * Hides the login form.
   */
  public hideLoginForm(): void {
    this.loginForm?.hideModal();
  }

  /**
   * Shows why the backend is unavailable. An open dialog is updated if the reason changed.
   */
  protected showBackendUnavailableModal(reason: UnavailableReason): void {
    const { title, message } = this.getUnavailableTexts(reason);
    if (this.backendUnavailableModal) {
      this.backendUnavailableModal.modalTitle = title;
      this.backendUnavailableModal.setContent(html`<p>${message}</p>`);
      return;
    }
    this.backendUnavailableModal = this.createBackendUnavailableModal(title, message);
    this.backendUnavailableModal.addEventListener('typo3-modal-hidden', () => this.backendUnavailableModal = null);
  }

  /**
   * Generates the modal displayed if the backend is unavailable.
   */
  protected createBackendUnavailableModal(title: string, message: string): ModalElement {
    return Modal.advanced({
      additionalCssClasses: [ MarkupIdentifiers.lockedModal ],
      title,
      severity: SeverityEnum.notice,
      style: Styles.light,
      size: Sizes.small,
      staticBackdrop: true,
      hideCloseButton: true,
      content: html`<p>${message}</p>`
    });
  }

  /**
   * Generates the modal displayed on near session time outs
   */
  protected createTimeoutModal(): ModalElement {
    const modal = Modal.advanced({
      additionalCssClasses: [ MarkupIdentifiers.loginrefresh ],
      title: coreLabels.get('mess.login_about_to_expire_title'),
      severity: SeverityEnum.notice,
      style: Styles.light,
      size: Sizes.small,
      staticBackdrop: true,
      hideCloseButton: true,
      buttons: [
        {
          text: coreLabels.get('mess.refresh_login_logout_button'),
          active: false,
          btnClass: 'btn-default',
          name: 'logout',
          trigger: () => topWindow.location.href = this.logoutUrl
        },
        {
          text: coreLabels.get('mess.refresh_login_refresh_button'),
          active: true,
          btnClass: 'btn-primary',
          name: 'refreshSession',
          trigger: async (e: Event, modal: ModalElement) => {
            const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.login_refresh).get();
            const data = await response.resolve();
            modal.hideModal();
            if (!data.refresh.success) {
              modal.dispatchEvent(new Event('show-login-form'));
            }
          }
        }
      ],
      content: html`
        <p>${coreLabels.get('mess.login_about_to_expire')}</p>
        <typo3-login-refresh-progress-bar
          @progress-bar-overdue=${() => modal.dispatchEvent(new Event('show-login-form'))}
          ></typo3-login-refresh-progress-bar>
      `
    });

    modal.addEventListener('typo3-modal-hidden', (): void => {
      this.startTask();
    });

    modal.addEventListener('typo3-modal-shown', (): void => {
      this.stopTask();
    });

    return modal;
  }

  /**
   * Generates the login form displayed if the session has timed out.
   */
  protected createLoginFormModal(): ModalElement {
    const refresh_login_title = coreLabels.get('mess.refresh_login_title', [TYPO3.configuration.username]);
    const modal = Modal.advanced({
      additionalCssClasses: [ MarkupIdentifiers.loginFormModal ],
      title: refresh_login_title,
      severity: SeverityEnum.notice,
      style: Styles.light,
      size: Sizes.small,
      staticBackdrop: true,
      hideCloseButton: true,
      buttons: [
        {
          text: coreLabels.get('mess.refresh_exit_button'),
          active: false,
          btnClass: 'btn-default',
          name: 'logout',
          trigger: () => topWindow.location.href = this.logoutUrl
        },
        {
          text: coreLabels.get('mess.refresh_login_button'),
          active: false,
          btnClass: 'btn-primary',
          name: 'refreshSession',
          form: 'beLoginRefresh',
        }
      ],
      content: html`
        <p>${coreLabels.get('mess.login_expired')}</p>
        <form
            id="beLoginRefresh"
            method="POST"
            action=${TYPO3.settings.ajaxUrls.login}
            @submit=${(e: SubmitEvent) => this.submitForm(e, e.currentTarget as HTMLFormElement)}>
          <div>
            <input
                type="text"
                name="username"
                class="d-none"
                autocomplete="username"
                .value=${TYPO3.configuration.username}>
            <input
                type="hidden"
                name="userident"
                id="t3-loginrefresh-userident">
          </div>
          <div class="form-group">
            <input
                type="password"
                name="p_field"
                autofocus
                class="form-control"
                autocomplete="current-password"
                placeholder=${coreLabels.get('mess.refresh_login_password')}>
          </div>
        </form>
      `
    });

    modal.addEventListener('typo3-modal-hidden', (): void => {
      this.startTask();
    });

    modal.addEventListener('typo3-modal-shown', (): void => {
      this.stopTask();
    });

    return modal;
  }

  /**
   * Creates additional data based on the security level and "submits" the form
   * via an AJAX request.
   */
  protected submitForm = async (event: SubmitEvent, form: HTMLFormElement): Promise<void> => {
    event.preventDefault();

    const tokenResponse = await new AjaxRequest(this.requestTokenUrl).post({});
    const tokenData: RequestTokenResponseData = await tokenResponse.resolve('application/json');

    if (!tokenData.headerName || !tokenData.requestToken) {
      return;
    }
    const passwordField = form.querySelector<HTMLInputElement>('input[name=p_field]')!;
    const useridentField = form.querySelector<HTMLInputElement>('input[name=userident]')!;
    const passwordFieldValue = passwordField.value;

    if (passwordFieldValue === '' && useridentField.value === '') {
      Notification.error(coreLabels.get('mess.refresh_login_failed'), coreLabels.get('mess.refresh_login_emptyPassword'));
      passwordField.focus();
      return;
    }

    if (passwordFieldValue) {
      useridentField.value = passwordFieldValue;
      passwordField.value = '';
    }

    const postData = new FormData(form);
    postData.set('login_status', 'login');
    const headers = new Headers();
    headers.set(tokenData.headerName, tokenData.requestToken);

    const response = await new AjaxRequest(form.getAttribute('action')!).post(postData, { headers });
    const data = await response.resolve();
    if (data.login.success) {
      // User is logged in
      this.hideLoginForm();
    } else {
      Notification.error(coreLabels.get('mess.refresh_login_failed'), coreLabels.get('mess.refresh_login_failed_message'));
      passwordField.focus();
    }
  };

  /**
   * Periodically called task that checks if
   *
   * - the user's backend session is about to expire
   * - the user's backend session has expired
   * - the backend got locked or is unavailable for another reason
   *
   * and opens a dialog.
   */
  protected checkActiveSession = async (): Promise<void> => {
    this.timeoutId = null;
    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.login_timedout).get({
        headers: { Accept: 'application/json' },
      });
      const data = await response.resolve();
      if (data.login.locked) {
        this.showBackendLockedModal();
        this.startTask(this.recoveryIntervalTime);
        return;
      }
      this.hideBackendLockedModal();

      if (data.login.timed_out) {
        await this.showLoginForm();
        return;
      }
      if (data.login.will_time_out) {
        this.showTimeoutModal();
        return;
      }
      this.startTask(this.secondsUntilNextCheck(data.login.expires_in));
    } catch (error: unknown) {
      const isForbidden = error instanceof AjaxResponse && error.response.status === 403;
      this.showBackendUnavailableModal(isForbidden ? UnavailableReason.accessDenied : UnavailableReason.unreachable);
      this.startTask(this.recoveryIntervalTime);
    }
  };

  private getUnavailableTexts(reason: UnavailableReason): { title: string, message: string } {
    const texts: Record<UnavailableReason, { title: string, message: string }> = {
      [UnavailableReason.locked]: {
        title: coreLabels.get('mess.please_wait'),
        message: coreLabels.get('mess.be_locked'),
      },
      [UnavailableReason.accessDenied]: {
        title: coreLabels.get('backend_unavailable.access_denied.title'),
        message: coreLabels.get('backend_unavailable.access_denied.message'),
      },
      [UnavailableReason.unreachable]: {
        title: coreLabels.get('backend_unavailable.unreachable.title'),
        message: coreLabels.get('backend_unavailable.unreachable.message'),
      },
    };
    return texts[reason];
  }

  // Check again when the server starts to report will_time_out (120s before expiry).
  // Capped at one day so setTimeout does not overflow.
  private secondsUntilNextCheck(expiresIn?: number): number {
    if (expiresIn === undefined) {
      return this.intervalTime;
    }
    return Math.min(Math.max(expiresIn - 120, 1), 86400);
  }

  // A 401 may also come from a stale request token or pending MFA setup, so let the
  // server decide. No scheduled check means a modal or popup is already handling it.
  private readonly handleUnauthorizedRequest = (): void => {
    if (this.timeoutId === null) {
      return;
    }
    this.stopTask();
    void this.checkActiveSession();
  };

  private applyOptions(options: LoginRefreshOptions): void {
    if (options.intervalTime !== undefined) {
      this.setIntervalTime(options.intervalTime);
    }
    if (options.loginFramesetUrl !== undefined) {
      this.setLoginFramesetUrl(options.loginFramesetUrl);
    }
    if (options.logoutUrl !== undefined) {
      this.setLogoutUrl(options.logoutUrl);
    }
    if (options.requestTokenUrl !== undefined) {
      this.requestTokenUrl = options.requestTokenUrl;
    }
  }
}

@customElement('typo3-login-refresh-progress-bar')
export class SelfFillingProgressBarElement extends LitElement {
  @state()
  protected current = 0;

  private readonly max = 100;
  private intervalId: number | null = null;

  public override connectedCallback(): void {
    super.connectedCallback();
    if (this.intervalId) {
      clearInterval(this.intervalId);
    }
    this.intervalId = setInterval(this.advanceProgressBar, 300);
  }

  public override disconnectedCallback(): void {
    super.disconnectedCallback();
    if (this.intervalId) {
      clearInterval(this.intervalId);
      this.intervalId = null;
    }
  }

  protected override createRenderRoot(): HTMLElement | ShadowRoot {
    return this;
  }

  protected override render(): TemplateResult {
    return html`
      <typo3-backend-progress-bar value=${100 - this.current} max="100"></typo3-backend-progress-bar>
    `;
  }

  private readonly advanceProgressBar = () => {
    this.current++;
    const isOverdue = (this.current >= this.max);
    if (isOverdue) {
      this.dispatchEvent(new Event('progress-bar-overdue'));
    }
  };
}

let loginRefreshObject: LoginRefresh = topWindow.TYPO3?.LoginRefresh ?? openerTopWindow()?.TYPO3?.LoginRefresh;

if (!loginRefreshObject) {
  loginRefreshObject = new LoginRefresh();

  // attach to global frame
  if (typeof TYPO3 !== 'undefined') {
    TYPO3.LoginRefresh = loginRefreshObject;
  }
}

export default loginRefreshObject;

declare global {
  interface HTMLElementTagNameMap {
    'typo3-login-refresh-progress-bar': SelfFillingProgressBarElement;
  }
}
