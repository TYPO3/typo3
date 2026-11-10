import { test, expect } from '../../fixtures/setup-fixtures';
import { openStyleguideTcaEditor } from '../../helper/form-engine-elements';

test.beforeEach(async ({ backend }) => {
  await openStyleguideTcaEditor(backend, { pageName: 'elements rte', listId: 'tx_styleguide_elements_rte' });
});

test('link browser scrolls the linked page into view when the link is edited', async ({ backend, page }) => {
  const field = backend.formEngine.elementsBasicFormSection('rte_2');
  const editable = field.locator('.ck-editor__editable[contenteditable="true"]');
  await expect(editable).toBeVisible({ timeout: 30000 });

  await editable.click();
  await editable.press('ControlOrMeta+a');
  await editable.press('Delete');
  await editable.pressSequentially('page link');
  await editable.press('ControlOrMeta+a');
  await field.getByRole('button', { name: 'Link', exact: true }).click();

  await expect(page.locator('.t3js-modal-iframe')).toBeAttached();
  let modalFrame = page.frameLocator('.t3js-modal-iframe');
  let tree = modalFrame.locator('typo3-backend-component-page-browser-tree');
  const styleguideNode = tree.locator('[aria-level="2"]', {
    has: page.locator('.node-contentlabel', { hasText: /^styleguide TCA demo$/ })
  });
  await expect(styleguideNode).toBeVisible();
  if (await styleguideNode.locator('.node-toggle [identifier="actions-chevron-end"]').count() === 1) {
    await styleguideNode.locator('.node-toggle').click();
  }
  const targetNode = tree.locator('[role="treeitem"]', { hasText: /^\s*valuesdefault\s*$/ });
  await targetNode.hover();
  await targetNode.locator('.node-action').click();
  await expect(page.locator('.t3js-modal-iframe')).not.toBeAttached();

  await editable.locator('a', { hasText: 'page link' }).click();
  await backend.contentFrame.getByRole('button', { name: 'Edit link', exact: true }).click();
  await expect(page.locator('.t3js-modal-iframe')).toBeAttached();
  modalFrame = page.frameLocator('.t3js-modal-iframe');
  tree = modalFrame.locator('typo3-backend-component-page-browser-tree');

  const selectedNodes = tree.locator('[role="treeitem"].node-selected');
  await expect(selectedNodes).toHaveCount(1);
  await expect(selectedNodes).toHaveText(/^\s*valuesdefault\s*$/);
  await expect(selectedNodes).toBeInViewport();
});
