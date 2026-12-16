import type { Frame, Page } from '@playwright/test';
import { test, expect, Locator } from '../../fixtures/setup-fixtures';
import type { BackendPage } from '../../fixtures/backend-page';
import { frameJavaScriptItemsProcessed } from '../../fixtures/module-loaded';

// The contextual record edit sheet is a modal <dialog>, which makes everything
// outside of it inert. The context menu of records referenced in the sheet must
// still be usable, and context menu actions that navigate the content frame must
// close the sheet instead of loading the target behind it.

const contentFromPidField = 'select[data-formengine-input-name$="[content_from_pid]"]';
const sheetFrames = 'typo3-backend-modal[data-contextual-record-edit] iframe[name="modal_frame"]';
const fixturePageTitle = 'elements group';
let fixturePageId: string | undefined;

async function openFixturePage(backend: BackendPage): Promise<void> {
  await backend.gotoModule('web_layout');
  const node = await backend.pageTree.open('styleguide TCA demo', fixturePageTitle);
  if (fixturePageId === undefined) {
    const pageId = await node.getAttribute('data-id');
    if (pageId === null || !/^[1-9]\d*$/.test(pageId)) {
      throw new Error('Could not determine the elements group fixture page ID');
    }
    fixturePageId = pageId;
  }
}

// A failed attempt must not leave the page renamed or disabled, the retry
// looks it up by its title and expects it to be enabled
async function restoreFixturePage(backend: BackendPage, page: Page): Promise<void> {
  const redirect = new URLSearchParams({
    redirect: 'record_edit',
    redirectParams: new URLSearchParams({ [`edit[pages][${fixturePageId}]`]: 'edit' }).toString(),
  });
  await page.goto(`?${redirect}`);
  await expect(backend.formEngine.container).toBeAttached();
  const title = backend.contentFrame.getByLabel('Page Title');
  // The switch shows the inverted state of the hidden field, checked means enabled
  const enabled = backend.contentFrame
    .locator(`input[role="switch"][data-formengine-input-name="data[pages][${fixturePageId}][hidden]"]`);
  if (await title.inputValue() === fixturePageTitle && await enabled.isChecked()) {
    return;
  }
  await backend.contentFrame.getByRole('tab', { name: 'General' }).click();
  await title.fill(fixturePageTitle);
  await title.press('Tab');
  await backend.contentFrame.getByRole('tab', { name: 'Access' }).click();
  await enabled.check();
  await backend.formEngine.save();
}

function outerSheetFrame(page: Page): Locator {
  return page.locator(sheetFrames).first();
}

function nestedSheetFrame(page: Page): Locator {
  return page.locator(sheetFrames).nth(1);
}

async function frameOf(iframe: Locator): Promise<Frame> {
  const handle = await iframe.elementHandle();
  try {
    const frame = await handle?.contentFrame();
    if (!frame) {
      throw new Error('The sheet has no frame');
    }
    return frame;
  } finally {
    await handle?.dispose();
  }
}

// The sheet wires its buttons and restores the last active tab of its record
// once its JavaScript is processed. An interaction before that gets lost or
// is undone, and sheets of the same record share their last active tab.
async function sheetReady(iframe: Locator): Promise<void> {
  await expect(iframe.contentFrame().locator('.t3js-contextual-close')).toBeAttached();
  await frameJavaScriptItemsProcessed(await frameOf(iframe));
}

type SheetWindow = Window & { __typo3SheetReloadPending?: boolean };

async function whileSheetReloads(iframe: Locator, action: () => Promise<void>): Promise<void> {
  const frame = await frameOf(iframe);
  await frame.evaluate(() => {
    (window as SheetWindow).__typo3SheetReloadPending = true;
  });
  await action();
  await frame.waitForFunction(() => (window as SheetWindow).__typo3SheetReloadPending === undefined);
  await sheetReady(iframe);
}

async function openPagePropertiesSheet(backend: BackendPage, page: Page): Promise<Locator> {
  await backend.contentFrame.locator('typo3-backend-contextual-record-edit-trigger[context="pages"]').click();
  await sheetReady(outerSheetFrame(page));
  const sheet = await backend.modal.getModalContent();
  await sheet.getByRole('tab', { name: 'Appearance' }).click();
  return sheet;
}

async function contextMenuTriggerInSheet(sheet: Locator): Promise<Locator> {
  const trigger = sheet.locator(`.form-section:has(${contentFromPidField}) .col-title [data-contextmenu-trigger]`);
  await expect(trigger).toBeVisible();
  return trigger;
}

// Clears the notification afterwards, so the next save can not be confirmed by a stale one
async function expectRecordSaved(page: Page): Promise<void> {
  const notifications = page.locator('#alert-container typo3-notification-message');
  await expect(notifications.filter({ hasText: 'Record saved' })).toBeVisible();
  await page.evaluate(() => {
    document.dispatchEvent(new CustomEvent('typo3-notification-clear-all', { bubbles: true, composed: true }));
  });
  await expect(notifications).toHaveCount(0);
}

test.describe.serial('context menu in the contextual record edit sheet', () => {
  test.beforeEach(async ({ backend }) => {
    await openFixturePage(backend);
  });

  test.afterEach(async ({ backend, page }, testInfo) => {
    if (testInfo.status !== testInfo.expectedStatus && fixturePageId !== undefined) {
      await restoreFixturePage(backend, page);
    }
  });

  test('a record referenced in the sheet gets a usable context menu', async ({ backend, page }) => {
    let sheet = await openPagePropertiesSheet(backend, page);

    await test.step('reference the page itself in "Show content from this page instead"', async () => {
      const fieldName = await sheet.locator(contentFromPidField).getAttribute('data-formengine-input-name');
      const pageUid = fieldName.match(/\[pages]\[(\d+)]/)[1];
      // Same message the element browser sends when a record is picked
      await sheet.evaluate((_el, { fieldName, pageUid, label }) => {
        window.postMessage({
          actionName: 'typo3:elementBrowser:elementAdded',
          fieldName,
          value: 'pages_' + pageUid,
          label,
        }, window.location.origin);
      }, { fieldName, pageUid, label: fixturePageTitle });
      await whileSheetReloads(outerSheetFrame(page), () => sheet.locator('button[name="_savedok"]').click());
      sheet = await backend.modal.getModalContent();
      await sheet.getByRole('tab', { name: 'Appearance' }).click();
    });

    await test.step('the context menu opens above the sheet and can be used', async () => {
      await (await contextMenuTriggerInSheet(sheet)).click();
      const menu = page.locator('.context-menu');
      await expect(menu).toBeVisible();
      await menu.getByRole('menuitem', { name: 'Info' }).click();
      const infoDialog = page.locator('typo3-backend-modal').last();
      await expect(infoDialog.locator('.modal-title, .t3js-modal-title')).toContainText('elements group');
      await infoDialog.locator('.t3js-modal-close').click();
      await expect(page.locator('typo3-backend-modal')).toHaveCount(1);
    });

    await test.step('Escape closes the context menu but keeps the sheet open', async () => {
      await (await contextMenuTriggerInSheet(sheet)).click();
      const menu = page.locator('.context-menu');
      await expect(menu.getByRole('menuitem').first()).toBeFocused();
      await page.keyboard.press('Escape');
      await expect(menu).not.toBeAttached();
      await expect(page.locator('typo3-backend-modal iframe[name="modal_frame"]')).toBeAttached();
    });
  });

  test('"Edit" opens the referenced record in a nested sheet', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');

    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await expect(sheets).toHaveCount(2);

    const nestedFrame = nestedSheetFrame(page);
    await sheetReady(nestedFrame);
    const nestedSheet = nestedFrame.contentFrame().locator('html');
    await expect(nestedSheet.locator('.t3js-contextual-close')).toBeVisible();
    await nestedSheet.locator('.t3js-contextual-close').click();
    await expect(sheets).toHaveCount(1);
  });

  test('a sheet is updated and can be closed after a nested sheet was saved and closed', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');
    const referencedTitle = sheet.locator(`.form-section:has(${contentFromPidField}) .col-title [data-contextmenu-trigger]`);

    for (const title of [`${fixturePageTitle} renamed`, fixturePageTitle]) {
      await (await contextMenuTriggerInSheet(sheet)).click();
      await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
      await expect(sheets).toHaveCount(2);

      const nestedFrame = nestedSheetFrame(page);
      await sheetReady(nestedFrame);
      const nestedSheet = nestedFrame.contentFrame().locator('html');
      await nestedSheet.getByRole('tab', { name: 'General' }).click();
      await nestedSheet.getByLabel('Page Title').fill(title);
      await nestedSheet.getByLabel('Page Title').press('Tab');
      await whileSheetReloads(nestedFrame, () => nestedSheet.locator('button[name="_savedok"]').click());
      await expectRecordSaved(page);
      // The sheet below is reloaded to show the saved title
      await whileSheetReloads(outerSheetFrame(page), async () => {
        await nestedSheet.locator('.t3js-contextual-close').click();
        await expect(sheets).toHaveCount(1);
      });

      await sheet.getByRole('tab', { name: 'Appearance' }).click();
      await expect(referencedTitle).toHaveText(title);
    }

    await sheet.locator('.t3js-contextual-close').click();
    await expect(sheets).toHaveCount(0);
  });

  test('the sheet can be closed with Escape after a nested sheet was closed with Escape', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');

    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await expect(sheets).toHaveCount(2);
    const nestedSheet = nestedSheetFrame(page).contentFrame().locator('html');
    // The sheet focuses its fullscreen button once it is initialized
    await expect(nestedSheet.locator('.t3js-contextual-fullscreen')).toBeFocused();
    await nestedSheet.locator('.t3js-contextual-close').focus();
    await page.keyboard.press('Escape');
    await expect(sheets).toHaveCount(1);

    await sheets.first().frameLocator('iframe[name="modal_frame"]').locator('.t3js-contextual-close').focus();
    await page.keyboard.press('Escape');
    await expect(sheets).toHaveCount(0);
  });

  test('"Disable" commits the record, keeps the sheet open and reloads it', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');
    const hiddenOverlay = sheet.locator(`.form-section:has(${contentFromPidField}) .col-icon .icon-overlay-hidden`);

    await expect(hiddenOverlay).toHaveCount(0);
    for (const [action, overlayCount] of [['Disable', 1], ['Enable', 0]] as const) {
      await (await contextMenuTriggerInSheet(sheet)).click();
      await whileSheetReloads(outerSheetFrame(page), async () => {
        await page.locator('.context-menu').getByRole('menuitem', { name: action }).click();
      });
      await expect(hiddenOverlay).toHaveCount(overlayCount);
      await expect(sheets).toHaveCount(1);
      await sheet.getByRole('tab', { name: 'Appearance' }).click();
    }
  });

  test('"Disable" with unsaved changes in the sheet asks first', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const hiddenOverlay = sheet.locator(`.form-section:has(${contentFromPidField}) .col-icon .icon-overlay-hidden`);
    const confirm = page.getByRole('dialog', { name: 'Unsaved changes' });

    await sheet.getByRole('tab', { name: 'General' }).click();
    await sheet.getByLabel('Page Title').fill('elements group (changed)');
    await sheet.getByRole('tab', { name: 'Appearance' }).click();

    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Disable' }).click();
    await confirm.getByRole('button', { name: 'Keep editing' }).click();
    await expect(confirm).not.toBeAttached();
    await sheet.getByRole('tab', { name: 'General' }).click();
    await expect(sheet.getByLabel('Page Title')).toHaveValue('elements group (changed)');

    await sheet.getByRole('tab', { name: 'Appearance' }).click();
    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Disable' }).click();
    await whileSheetReloads(outerSheetFrame(page), () => confirm.getByRole('button', { name: 'Discard changes' }).click());
    await sheet.getByRole('tab', { name: 'Appearance' }).click();
    await expect(hiddenOverlay).toHaveCount(1);

    await (await contextMenuTriggerInSheet(sheet)).click();
    await whileSheetReloads(outerSheetFrame(page), async () => {
      await page.locator('.context-menu').getByRole('menuitem', { name: 'Enable' }).click();
    });
    await expect(hiddenOverlay).toHaveCount(0);
  });

  test('unsaved changes of the same record can only be discarded after a nested sheet saved it', async ({ backend, page }) => {
    const sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');
    const confirm = page.getByRole('dialog', { name: 'Unsaved changes' });

    await sheet.getByRole('tab', { name: 'General' }).click();
    await sheet.getByLabel('Subtitle').fill('changed below');
    await sheet.getByRole('tab', { name: 'Appearance' }).click();

    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await expect(sheets).toHaveCount(2);
    const nestedFrame = nestedSheetFrame(page);
    await sheetReady(nestedFrame);
    const nestedSheet = nestedFrame.contentFrame().locator('html');
    await nestedSheet.getByRole('tab', { name: 'General' }).click();
    await nestedSheet.getByLabel('Subtitle').fill('saved on top');
    await nestedSheet.getByLabel('Subtitle').press('Tab');
    await whileSheetReloads(nestedFrame, () => nestedSheet.locator('button[name="_savedok"]').click());
    await expectRecordSaved(page);
    await nestedSheet.locator('.t3js-contextual-close').click();

    await expect(confirm).toBeVisible();
    await expect(confirm.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0);
    await whileSheetReloads(outerSheetFrame(page), () => confirm.getByRole('button', { name: 'Discard changes' }).click());
    await sheet.getByRole('tab', { name: 'General' }).click();
    await expect(sheet.getByLabel('Subtitle')).toHaveValue('saved on top');
    await sheet.locator('.t3js-contextual-close').click();
    await expect(sheets).toHaveCount(0);
  });

  test('unsaved changes of another record can be saved after a nested sheet saved', async ({ backend, page }) => {
    const parentPageId = (await page.locator('#typo3-pagetree-tree [aria-level="2"]', {
      has: page.locator('.node-contentlabel', { hasText: /^styleguide TCA demo$/ }),
    }).first().getAttribute('data-id')).match(/(\d+)$/)[1];
    let sheet = await openPagePropertiesSheet(backend, page);
    const sheets = page.locator('typo3-backend-modal[data-contextual-record-edit]');
    const confirm = page.getByRole('dialog', { name: 'Unsaved changes' });

    await test.step('reference the parent page instead', async () => {
      const fieldName = await sheet.locator(contentFromPidField).getAttribute('data-formengine-input-name');
      await sheet.evaluate((_el, { fieldName, parentPageId }) => {
        window.postMessage({
          actionName: 'typo3:elementBrowser:elementAdded',
          fieldName,
          value: 'pages_' + parentPageId,
          label: 'styleguide TCA demo',
        }, window.location.origin);
      }, { fieldName, parentPageId });
      await whileSheetReloads(outerSheetFrame(page), () => sheet.locator('button[name="_savedok"]').click());
      sheet = await backend.modal.getModalContent();
      await expectRecordSaved(page);
      await sheet.getByRole('tab', { name: 'Appearance' }).click();
      await expect(sheet.locator(`.form-section:has(${contentFromPidField}) .col-title`)).toContainText('styleguide TCA demo');
    });

    await sheet.getByRole('tab', { name: 'General' }).click();
    await sheet.getByLabel('Subtitle').fill('saved from the prompt');
    await sheet.getByLabel('Subtitle').press('Tab');
    await expect(sheet.locator('.has-change')).not.toHaveCount(0);
    await sheet.getByRole('tab', { name: 'Appearance' }).click();

    await (await contextMenuTriggerInSheet(sheet)).click();
    await page.locator('.context-menu').getByRole('menuitem', { name: 'Edit', exact: true }).click();
    await expect(sheets).toHaveCount(2);
    const nestedFrame = nestedSheetFrame(page);
    await sheetReady(nestedFrame);
    const nestedSheet = nestedFrame.contentFrame().locator('html');
    await nestedSheet.getByRole('tab', { name: 'General' }).click();
    await nestedSheet.getByLabel('Subtitle').fill('saved on top');
    await nestedSheet.getByLabel('Subtitle').press('Tab');
    await whileSheetReloads(nestedFrame, () => nestedSheet.locator('button[name="_savedok"]').click());
    await expectRecordSaved(page);
    await nestedSheet.locator('.t3js-contextual-close').click();

    await whileSheetReloads(outerSheetFrame(page), () => confirm.getByRole('button', { name: 'Save', exact: true }).click());
    await expect(sheet.locator('.has-change')).toHaveCount(0);
    await expectRecordSaved(page);
    await sheet.getByRole('tab', { name: 'General' }).click();
    await expect(sheet.getByLabel('Subtitle')).toHaveValue('saved from the prompt');
    await sheet.locator('.t3js-contextual-close').click();
    await expect(sheets).toHaveCount(0);
  });

  test('a navigating context menu action closes the sheet', async ({ backend, page }) => {
    let sheet = await openPagePropertiesSheet(backend, page);
    const sheetFrame = page.locator('typo3-backend-modal iframe[name="modal_frame"]');
    const historyAction = page.locator('.context-menu').getByRole('menuitem', { name: 'History/Undo' });

    await test.step('unsaved changes are confirmed first, keep editing leaves the sheet open', async () => {
      await sheet.getByRole('tab', { name: 'General' }).click();
      await sheet.getByLabel('Page Title').fill('elements group (changed)');
      await sheet.getByRole('tab', { name: 'Appearance' }).click();

      await (await contextMenuTriggerInSheet(sheet)).click();
      await historyAction.click();
      const confirm = page.getByRole('dialog', { name: 'Unsaved changes' });
      await expect(confirm).toBeVisible();
      await confirm.getByRole('button', { name: 'Keep editing' }).click();
      await expect(confirm).not.toBeAttached();
      await expect(sheetFrame).toBeAttached();
    });

    await test.step('discarding the changes closes the sheet and navigates', async () => {
      await (await contextMenuTriggerInSheet(sheet)).click();
      await historyAction.click();
      const confirm = page.getByRole('dialog', { name: 'Unsaved changes' });
      await confirm.getByRole('button', { name: 'Discard changes' }).click();
      await expect(page.locator('typo3-backend-modal')).toHaveCount(0);
      await expect.poll(() => page.frame({ name: 'list_frame' })?.url()).toContain('/record/history');
    });

    await test.step('clean up the reference', async () => {
      await openFixturePage(backend);
      sheet = await openPagePropertiesSheet(backend, page);
      await sheet.locator(contentFromPidField).selectOption({ index: 0 });
      await sheet.locator(`.form-section:has(${contentFromPidField}) .t3js-btn-removeoption`).click();
      await whileSheetReloads(outerSheetFrame(page), () => sheet.locator('button[name="_savedok"]').click());
      sheet = await backend.modal.getModalContent();
      await expect(sheet.locator(`.form-section:has(${contentFromPidField}) .col-title`)).toHaveCount(0);
      await sheet.locator('.t3js-contextual-close').click();
      await expect(page.locator('typo3-backend-modal')).toHaveCount(0);
    });
  });
});
