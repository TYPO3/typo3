import { test, expect } from '../../fixtures/setup-fixtures';
import { BackendPage } from '../../fixtures/backend-page';
import { Locator } from '@playwright/test';

const navigationItem = (backend: BackendPage, label: string): Locator =>
  backend.contentFrame.locator('.settings-navigation-item').filter({ has: backend.contentFrame.getByText(label, { exact: true }) });

const headline = (backend: BackendPage, label: string): Locator =>
  backend.contentFrame.locator('.settings-category-headline').filter({ hasText: new RegExp(`^${label}$`) });

const scrollToSettle = async (backend: BackendPage): Promise<void> => {
  const editor = backend.contentFrame.locator('typo3-backend-settings-editor');
  await expect(async () => {
    const before = await editor.evaluate((element) => element.getBoundingClientRect().top);
    await new Promise((resolve) => setTimeout(resolve, 100));
    const after = await editor.evaluate((element) => element.getBoundingClientRect().top);
    expect(after).toBe(before);
  }).toPass();
};

test.beforeEach(async ({ backend }) => {
  await backend.gotoModule('site_configuration');
  await backend.contentFrame.locator('a[title="Edit site settings"]').first().click();
  await expect(navigationItem(backend, 'Styleguide')).toBeVisible();
});

for (const label of ['Level 2', 'Level 3', 'Level 5', 'Level 3 in a grouping category']) {
  test(`Selecting nested category "${label}" highlights it`, async ({ backend }) => {
    await navigationItem(backend, label).click();
    await expect(headline(backend, label)).toBeInViewport();
    await expect(navigationItem(backend, label)).toHaveClass(/active/);
    // The selection must survive the end of the smooth scrolling as well
    await scrollToSettle(backend);
    await expect(navigationItem(backend, label)).toHaveClass(/active/);
  });
}

test('Scrolling manually highlights the category that passed the top', async ({ backend, page }) => {
  await navigationItem(backend, 'Level 2').click();
  await expect(navigationItem(backend, 'Level 2')).toHaveClass(/active/);
  await scrollToSettle(backend);

  const level2Box = await headline(backend, 'Level 2').boundingBox();
  const level3Box = await headline(backend, 'Level 3').boundingBox();
  const distance = level3Box.y - level2Box.y;

  await headline(backend, 'Level 3').hover();
  await page.mouse.wheel(0, distance);
  await expect(async () => {
    expect(Math.abs((await headline(backend, 'Level 3').boundingBox()).y - level2Box.y)).toBeLessThan(2);
  }).toPass();
  await expect(navigationItem(backend, 'Level 3')).toHaveClass(/active/);

  await page.mouse.wheel(0, -distance);
  await expect(navigationItem(backend, 'Level 2')).toHaveClass(/active/);
});

test('A long category stays highlighted while its settings fill the screen', async ({ backend, page }) => {
  await navigationItem(backend, 'Setting types').click();
  await expect(navigationItem(backend, 'Setting types')).toHaveClass(/active/);
  await scrollToSettle(backend);

  const longBox = await headline(backend, 'Setting types').boundingBox();
  const nextBox = await headline(backend, 'After the setting types').boundingBox();
  const halfViewport = page.viewportSize().height / 2;

  await headline(backend, 'Setting types').hover();
  await page.mouse.wheel(0, nextBox.y - longBox.y - halfViewport);
  await expect(headline(backend, 'Setting types')).not.toBeInViewport();
  await expect(headline(backend, 'After the setting types')).toBeInViewport();
  await expect(navigationItem(backend, 'Setting types')).toHaveClass(/active/);

  await page.mouse.wheel(0, halfViewport + 10);
  await expect(navigationItem(backend, 'After the setting types')).toHaveClass(/active/);
});
