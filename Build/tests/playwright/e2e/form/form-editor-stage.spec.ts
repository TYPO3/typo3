import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '../../fixtures/setup-fixtures';
import type { BackendPage } from '../../fixtures/backend-page';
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

async function dockInspector(page: Page, backend: BackendPage): Promise<void> {
  await page.setViewportSize({ width: 1280, height: 480 });
  await page.evaluate(() => {
    document.querySelector<HTMLElement & { collapseNavigation(): void }>('typo3-backend-content-navigation')?.collapseNavigation();
  });
  await expect.poll(() => backend.contentFrame.locator('html').evaluate(() => window.innerWidth)).toBeGreaterThanOrEqual(950);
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

  test('inserted element is scrolled into view and its label field is focused', async ({ page, backend }) => {
    await dockInspector(page, backend);
    const lastElement = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/fieldset-1/text-2"]');
    await lastElement.getByRole('button', { name: 'Edit' }).click();
    await lastElement.evaluate((element) => element.scrollIntoView({ block: 'end' }));

    await lastElement.getByTitle('Create new element after').click();
    await page.getByRole('dialog').locator('button[data-identifier="Text"]').click();

    const insertedElement = backend.contentFrame.locator('[data-element-identifier-path="stageAccessibility/page-1/fieldset-1/text-3"]');
    await expect(insertedElement).toHaveClass(/\bselected\b/);
    await expect(page.getByRole('dialog')).toBeHidden();
    const labelField = backend.contentFrame.locator('[data-identifier="inspectorSection"]').getByRole('textbox', { name: 'Label' });
    await expect(labelField).toBeFocused();
    await expect(insertedElement).toBeInViewport({ ratio: 1 });

    await page.keyboard.type('Company');
    await expect(labelField).toHaveValue('Company');
  });

  test('rich text label of an inserted element is focused', async ({ page, backend }) => {
    await dockInspector(page, backend);

    await backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-1"]`)
      .getByTitle('Create new element after').click();
    await page.getByRole('dialog').locator('button[data-identifier="Checkbox"]').click();

    const labelField = backend.contentFrame.locator('[data-identifier="inspectorSection"] .ck-editor__editable').first();
    await expect(labelField).toBeFocused();
    await page.keyboard.type('Accept terms');
    await expect(labelField).toHaveText('Accept terms');
    await expect(
      backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}checkbox-1"]`)
    ).toContainText('Accept terms');
  });

  test('inserted element is focused on the stage where the inspector is not docked', async ({ page, backend }) => {
    await page.setViewportSize({ width: 800, height: 600 });

    await backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-1"]`)
      .getByTitle('Create new element after').press('Enter');
    await insertTextElement(page);

    await expect(backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-3"]`)).toBeFocused();
  });

  test('inserted element is not covered by the document header', async ({ page, backend }) => {
    await dockInspector(page, backend);
    // The form has to be long enough to keep its scroll position when the stage is rendered again
    for (const identifier of ['text-3', 'text-4']) {
      await backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-1"]`)
        .getByTitle('Create new element after').click();
      await insertTextElement(page);
      await expect(page.locator('typo3-backend-modal')).toHaveCount(0);
      await expect(backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}${identifier}"]`)).toBeVisible();
    }
    const docHeader = backend.contentFrame.locator('.module-docheader-wrapper');
    const docHeaderBottom = await docHeader.evaluate((element) => element.getBoundingClientRect().bottom);
    const referenceElement = backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-3"]`);
    await referenceElement.evaluate((element, top) => {
      window.scrollBy({ top: element.getBoundingClientRect().top - top + 20, behavior: 'instant' });
    }, docHeaderBottom);
    expect(await referenceElement.evaluate((element) => element.getBoundingClientRect().top)).toBeLessThan(docHeaderBottom);

    await referenceElement.getByTitle('Create new element before').evaluate((element: HTMLElement) => element.click());
    await insertTextElement(page);

    await expect(page.locator('typo3-backend-modal')).toHaveCount(0);
    const insertedElement = backend.contentFrame.locator(`[data-element-identifier-path="${pagePath}text-5"]`);
    await expect.poll(
      () => insertedElement.evaluate((element) => Math.ceil(element.getBoundingClientRect().top))
    ).toBeGreaterThanOrEqual(Math.floor(docHeaderBottom));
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
