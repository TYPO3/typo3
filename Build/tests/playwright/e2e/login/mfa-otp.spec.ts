import { test, expect } from '../../fixtures/setup-fixtures';
import config from '../../config';
import { TOTP } from 'otpauth';
import { BackendPage } from '../../fixtures/backend-page';
import type { Locator, Page } from '@playwright/test';

const testpass = 'Pa$$w0rd';

const handleSudoModeVerification = async (page: Page, destination: Locator, password: string): Promise<void> => {
  const sudoModal = page.getByRole('dialog', { name: 'Verify with user password' });
  await expect.poll(async () => await sudoModal.isVisible() || await destination.isVisible()).toBe(true);
  if (await sudoModal.isVisible()) {
    await sudoModal.locator('input[type="password"]').fill(password);
    await sudoModal.getByRole('button', { name: 'Verify', exact: true }).click();
    await expect(sudoModal).not.toBeVisible();
  }
  await expect(destination).toBeVisible();
};

async function openBackendUsers(backend: BackendPage): Promise<void> {
  await backend.gotoModule('backend_user_management');
  const { contentFrame } = backend;
  await contentFrame.locator('.t3js-module-docheader-buttons .dropdown-toggle', { hasText: 'Module Menu:' }).click();
  const moduleLoaded = await backend.moduleLoaded('backend_user_management');
  await contentFrame.locator('.t3js-module-docheader-buttons .dropdown-menu').getByRole('link', { name: 'Backend users', exact: true }).click();
  await moduleLoaded();
  const filtersReset = await backend.moduleLoaded('backend_user_management');
  await contentFrame.locator('button[value="reset-filters"]').click();
  await filtersReset();
}

test('Create OTP user and test login with OTP authentication', async ({ backend, page, browser }, testInfo) => {
  test.slow();
  const testuser = `mfa_${testInfo.testId}_${testInfo.retry}`;

  try {
    await test.step('Create OTP user', async () => {
      const { contentFrame, formEngine } = backend;

      await openBackendUsers(backend);

      const formEngineReady = await formEngine.formEngineLoaded();
      await contentFrame.getByRole('button', { name: 'Create admin' }).click();
      await formEngineReady();

      await contentFrame.locator('input[data-formengine-input-name$="[username]"]').fill(testuser);
      await contentFrame.locator('input[data-formengine-input-name$="[password]"]').fill(testpass);

      await contentFrame.getByRole('tab', { name: 'Access' }).click();
      await contentFrame.locator('input[data-formengine-input-name$="[disable]"]').click();

      await formEngine.closeButton.click();
      await page.getByRole('button', { name: 'Save and close' }).click();

      const switchToUser = contentFrame.locator('#typo3-backend-user-list tr')
        .filter({ has: contentFrame.getByRole('link', { name: new RegExp(`^${testuser}(?:\\s|$)`) }) })
        .getByRole('button', { name: 'Switch to user' });
      await handleSudoModeVerification(page, switchToUser, 'password');
    });

    let totp: TOTP;

    await test.step('Login as User and setup OTP', async () => {
      // Create a new (incognito) context to test the login for the MFA test user
      const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
      const incognitoPage = await context.newPage();
      const backend = new BackendPage(incognitoPage);
      await incognitoPage.goto(config.baseUrl);
      await incognitoPage.getByLabel('Username').fill(testuser);
      await incognitoPage.getByLabel('Password').fill(testpass);
      await incognitoPage.getByRole('button', { name: 'Login' }).click();
      await incognitoPage.waitForLoadState('networkidle');

      // Using `.toPass()` since dropdown click handler may not
      // be hydrated by the time we're clicking the button
      const openUserDropdown = () => expect(async () => {
        await incognitoPage.locator('.toolbar-item-user .toolbar-item-link').click();
        await expect(incognitoPage.locator('.toolbar-item-user .dropdown-menu')).toBeVisible({ timeout: 1000 });
        await expect(incognitoPage.locator('.toolbar-item-user .toolbar-item-name')).toHaveText(testuser);
      }).toPass();

      await openUserDropdown();

      await incognitoPage.getByRole('menuitem', { name: 'User Settings' }).click();

      const { contentFrame } = backend;
      await contentFrame.getByRole('tab', { name: 'Account security' }).click();
      await contentFrame.getByRole('link', { name: 'Setup multi-factor authentication' }).click();

      // @todo update to playwright 1.60 and use
      //   `await contentFrame.getByRole('button', { description: 'Setup Time-based one-time password' }).click();`
      // instead of:
      const setup = contentFrame.getByRole('link', { name: 'Setup', exact: true }).first();
      await handleSudoModeVerification(incognitoPage, setup, testpass);
      await setup.click();

      const secret = await contentFrame.locator('#secret').inputValue();

      totp = new TOTP({
        algorith: 'SHA1',
        digits: 6,
        period: 30,
        secret,
      });
      const totpValue = totp.generate();
      await contentFrame.locator('input[name="totp"]').fill(totpValue);

      await contentFrame.getByRole('button', { name: 'Save' }).click();
      await expect(contentFrame.getByText('Successfully activated MFA')).toBeVisible();

      await openUserDropdown();
      await incognitoPage.getByRole('Link', { name: 'Logout' }).click();

      // Dispose (incognito) context
      await context.close();
    });

    await test.step('Login as User with OTP', async () => {
      // Create a new ("incognito") context to test the login for the mfa test user
      const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
      const incognitoPage = await context.newPage();
      await incognitoPage.goto(config.baseUrl);
      await incognitoPage.getByLabel('Username').fill(testuser);
      await incognitoPage.getByLabel('Password').fill(testpass);
      await incognitoPage.getByRole('button', { name: 'Login' }).click();

      await incognitoPage.getByLabel('Enter the six-digit code').fill(totp.generate());
      await incognitoPage.getByRole('button', { name: 'Verify' }).click();

      await expect(incognitoPage.locator('.toolbar-item-user .toolbar-item-name')).toHaveText(testuser);

      // Dispose (incognito) context
      await context.close();
    });

    await test.step('Login via route redirect with OTP', async () => {
      // Create a new ("incognito") context to test the login for the mfa test user
      const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
      const incognitoPage = await context.newPage();
      await incognitoPage.goto(config.baseUrl + 'module/file/list');
      await incognitoPage.getByLabel('Username').fill(testuser);
      await incognitoPage.getByLabel('Password').fill(testpass);
      await incognitoPage.getByRole('button', { name: 'Login' }).click();

      await incognitoPage.getByLabel('Enter the six-digit code').fill(totp.generate());
      await incognitoPage.getByRole('button', { name: 'Verify' }).click();

      // Expect the Media URL to be active
      await expect(incognitoPage.locator('.modulemenu-action-active')).toHaveText('Media');

      // Dispose (incognito) context
      await context.close();
    });

    await test.step('MFA aborted, but restarted later (#109133)', async () => {
      // Create a new ("incognito") context to test the login for the mfa test user
      const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
      const incognitoPage = await context.newPage();
      await incognitoPage.goto(config.baseUrl);
      await incognitoPage.getByLabel('Username').fill(testuser);
      await incognitoPage.getByLabel('Password').fill(testpass);
      await incognitoPage.getByRole('button', { name: 'Login' }).click();

      await expect(incognitoPage.getByLabel('Enter the six-digit code')).toBeVisible();

      // Switch to a new URL, albeit MFA procedere has not been completed
      await incognitoPage.goto(config.baseUrl + 'module/file/list');

      await incognitoPage.getByLabel('Enter the six-digit code').fill(totp.generate());
      await incognitoPage.getByRole('button', { name: 'Verify' }).click();

      // Expect the Media URL to be active (module redirect must not be "lost" during MFA)
      await expect(incognitoPage.locator('.modulemenu-action-active')).toHaveText('Media');

      // Dispose (incognito) context
      await context.close();
    });
  } finally {
    await test.step('Delete OTP user', async () => {
      await openBackendUsers(backend);
      const { contentFrame } = backend;
      const userRow = contentFrame.locator('#typo3-backend-user-list tbody > tr', {
        has: contentFrame.getByRole('link', { name: new RegExp(`^${testuser}(?:\\s|$)`) }),
      });
      if (await userRow.count() === 0) {
        return;
      }
      await backend.modal.open(userRow.getByRole('button', { name: 'Delete backend user', exact: true }));
      await backend.modal.click({ text: 'Delete' });
      await expect(userRow).toHaveCount(0);
    });
  }
});
