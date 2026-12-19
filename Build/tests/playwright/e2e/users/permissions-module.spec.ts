import { test, expect } from '../../fixtures/setup-fixtures';

test.describe('Page permissions module', () => {
  test.beforeEach(async ({ backend }) => {
    await backend.gotoModule('permissions_pages');
    await expect(backend.contentFrame.locator('h1')).toContainText('Permissions');
  });

  test('Edit lock is a switch that shows and toggles the state', async ({ backend }) => {
    const contentFrame = backend.contentFrame;
    const editLock = contentFrame.getByRole('switch', { name: /^Editable for Admins Only \S/ }).first();
    const name = await editLock.getAttribute('aria-labelledby');
    const sameEditLock = contentFrame.locator(`[aria-labelledby="${name}"]`);

    await expect(editLock).not.toBeChecked();

    await editLock.check();
    await expect(sameEditLock).toBeChecked();
    await expect(sameEditLock).toBeFocused();

    await backend.gotoModule('permissions_pages');
    await expect(sameEditLock).toBeChecked();

    await sameEditLock.uncheck();
    await expect(sameEditLock).not.toBeChecked();
    await backend.gotoModule('permissions_pages');
    await expect(sameEditLock).not.toBeChecked();
  });
});
