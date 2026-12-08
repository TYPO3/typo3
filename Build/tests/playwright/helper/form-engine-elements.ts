import { BackendPage } from '../fixtures/backend-page';

export type StyleguideTcaEditorOptions = {
  // page tree label, e.g. 'elements basic'
  pageName: string;
  // recordlist id suffix, e.g. 'tx_styleguide_elements_basic'
  listId: string;
  // optional tab to click after the form loaded
  tab?: string;
};

const editParameters = new Map<string, string>();

/**
 * Find the first record in the given styleguide record list once per worker.
 * Open its editor directly on subsequent calls and optionally switch to a tab.
 */
export async function openStyleguideTcaEditor(backend: BackendPage, options: StyleguideTcaEditorOptions): Promise<void> {
  const editParameter = editParameters.get(options.listId);
  if (editParameter !== undefined) {
    await backend.gotoRecordEditor(editParameter);
  } else {
    await backend.gotoModule('records');
    await backend.pageTree.open('styleguide TCA demo', options.pageName);

    const editLink = backend.contentFrame.locator(`#recordlist-${options.listId} a[aria-label="Edit record"]`).first();
    const url = await editLink.evaluate((link: HTMLAnchorElement) => link.href);
    const parameter = [...new URL(url).searchParams].find(([name, value]) =>
      name.startsWith(`edit[${options.listId}][`) && value === 'edit'
    );
    if (parameter === undefined) {
      throw new Error(`Missing edit parameter for ${options.listId} in the Records module`);
    }
    editParameters.set(options.listId, parameter[0]);

    const formEngineReady = await backend.formEngine.formEngineLoaded();
    await editLink.click();
    await formEngineReady();
  }

  if (options.tab !== undefined) {
    // `exact: true` so tab name `input` does not also match `inputDateTime`.
    await backend.contentFrame.getByRole('tab', { name: options.tab, exact: true }).click();
  }
}

/**
 * Convenience wrapper for the elements_basic record. `tab` is optional;
 * pass it when a spec exercises a single tab, omit it when each test
 * picks its own tab.
 */
export async function openElementsBasicEditor(backend: BackendPage, tab?: string): Promise<void> {
  await openStyleguideTcaEditor(backend, {
    pageName: 'elements basic',
    listId: 'tx_styleguide_elements_basic',
    tab,
  });
}

/**
 * Convenience wrapper for the elements_rte record.
 */
export async function openElementsRteEditor(backend: BackendPage, tab?: string): Promise<void> {
  await openStyleguideTcaEditor(backend, {
    pageName: 'elements rte',
    listId: 'tx_styleguide_elements_rte',
    tab,
  });
}
