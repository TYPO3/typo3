import { test, expect } from '../../fixtures/setup-fixtures';
import { ViewportSize } from '../../fixtures/backend-page';

test.describe('Workspace indicator with the toolbar on small screens', () => {
  test('opened toolbar starts below the header and ends within the viewport', async ({ page, backend, workspace }) => {
    await backend.setViewportSize(ViewportSize.Mobile);
    await backend.gotoModule('web_layout');
    await workspace.waitForReady();
    await expect(workspace.indicator).toBeVisible();

    await page.locator('.t3js-topbar-button-toolbar').click();
    const toolbar = page.locator('.scaffold-toolbar');
    await expect(toolbar).toBeVisible();

    const headerBox = await page.locator('.t3js-scaffold-header').boundingBox();
    const toolbarBox = await toolbar.boundingBox();
    const viewportHeight = page.viewportSize()!.height;

    expect(toolbarBox!.y).toBeGreaterThanOrEqual(Math.floor(headerBox!.y + headerBox!.height));
    expect(toolbarBox!.y + toolbarBox!.height).toBeLessThanOrEqual(viewportHeight);
  });
});
