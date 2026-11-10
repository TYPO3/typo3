import { test, expect } from '../../fixtures/setup-fixtures';
import { openElementsBasicEditor } from '../../helper/form-engine-elements';

test.beforeEach(async ({ backend }) => {
  await openElementsBasicEditor(backend, 'link');
});

test('link browser modal closes on Escape key', async ({ backend, page }) => {
  // Open the link wizard via the field-control button next to the link input.
  await backend.contentFrame.locator('.tab-pane.active .form-wizards-item-aside--field-control').first().click();

  await expect(page.locator('.t3js-modal-iframe')).toBeAttached();
  const modalFrame = page.frameLocator('.t3js-modal-iframe');

  // Press Escape on the iframe input directly. `page.keyboard.press` would
  // target whatever owns focus at the moment the key fires, which can drift
  // between the iframe input and the parent page after fill() and miss the
  // modal close handler.
  const lclass = modalFrame.locator('input[name="lclass"]');
  await lclass.fill('lazy-dave');
  await lclass.press('Escape');

  await expect(page.locator('.t3js-modal-iframe')).not.toBeAttached();
});

test('link_1 with onChange reload asks once to refresh after a link was set', async ({ backend, modal, page }) => {
  const pageErrors: Error[] = [];
  page.on('pageerror', (error: Error) => pageErrors.push(error));

  const formSection = backend.formEngine.elementsBasicFormSection('link_1');
  await formSection.locator('.form-wizards-item-aside--field-control').first().click();

  // link_1 holds an external URL, so the link browser opens on that tab. Its
  // submit handler is bound by a module that loads after the document itself.
  const modalFrame = page.frameLocator('.t3js-modal-iframe');
  const urlInput = modalFrame.locator('#lurl');
  await expect(urlInput).toBeVisible();
  const linkBrowserFrame = await (await page.locator('.t3js-modal-iframe').elementHandle())?.contentFrame();
  await linkBrowserFrame?.waitForLoadState('networkidle');
  await urlInput.fill('https://typo3.org/community');
  await modalFrame.locator('#lurlform input[type="submit"]').click();

  await expect(page.locator('.t3js-modal-iframe')).not.toBeAttached();
  await expect(modal.element).toHaveCount(1);
  await expect(modal.header).toContainText('Refresh required');

  await modal.click({ name: 'cancel' });
  await expect(modal.element).toHaveCount(0);
  expect(pageErrors).toEqual([]);
});
