import { test, expect } from '../../fixtures/setup-fixtures';
import { BackendPage } from '../../fixtures/backend-page';

const dataTable = 'table[data-table="tx_styleguide_displaycond"]';
const docHeaderNav = '.module-docheader-navigation';
const docHeaderButtons = '.module-docheader-buttons';

test.describe('Database record list filtering', () => {
  test.beforeEach(async ({ backend }) => {
    await backend.gotoModule('records');
    await backend.pageTree.open('styleguide TCA demo', 'displaycond');

    const menu = backend.contentFrame.locator(`${docHeaderNav} .dropdown-menu`);
    const selectedTranslations = menu.locator('a[data-dropdowntoggle-status="active"]');
    const selectedCount = await selectedTranslations.count();
    if (selectedCount === 1) {
      await openLanguageDropdown(backend);
      const moduleResponse = backend.waitForModuleResponse();
      await selectedTranslations.click();
      await moduleResponse;
    } else if (selectedCount > 1) {
      // The bulk action only offers "Uncheck all" when every language is selected.
      if (await menu.getByText('Uncheck all').count() === 0) {
        await toggleAllLanguages(backend, true);
      }
      await toggleAllLanguages(backend, false);
    }
  });

  test('record list can be filtered by language', async ({ backend }) => {
    const contentFrame = backend.contentFrame;

    await openLanguageDropdown(backend);
    await expect(contentFrame.locator(
      `${docHeaderNav} .dropdown-menu [data-dropdowntoggle-status="active"][title*="Default language is always shown"]`,
    )).toBeAttached();
    // Close dropdown
    await contentFrame.locator(`${docHeaderNav} button.dropdown-toggle`).click();
    await checkRowVisibility(backend, ['1'], ['2', '3', '4', '5']);

    await selectLanguageInDropdown(backend, 'styleguide demo language german');
    await checkRowVisibility(backend, ['1', '3'], ['2', '4', '5']);

    await selectLanguageInDropdown(backend, 'styleguide demo language danish');
    await checkRowVisibility(backend, ['1', '3', '2'], ['4', '5']);

    await toggleAllLanguages(backend, true);
    await checkRowVisibility(backend, ['1', '2', '3', '4', '5']);

    await toggleAllLanguages(backend, false);
    await checkRowVisibility(backend, ['1'], ['2', '3', '4', '5']);
  });

  test('search keeps language filter', async ({ backend }) => {
    const contentFrame = backend.contentFrame;

    // Apply language filter first; selecting an extra language navigates the
    // module which would dismiss a previously-toggled search bar.
    await selectLanguageInDropdown(backend, 'styleguide demo language danish');

    await search(backend, '2');

    await expect(contentFrame.locator('.module-docheader .icon-flags-dk')).toBeAttached();
    await checkRowVisibility(backend, ['1', '2'], ['3', '4', '5']);
  });

  // The styleguide displaycond records are uid 1 (default language), uid 3 and uid 4
  // (connected translations of uid 1) plus uid 2 and uid 5 (free mode translations
  // without a parent). All of them carry the same "lipsum" texts, so they can only be
  // told apart by their uid.
  test('search lists connected translations below their parent', async ({ backend }) => {
    await selectLanguageInDropdown(backend, 'styleguide demo language german');
    await search(backend, 'lipsum');

    // The german translation is a record of its own in the database, but is listed
    // as a child of the default language record it belongs to.
    await checkRows(backend, [
      { uid: '1', l10nparent: '0' },
      { uid: '3', l10nparent: '1' },
    ]);
  });

  test('search finds a record by the content of its translation', async ({ backend }) => {
    await selectLanguageInDropdown(backend, 'styleguide demo language german');
    // Only the german translation (uid 3) matches, its default language record does not.
    await search(backend, '3');

    await checkRows(backend, [
      { uid: '1', l10nparent: '0' },
      { uid: '3', l10nparent: '1' },
    ]);
  });
});

async function search(backend: BackendPage, searchTerm: string): Promise<void> {
  const contentFrame = backend.contentFrame;
  // Selecting a language navigates the module and dismisses the search bar,
  // so the search bar is toggled after the language filter has been applied.
  await contentFrame.locator(`${docHeaderButtons} button.dropdown-toggle`).first().click();
  await contentFrame.locator(`${docHeaderButtons} .dropdown-menu [title="Show search"]`).click({ force: true });

  await contentFrame.locator('[name="searchTerm"]').fill(searchTerm);
  const moduleResponse = backend.waitForModuleResponse();
  await contentFrame.locator('.recordsearchbox-container button[name="search"]').click();
  await moduleResponse;
}

async function checkRows(backend: BackendPage, expectedRows: { uid: string, l10nparent: string }[]): Promise<void> {
  const rows = backend.contentFrame.locator(`${dataTable} tbody tr[data-uid]`);
  await expect(rows).toHaveCount(expectedRows.length);
  for (const [index, expectedRow] of expectedRows.entries()) {
    await expect(rows.nth(index)).toHaveAttribute('data-uid', expectedRow.uid);
    await expect(rows.nth(index)).toHaveAttribute('data-l10nparent', expectedRow.l10nparent);
  }
}

async function openLanguageDropdown(backend: BackendPage): Promise<void> {
  await backend.contentFrame.locator(`${docHeaderNav} button.dropdown-toggle`).click();
}

async function toggleAllLanguages(backend: BackendPage, check: boolean): Promise<void> {
  const contentFrame = backend.contentFrame;
  await openLanguageDropdown(backend);
  const moduleResponse = backend.waitForModuleResponse();
  await contentFrame.locator(`${docHeaderNav} .dropdown-menu`)
    .getByText(check ? 'Check all' : 'Uncheck all')
    .click({ force: true });
  await moduleResponse;
}

async function selectLanguageInDropdown(backend: BackendPage, languageName: string): Promise<void> {
  const contentFrame = backend.contentFrame;
  await openLanguageDropdown(backend);
  const moduleResponse = backend.waitForModuleResponse();
  await contentFrame.locator(`${docHeaderNav} .dropdown-menu`)
    .getByText(languageName)
    .click({ force: true });
  await moduleResponse;
}

async function checkRowVisibility(backend: BackendPage, mustSee: string[], mustNotSee: string[] = []): Promise<void> {
  const table = backend.contentFrame.locator(dataTable);
  await expect(table).toBeVisible();
  for (const value of mustSee) {
    await expect(table).toContainText(value);
  }
  for (const value of mustNotSee) {
    await expect(table).not.toContainText(value);
  }
}
