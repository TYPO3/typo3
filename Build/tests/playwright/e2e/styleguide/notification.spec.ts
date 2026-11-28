import { test, expect } from '../../fixtures/setup-fixtures';

test.describe('Styleguide notifications', () => {
  test('clear-all button appears once a second notification stacks', async ({ page, backend, workspace }) => {
    await page.goto('module/web/layout');
    await workspace.ensureLiveWorkspace();
    await backend.gotoModule('styleguide');

    const contentFrame = backend.contentFrame;
    await contentFrame.locator('a[aria-label="Open Component Library: Components module"]').click();

    await contentFrame.getByRole('link', { name: 'Open Notifications component' }).click();
    await expect(contentFrame.locator('.t3js-module-body')).toContainText('Notifications');

    const alertContainer = page.locator('#alert-container');
    const clearAll = alertContainer.locator('typo3-notification-clear-all');

    const exampleButton = contentFrame.locator('.styleguide-content .styleguide-example button').first();
    await exampleButton.click();
    await expect(alertContainer.locator('typo3-notification-message')).toHaveCount(1);
    await expect(clearAll).not.toBeVisible();

    await exampleButton.click();
    await expect(alertContainer.locator('typo3-notification-message')).toHaveCount(2);
    await expect(clearAll).toBeVisible();

    await clearAll.getByRole('button').click();
    await expect(alertContainer.locator('typo3-notification-message')).toHaveCount(0);
    await expect(clearAll).not.toBeVisible();
  });

  test('stacked notifications use the viewport height before they scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('module/web/layout');

    const showNotifications = (count: number) => page.evaluate((amount) => {
      const w = window as unknown as {
        TYPO3: { Notification: { info: (title: string, message: string, duration: number) => void } };
      };
      for (let i = 1; i <= amount; i++) {
        w.TYPO3.Notification.info(`Notification ${i}`, 'Something happened.', 0);
      }
    }, count);

    const alertContainer = page.locator('#alert-container');
    const alertList = alertContainer.locator('.alert-list');
    const listScrolls = () => alertList.evaluate((list) => list.scrollHeight > list.clientHeight);

    await showNotifications(8);
    await expect(alertList.locator('typo3-notification-message')).toHaveCount(8);
    await expect.poll(listScrolls).toBe(false);

    await showNotifications(12);
    await expect(alertList.locator('typo3-notification-message')).toHaveCount(20);
    await expect.poll(listScrolls).toBe(true);
    const clearAllBox = await alertContainer.locator('typo3-notification-clear-all').boundingBox();
    expect(clearAllBox?.y).toBeGreaterThanOrEqual(0);
  });
});
