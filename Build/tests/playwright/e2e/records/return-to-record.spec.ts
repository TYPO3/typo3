import { test, expect } from '../../fixtures/setup-fixtures';
import type { Locator } from '@playwright/test';

// Small enough for every list used here to exceed the viewport
test.use({ viewport: { width: 1280, height: 500 } });

async function expectScrolledIntoView(element: Locator): Promise<void> {
  await expect(element).toBeInViewport();
  expect(await element.evaluate((node) => node.ownerDocument.defaultView.scrollY)).toBeGreaterThan(0);
}

test.describe('Return to the edited record', () => {
  test('records module scrolls to the record after closing it', async ({ backend }) => {
    await backend.gotoModule('records');
    await backend.pageTree.open('styleguide TCA demo');

    const lastRow = backend.contentFrame.locator('tr[data-table="pages"][data-uid]').last();
    const row = backend.contentFrame.locator(`tr#${await lastRow.getAttribute('id')}`);

    const formEngineLoaded = await backend.formEngine.formEngineLoaded();
    await row.locator('a[href*="record/edit"]').first().click();
    await formEngineLoaded();
    await backend.formEngine.close();

    await expectScrolledIntoView(row);
  });

  test('records module scrolls to the record after editing it via context menu', async ({ backend, page }) => {
    await backend.gotoModule('records');
    await backend.pageTree.open('styleguide TCA demo');

    const lastRow = backend.contentFrame.locator('tr[data-table="pages"][data-uid]').last();
    const row = backend.contentFrame.locator(`tr#${await lastRow.getAttribute('id')}`);

    await row.locator('[data-contextmenu-trigger="click"]').first().click();
    const formEngineLoaded = await backend.formEngine.formEngineLoaded();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await formEngineLoaded();
    await backend.formEngine.close();

    await expectScrolledIntoView(row);
  });

  test('page module scrolls to the content element after editing it via context menu', async ({ backend, page }) => {
    await backend.gotoModule('web_layout');
    await backend.pageTree.open('styleguide frontend demo');

    const lastElement = backend.contentFrame.locator('[id^="element-tt_content-"][data-uid]').last();
    const element = backend.contentFrame.locator(`#${await lastElement.getAttribute('id')}`);

    await element.locator('[data-contextmenu-trigger="click"]').first().click();
    const formEngineLoaded = await backend.formEngine.formEngineLoaded();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await formEngineLoaded();
    await backend.formEngine.close();

    await expectScrolledIntoView(element);
  });

  test('page module scrolls to the content element another one has been pasted after via context menu', async ({ backend, page }) => {
    await backend.gotoModule('web_layout');
    await backend.pageTree.open('styleguide frontend demo');

    const elements = backend.contentFrame.locator('[id^="element-tt_content-"][data-uid]');
    const element = backend.contentFrame.locator(`#${await elements.last().getAttribute('id')}`);
    const numberOfElements = await elements.count();

    await element.locator('[data-contextmenu-trigger="click"]').first().click();
    const moduleRefreshed = await backend.moduleLoaded('web_layout');
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Copy', exact: true }).click();
    await moduleRefreshed();

    await element.locator('[data-contextmenu-trigger="click"]').first().click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Paste after', exact: true }).click();
    await page.locator('typo3-backend-modal').getByRole('button', { name: 'OK', exact: true }).click();

    await expect(elements).toHaveCount(numberOfElements + 1);
    await expectScrolledIntoView(element);
  });
});
