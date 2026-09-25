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

import '@typo3/backend/security/element/sudo-mode.js';
import type { SudoModeForm } from '@typo3/backend/security/element/sudo-mode.js';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import { AjaxResponse } from '@typo3/core/ajax/ajax-response.js';
import { expect } from '@open-wc/testing';
import { stub, type SinonStub } from 'sinon';

describe('@typo3/backend/security/element/sudo-mode', () => {
  let form: SudoModeForm;
  let postStub: SinonStub;

  beforeEach(async () => {
    Object.assign(window, { TYPO3: { configuration: { username: 'admin' } } });
    form = document.createElement('typo3-backend-security-sudo-mode-form');
    form.verifyActionUri = '/typo3/ajax/sudo-mode/verify';
    form.labels = {
      cancel: 'Cancel',
      verify: 'Verify',
      password: 'Password',
      verifyWithUserPassword: 'Verify with user password',
      verifyWithInstallToolPassword: 'Verify with Install Tool password',
      accessGranted: 'Access granted',
      invalidPassword: 'Invalid password',
      userPasswordMode: 'Use user password instead',
      installToolPasswordMode: 'Use Install Tool password instead',
      verificationFailed: 'Verification failed',
      verificationExpired: 'Confirmation has expired. Please try again.',
      sudoModeUserPasswordExplanation: 'Enter your user password.',
      sudoModeInstallToolPasswordExplanation: 'Enter the Install Tool password.',
    };
    document.body.append(form);
    await form.updateComplete;
  });

  afterEach(() => {
    postStub.restore();
    form.remove();
  });

  it('switches to the expired state when the claim is gone', async () => {
    const expiredResponse = new Response(
      JSON.stringify({ message: 'verificationExpired' }),
      { status: 400, headers: { 'Content-Type': 'application/json' } }
    );
    postStub = stub(AjaxRequest.prototype, 'post').rejects(new AjaxResponse(expiredResponse));
    const expired = new Promise<void>((resolve) => {
      form.addEventListener('typo3:sudo-mode:expired', () => resolve(), { once: true });
    });

    form.passwordElement.value = 'secret';
    form.querySelector('form')!.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    await expired;
    await form.updateComplete;

    expect(form.querySelector('form') === null).to.be.true;
    expect(form.textContent).to.contain('Confirmation has expired. Please try again.');
  });
});
