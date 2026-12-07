import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '../../fixtures/setup-fixtures';
import type { Locator, Page } from '@playwright/test';

// The form definition with uid 1 is provided by BackendEnvironment.csv
const formEditorUrl = 'module/form/editor?formPersistenceIdentifier=1';
const pagePath = 'stageAccessibility/page-1/';

async function stageOrder(stage: Locator): Promise<string[]> {
  const paths = await stage.locator('[data-element-identifier-path]').evaluateAll(
    (elements) => elements.map((element) => element.getAttribute('data-element-identifier-path') ?? '')
  );
  return paths.filter((path) => path.startsWith(pagePath)).map((path) => path.substring(pagePath.length));
}

async function insertTextElement(page: Page): Promise<void> {
  const wizard = page.locator('typo3-backend-modal > dialog typo3-backend-new-record-wizard');
  await expect(wizard).toBeVisible();
  await wizard.evaluate((element: HTMLElement) => {
    element.querySelector<HTMLElement>('[data-identifier="Text"], [data-identifier$="_Text"]').click();
  });
}

test.describe('form editor stage', () => {
  test.beforeEach(async ({ page, backend }) => {
    await page.goto(formEditorUrl);
    await expect(
      backend.contentFrame.locator('[data-identifier="stageArea"] typo3-form-form-element-stage-item').first()
    ).toBeVisible();
  });

  test('stage elements pass the accessibility scan', async ({ page }) => {
    const accessibilityScanResults = await new AxeBuilder({ page })
      .include(['#typo3-contentIframe', '[data-identifier="stageArea"]'])
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
      .disableRules(['color-contrast'])
      .analyze();
    expect(accessibilityScanResults.violations).toEqual([]);
  });

  test('stage elements are labelled groups', async ({ backend }) => {
    const element = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/text-1"]');
    await expect(element).toHaveAttribute('role', 'group');
    await expect(element).toHaveAccessibleName('Name (Text)');
  });

  test('edit button selects the element', async ({ backend }) => {
    const element = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/fieldset-1/text-2"]');
    await expect(element).not.toHaveClass(/\bselected\b/);

    await element.getByRole('button', { name: 'Edit' }).click();

    await expect(element).toHaveClass(/\bselected\b/);
  });

  test('edit button is operable by keyboard', async ({ backend }) => {
    const element = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/text-1"]');
    await expect(element).not.toHaveClass(/\bselected\b/);

    await element.getByRole('button', { name: 'Edit' }).press('Enter');

    await expect(element).toHaveClass(/\bselected\b/);
  });

  test('other toolbar buttons keep their own keyboard action', async ({ page, backend }) => {
    const element = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/text-1"]');

    await element.getByRole('link', { name: 'Remove' }).press('Enter');

    const dialog = page.locator('typo3-backend-modal > dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('.t3js-modal-title')).toContainText('Remove element?');
  });

  test('new element is inserted after the element whose toolbar was clicked', async ({ page, backend }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    const stage = backend.contentFrame.locator('[data-identifier="stageArea"]');

    await stage.locator(`[data-element-identifier-path="${pagePath}text-1"]`)
      .getByRole('link', { name: 'Create new element after' }).click();
    await insertTextElement(page);

    await expect.poll(() => stageOrder(stage)).toEqual(['text-1', 'text-3', 'fieldset-1', 'fieldset-1/text-2']);
    expect(pageErrors).toEqual([]);
  });

  test('new element is inserted before the clicked element while another one is selected', async ({ page, backend }) => {
    const stage = backend.contentFrame.locator('[data-identifier="stageArea"]');
    await stage.locator(`[data-element-identifier-path="${pagePath}fieldset-1/text-2"]`)
      .getByRole('button', { name: 'Edit' }).click();
    const inspector = backend.contentFrame.locator('[data-identifier="inspectorSection"]');
    if (await inspector.evaluate((element) => element.matches(':modal'))) {
      await page.keyboard.press('Escape');
      await expect.poll(() => inspector.evaluate((element) => element.matches(':modal'))).toBe(false);
    }

    await stage.locator(`[data-element-identifier-path="${pagePath}text-1"]`)
      .getByRole('link', { name: 'Create new element before' }).click();
    await insertTextElement(page);

    await expect.poll(() => stageOrder(stage)).toEqual(['text-3', 'text-1', 'fieldset-1', 'fieldset-1/text-2']);
  });
});
