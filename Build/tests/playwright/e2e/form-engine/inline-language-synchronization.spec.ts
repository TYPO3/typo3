import { test, expect } from '../../fixtures/setup-fixtures';
import { BackendPage } from '../../fixtures/backend-page';
import type { Locator, Page } from '@playwright/test';

// The tests switch the localization state of the same translated records and
// save them, so they must not run in parallel.
test.describe.configure({ mode: 'serial' });

interface SynchronizedRelationField {
  pageName: string;
  tableName: string;
  fieldName: string;
  tab: string;
  // Fields of a child record, which belong to the translation and stay editable
  childFields: string[];
}

// The visible input of a text field, either editable or rendered read-only
function textField(column: string): string {
  return `input[data-formengine-input-name$="[${column}]"], input[type="text"][name$="[${column}]"]`;
}

const synchronizedRelationFields: SynchronizedRelationField[] = [
  {
    pageName: 'inline 1n',
    tableName: 'tx_styleguide_inline_1n',
    fieldName: 'inline_3',
    tab: 'inline_3',
    childFields: [textField('input_1')],
  },
  {
    pageName: 'file',
    tableName: 'tx_styleguide_file',
    fieldName: 'file_4',
    tab: 'media',
    childFields: [
      textField('link'),
      // Checkbox to override the placeholder taken from the file metadata
      'input[type="checkbox"][name^="control[active][sys_file_reference]"][name$="[alternative]"]',
    ],
  },
];

// Every control that adds, removes, hides or reorders a relation
const modifyingControls = [
  'button[data-type="newRecord"]',
  '.t3js-element-browser',
  '.t3js-drag-uploader',
  '.t3js-online-media-add-btn',
  '.t3js-synchronizelocalize-button',
  '.t3js-editform-delete-inline-record',
  '.t3js-toggle-visibility-button',
  '[data-action="sort"]',
].join(', ');

const createControls = 'button[data-type="newRecord"], .t3js-element-browser';

async function showAllLanguages(backend: BackendPage): Promise<void> {
  const dropdown = backend.contentFrame.locator('.module-docheader-navigation button.dropdown-toggle');
  await dropdown.click();
  const menu = backend.contentFrame.locator('.module-docheader-navigation .dropdown-menu');
  await expect(menu).toBeVisible();
  // The toggle item offers "Deselect all" instead once every language is shown
  const checkAll = menu.locator('[aria-label="Select all available languages"]');
  if (await checkAll.count() === 0) {
    await dropdown.click();
    return;
  }
  const moduleResponse = backend.waitForModuleResponse();
  await checkAll.click();
  await moduleResponse;
}

async function openTranslatedRecord(backend: BackendPage, field: SynchronizedRelationField): Promise<void> {
  await backend.gotoModule('records');
  await backend.pageTree.open('styleguide TCA demo', field.pageName);
  await showAllLanguages(backend);

  const formEngineReady = await backend.formEngine.formEngineLoaded();
  await backend.contentFrame
    .locator(`#recordlist-${field.tableName} tr[data-l10nparent]:not([data-l10nparent="0"]) a[aria-label="Edit record"]`)
    .first()
    .click();
  await formEngineReady();
  await openTab(backend, field);
}

async function openTab(backend: BackendPage, field: SynchronizedRelationField): Promise<void> {
  await backend.contentFrame.getByRole('tab', { name: field.tab, exact: true }).click();
}

function relationField(backend: BackendPage, field: SynchronizedRelationField): Locator {
  return backend.contentFrame.locator(`typo3-formengine-container-inline[data-form-field$="[${field.fieldName}]"]`);
}

function stateRadio(backend: BackendPage, field: SynchronizedRelationField, state: string): Locator {
  return relationField(backend, field).locator(`.t3js-l10n-state-container input[type="radio"][value="${state}"]`);
}

/**
 * Selecting another localization state of a relation field saves and reloads
 * the record after a confirmation, as the relations need to be re-rendered.
 */
async function selectState(backend: BackendPage, page: Page, field: SynchronizedRelationField, state: string): Promise<void> {
  const radio = stateRadio(backend, field, state);
  if (await radio.isChecked()) {
    return;
  }
  const dialog = page.locator('typo3-backend-modal > dialog');
  const formEngineReady = await backend.formEngine.formEngineLoaded();
  await radio.click();
  await expect(dialog).toBeVisible();
  await backend.modal.click({ name: 'ok' });
  await formEngineReady();
  await openTab(backend, field);
  await expect(stateRadio(backend, field, state)).toBeChecked();
}

/**
 * Expands the first child record. Its fields are loaded on demand if the child
 * was collapsed when the record was opened.
 */
async function expandFirstChildOnDemand(backend: BackendPage, page: Page, field: SynchronizedRelationField): Promise<Locator> {
  const child = relationField(backend, field).locator('.form-irre-object').first();
  if (!await child.evaluate((element) => element.classList.contains('t3js-not-loaded'))) {
    const collapseResponse = page.waitForResponse((response) => response.url().includes('expandcollapse'));
    await child.locator('.panel-button').first().click();
    await collapseResponse;
    await openTranslatedRecord(backend, field);
  }
  await expect(child).toHaveClass(/\bt3js-not-loaded\b/);
  await child.locator('.panel-button').first().click();
  await expect(child.locator('.panel-collapse.show')).toBeVisible();
  return child;
}

/**
 * Clicks another localization state and closes the confirmation without
 * reloading the record, by "Keep editing" or by pressing Escape.
 */
async function cancelStateChange(backend: BackendPage, page: Page, field: SynchronizedRelationField, state: string, closeBy: 'cancel' | 'escape'): Promise<void> {
  const dialog = page.locator('typo3-backend-modal > dialog');
  // Marks the rendered document, a reload would remove the marker
  await backend.contentFrame.locator('body').evaluate((body) => body.dataset.e2eNotReloaded = 'true');
  await stateRadio(backend, field, state).click();
  await expect(dialog).toBeVisible();
  if (closeBy === 'cancel') {
    await backend.modal.click({ name: 'cancel' });
  } else {
    // Escape is handled by the dialog once it has the focus
    await expect(backend.modal.footer.locator('button[name="cancel"]')).toBeFocused();
    await page.keyboard.press('Escape');
  }
  await expect(dialog).not.toBeVisible();
  await expect(backend.contentFrame.locator('body')).toHaveAttribute('data-e2e-not-reloaded', 'true');
}

for (const field of synchronizedRelationFields) {
  test(`${field.tableName}.${field.fieldName} synchronized with the default language offers no controls to modify relations`, async ({ backend, page }) => {
    await openTranslatedRecord(backend, field);
    await selectState(backend, page, field, 'parent');

    await expect(relationField(backend, field).locator(modifyingControls).filter({ visible: true })).toHaveCount(0);
  });

  test(`${field.tableName}.${field.fieldName} with a custom value offers controls to modify relations`, async ({ backend, page }) => {
    await openTranslatedRecord(backend, field);
    await selectState(backend, page, field, 'custom');

    await expect(relationField(backend, field).locator(createControls).filter({ visible: true }).first()).toBeVisible();

    await selectState(backend, page, field, 'parent');

    await expect(relationField(backend, field).locator(modifyingControls).filter({ visible: true })).toHaveCount(0);
  });

  test(`${field.tableName}.${field.fieldName} synchronized with the default language keeps the fields of child records editable`, async ({ backend, page }) => {
    await openTranslatedRecord(backend, field);
    await selectState(backend, page, field, 'parent');

    const child = await expandFirstChildOnDemand(backend, page, field);

    for (const childField of field.childFields) {
      await expect(child.locator(childField).first()).toBeEnabled();
    }
    await expect(relationField(backend, field).locator(modifyingControls).filter({ visible: true })).toHaveCount(0);
  });

  test(`${field.tableName}.${field.fieldName} keeps the localization state when the change is cancelled`, async ({ backend, page }) => {
    await openTranslatedRecord(backend, field);
    await selectState(backend, page, field, 'parent');

    await cancelStateChange(backend, page, field, 'custom', 'cancel');

    await expect(stateRadio(backend, field, 'parent')).toBeChecked();
    await expect(stateRadio(backend, field, 'custom')).not.toBeChecked();
    await expect(relationField(backend, field).locator(modifyingControls).filter({ visible: true })).toHaveCount(0);

    await selectState(backend, page, field, 'custom');

    await cancelStateChange(backend, page, field, 'parent', 'cancel');

    await expect(stateRadio(backend, field, 'custom')).toBeChecked();
    await expect(stateRadio(backend, field, 'parent')).not.toBeChecked();
    await expect(relationField(backend, field).locator(createControls).filter({ visible: true }).first()).toBeVisible();

    await cancelStateChange(backend, page, field, 'parent', 'escape');

    await expect(stateRadio(backend, field, 'custom')).toBeChecked();
    await expect(stateRadio(backend, field, 'parent')).not.toBeChecked();
  });
}
