import { test, expect } from '../../fixtures/setup-fixtures';
import { PageWizard } from '../../fixtures/page-wizard';

test.beforeEach(async ({ backend, page }) => {
  await page.goto('module/web/layout');
  await backend.pageTree.isReady();
});

test('Moving a page via drag and drop reloads the content area', async ({ backend, page }) => {
  const parentTitle = `Drag move parent ${backend.getUnixTimestamp()}`;
  const movedTitle = `Drag move page ${backend.getUnixTimestamp()}`;
  const targetTitle = `Drag move target ${backend.getUnixTimestamp()}`;

  await backend.pageTree.dragNewPageTo(backend.pageTree.root, 1);
  await PageWizard.createDefaultPageAfterDrag(backend.modal, parentTitle);
  await backend.pageTree.refresh();
  const parentNode = backend.pageTree.tree.locator('[role="treeitem"]', { hasText: parentTitle });

  await backend.pageTree.dragNewPageTo(parentNode, 1);
  await PageWizard.createDefaultPageAfterDrag(backend.modal, targetTitle);
  await backend.pageTree.isReady();
  await backend.pageTree.dragNewPageTo(parentNode, 1);
  await PageWizard.createDefaultPageAfterDrag(backend.modal, movedTitle);
  await backend.pageTree.isReady();

  await backend.gotoModule('records');
  await backend.pageTree.isReady();
  await backend.pageTree.open(parentTitle);
  await expect(backend.contentFrame.getByText(movedTitle, { exact: true })).toBeVisible();
  // Marks the loaded document, a reload of the content area drops the mark
  await page.frame({ name: 'list_frame' })!.evaluate((): void => { document.body.dataset.beforeMove = '1'; });

  const movedNode = backend.pageTree.tree.locator('[role="treeitem"]', { hasText: movedTitle });
  const targetNode = backend.pageTree.tree.locator('[role="treeitem"]', { hasText: targetTitle });
  await movedNode.dragTo(targetNode);
  await page.locator('typo3-backend-modal button[name="move"]').click();
  await backend.pageTree.isReady();

  await expect(backend.contentFrame.locator('body[data-before-move]')).toHaveCount(0);
  await expect(backend.contentFrame.getByText(targetTitle, { exact: true })).toBeVisible();
  await expect(backend.contentFrame.getByText(movedTitle, { exact: true })).not.toBeVisible();

  await backend.pageTree.dragDeletePage(parentNode);
});
