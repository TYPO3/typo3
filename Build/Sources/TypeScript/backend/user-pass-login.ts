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

import Login from './login';
import RegularEvent from '@typo3/core/event/regular-event';
import DocumentService from '@typo3/core/document-service';

/**
 * Module: @typo3/backend/user-pass-login
 * JavaScript module for the UsernamePasswordLoginProvider
 * @exports @typo3/backend/user-pass-login
 */
class UserPassLogin {
  protected options: any;

  constructor() {
    this.init();
  }

  private async init(): Promise<void> {
    await DocumentService.ready();
    this.options = {
      usernameField: '.t3js-login-username-field',
      passwordField: '.t3js-login-password-field',
      copyrightLink: '.t3js-login-copyright-link',
      errorAlertId: 't3-login-error',
    };
    const usernameField = document.querySelector<HTMLInputElement>(this.options.usernameField);
    const passwordField = document.querySelector<HTMLInputElement>(this.options.passwordField);
    const copyrightLink = document.querySelector<HTMLAnchorElement>(this.options.copyrightLink);
    const errorAlert = document.getElementById(this.options.errorAlertId);

    // register submit handler
    Login.options.submitHandler = this.resetPassword;

    if (passwordField) {
      ['input', 'change'].forEach((eventName) => new RegularEvent(eventName, this.showPasswordToggle).bindTo(passwordField));
    }
    if (copyrightLink) {
      new RegularEvent('keydown', this.toggleCopyright).bindTo(copyrightLink);
    }

    if (errorAlert) {
      const eventCollection: RegularEvent[] = [];
      const runOnce = () => {
        this.resetErrorAlert();
        eventCollection.forEach((event) => event.release());
      };

      ['input', 'change'].forEach((eventName) => {
        [usernameField, passwordField].forEach((field) => {
          if (!field) {
            return;
          }
          const event = new RegularEvent(eventName, runOnce);
          event.bindTo(field);
          eventCollection.push(event);
        });
      });
    }

    // if the login screen is shown in the login_frameset window for re-login,
    // then try to get the username of the current/former login from opening windows main frame:
    if (usernameField && parent.opener?.TYPO3?.configuration?.username) {
      usernameField.value = parent.opener.TYPO3.configuration.username;
    }

    if (errorAlert || usernameField?.value === '') {
      // A11y: Focus username field on login error. Thereby `aria-errormessage` is read-out by screenreader.
      usernameField?.focus();
    } else {
      passwordField?.focus();
    }
  }

  /**
   * Hide error message and reset aria-invalid state.
   */
  private readonly resetErrorAlert = (): void => {
    const usernameField = document.querySelector<HTMLInputElement>(this.options.usernameField);
    if (usernameField) {
      usernameField.ariaInvalid = 'false';
    }
    document.getElementById(this.options.errorAlertId)?.classList.add('hidden');
  };

  /**
   * Reset user password field to prevent it from being submitted
   */
  private readonly resetPassword = (): void => {
    const passwordField: HTMLInputElement = document.querySelector(this.options.passwordField);
    if (passwordField === null || passwordField.value === '') {
      return;
    }
    const userIndent: HTMLInputElement = document.querySelector(Login.options.useridentField);
    if (userIndent) {
      userIndent.value = passwordField.value;
    }
    passwordField.value = '';
  };

  /**
   * Toggle copyright
   */
  private readonly toggleCopyright = (event: KeyboardEvent): void => {
    if (event.key === ' ') {
      (event.target as HTMLLinkElement).click();
    }
  };

  /**
   * Password toggle handling
   */
  private readonly attachPasswordToggle = (element: HTMLInputElement) => {
    const container = element.closest('.input-group');
    if (!container) {
      return;
    }

    if (container.querySelector('.t3js-login-toggle-password')) {
      return;
    }

    // icon
    const icon = `
      <span class="icon icon-size-small icon-state-default">
        <span class="icon-markup">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><g fill="currentColor"><path d="M8.07 3C4.112 3 1 5.286 1 8s2.97 5 7 5c3.889 0 7-2.286 7-4.93C15 5.285 11.889 3.142 8.212 3h-.141Zm-.025 1.127c.141 0 .423.141.423.282s-.14.282-.423.282c-.845 0-1.69.704-1.69 1.55 0 .14-.141.282-.423.282-.282 0-.423-.141-.423-.282.141-1.127 1.268-2.114 2.536-2.114ZM2 8.03c0-1.298 1.017-2.591 2.647-3.312-.296.432-.296 1.01-.296 1.587 0 2.02 1.63 3.606 3.703 3.606 2.074 0 3.704-1.587 3.704-3.606 0-.577-.148-1.01-.296-1.443C12.943 5.582 14 6.875 14 8.029c-.148 2.02-2.841 3.924-6 3.971-3.36-.047-6-1.95-6-3.97Z"/></g></svg>
        </span>
      </span>
    `;

    // button
    const button = document.createElement('button');
    button.type = 'button';
    button.classList.add('btn', 'btn-default', 't3js-login-toggle-password');
    button.ariaLabel = element.dataset.passwordtoggleLabel ?? '';
    button.innerHTML = icon;

    button.addEventListener('click', () => {
      if (button.classList.contains('active')) {
        button.classList.remove('active');
        element.type = 'password';
      } else {
        button.classList.add('active');
        element.type = 'text';
      }
    });

    container.insertAdjacentElement('beforeend', button);
  };

  private readonly removePasswordToggle = (element: HTMLInputElement) => {
    const container = element.closest('.input-group');
    if (!container) {
      return;
    }

    const button = container.querySelector('.t3js-login-toggle-password');
    if (!button) {
      return;
    }

    button.remove();
    element.type = 'password';
  };

  private readonly showPasswordToggle = (event: Event): void => {
    const passwordField: HTMLInputElement = (event.target as HTMLInputElement);
    if (passwordField.value === '') {
      this.removePasswordToggle(passwordField);
      return;
    } else {
      this.attachPasswordToggle(passwordField);
    }
  };
}

export default new UserPassLogin();
