import { test, expect } from '../../fixtures/setup-fixtures';
import { BackendPage } from '../../fixtures/backend-page';

async function toggleAllLanguages(backend: BackendPage): Promise<void> {
  const dropdown = backend.contentFrame.locator('.module-docheader-navigation button.dropdown-toggle');
  await dropdown.click();
  const menu = backend.contentFrame.locator('.module-docheader-navigation .dropdown-menu');
  await expect(menu).toBeVisible();
  await menu.getByText('Check all').click();
}

async function openAccessTab(backend: BackendPage, open: () => Promise<void>): Promise<void> {
  const formEngineReady = await backend.formEngine.formEngineLoaded();
  await open();
  await formEngineReady();
  await backend.contentFrame.getByRole('tab', { name: 'Access', exact: true }).click();
}

test('datetime field of a translation follows the localization state', async ({ page, backend }) => {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));

  const visibleStarttime = backend.contentFrame.locator('input[data-formengine-datepicker-real-input-name$="[starttime]"]');
  const submittedStarttime = backend.contentFrame.locator('input[type="hidden"][name$="][starttime]"]');

  await backend.gotoModule('records');
  await backend.pageTree.open('styleguide TCA demo', 'staticdata');
  await openAccessTab(backend, () => backend.contentFrame.locator('.module-docheader a[title="Edit page properties"]').click());
  await visibleStarttime.fill('2020-01-01 08:00');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Escape');
  await expect(submittedStarttime).toHaveValue('2020-01-01T08:00:00');
  await backend.formEngine.save();
  await backend.formEngine.close();

  await toggleAllLanguages(backend);
  await openAccessTab(backend, () => backend.contentFrame.getByText('staticdata - language 1').first().click());
  const stateSelector = backend.contentFrame.locator('.t3js-l10n-state-container:has(input[name$="[l10n_state][starttime]"])');

  await expect(stateSelector.locator('input[value="parent"]')).toBeChecked();
  await expect(visibleStarttime).toBeDisabled();
  await expect(visibleStarttime).toHaveValue('2020-01-01 08:00');

  await stateSelector.locator('input[value="custom"]').check({ force: true });
  await expect(visibleStarttime).toBeEnabled();
  await visibleStarttime.fill('2024-05-01 10:00');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Escape');
  await expect(submittedStarttime).toHaveValue('2024-05-01T10:00:00');

  await stateSelector.locator('input[value="parent"]').check({ force: true });
  await expect(visibleStarttime).toBeDisabled();
  await expect(visibleStarttime).toHaveValue('2020-01-01 08:00');
  await expect(submittedStarttime).toHaveValue('2020-01-01T08:00:00');

  await stateSelector.locator('input[value="custom"]').check({ force: true });
  await expect(visibleStarttime).toBeEnabled();
  await expect(visibleStarttime).toHaveValue('2020-01-01 08:00');
  await expect(submittedStarttime).toHaveValue('2020-01-01T08:00:00');

  expect(errors).toEqual([]);
});
