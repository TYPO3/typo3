import { test, expect } from '../../fixtures/setup-fixtures';
import { PageWizard } from '../../fixtures/page-wizard';
import type { Locator } from '@playwright/test';
import type { BackendPage } from '../../fixtures/backend-page';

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

async function createPage(backend: BackendPage, target: Locator, title: string): Promise<Locator> {
  await backend.pageTree.dragNewPageTo(target);
  await PageWizard.createDefaultPageAfterDrag(backend.modal, title);
  await backend.pageTree.refresh();
  return backend.pageTree.tree.locator('[role="treeitem"]', { hasText: title });
}

async function dropIntoIndentationBelow(node: Locator, draggedNode: Locator = node): Promise<void> {
  // Bottom edge of the 32px high node, left of its indentation
  await draggedNode.dragTo(node, {
    targetPosition: { x: 4, y: 30 }
  });
}

async function confirmMove(backend: BackendPage, modal: Locator): Promise<void> {
  // The reloaded content area selects and reveals its page in the tree again
  const contentReloaded = await backend.moduleLoaded('web_layout');
  await modal.locator('button[name="move"]').click();
  await contentReloaded();
  await backend.pageTree.isReady();
  await expect(backend.pageTree.tree.locator('.node-selected')).toBeVisible();
}

test.describe('Page tree drag and drop', () => {
  test('Move last child page after its parent page', async ({ backend, page }) => {
    const parentTitle = `Drag parent ${backend.getUnixTimestamp()}`;
    const childTitle = `Drag child ${backend.getUnixTimestamp()}`;

    await backend.gotoModule('web_layout');
    await backend.pageTree.isReady();
    const parentNode = await createPage(backend, backend.pageTree.root, parentTitle);
    await createPage(backend, parentNode, childTitle);
    const childNode = await backend.pageTree.open(parentTitle, childTitle);

    await dropIntoIndentationBelow(childNode);
    const modal = page.locator('typo3-backend-modal');
    await expect(modal).toContainText(`after "${parentTitle}"`);
    await confirmMove(backend, modal);
    await expect(childNode).toHaveAttribute('aria-level', '2');
    await backend.pageTree.dragDeletePage(childNode);
    await backend.pageTree.dragDeletePage(parentNode);
  });

  test('Move last child page with collapsed subpages after its parent page', async ({ backend, page }) => {
    const parentTitle = `Drag collapsed parent ${backend.getUnixTimestamp()}`;
    const childTitle = `Drag collapsed child ${backend.getUnixTimestamp()}`;
    const grandchildTitle = `Drag grandchild ${backend.getUnixTimestamp()}`;

    await backend.gotoModule('web_layout');
    await backend.pageTree.isReady();
    const parentNode = await createPage(backend, backend.pageTree.root, parentTitle);
    await createPage(backend, parentNode, childTitle);
    const childNode = await backend.pageTree.open(parentTitle, childTitle);
    const grandchildNode = await createPage(backend, childNode, grandchildTitle);
    if (await childNode.getAttribute('aria-expanded') === 'true') {
      await childNode.locator('.node-toggle').click();
    }
    await expect(childNode).toHaveAttribute('aria-expanded', 'false');

    await dropIntoIndentationBelow(childNode);
    const modal = page.locator('typo3-backend-modal');
    await expect(modal).toContainText(`after "${parentTitle}"`);
    await confirmMove(backend, modal);
    await expect(childNode).toHaveAttribute('aria-level', '2');

    await expect(grandchildNode).toBeVisible();
    await backend.pageTree.dragDeletePage(grandchildNode);
    await backend.pageTree.dragDeletePage(childNode);
    await backend.pageTree.dragDeletePage(parentNode);
  });

  test('Move last child page with expanded subpages after its parent page', async ({ backend, page }) => {
    const parentTitle = `Drag expanded parent ${backend.getUnixTimestamp()}`;
    const childTitle = `Drag expanded child ${backend.getUnixTimestamp()}`;
    const grandchildTitle = `Drag expanded grandchild ${backend.getUnixTimestamp()}`;

    await backend.gotoModule('web_layout');
    await backend.pageTree.isReady();
    const parentNode = await createPage(backend, backend.pageTree.root, parentTitle);
    await createPage(backend, parentNode, childTitle);
    const childNode = await backend.pageTree.open(parentTitle, childTitle);
    const grandchildNode = await createPage(backend, childNode, grandchildTitle);
    await backend.pageTree.open(parentTitle, childTitle, grandchildTitle);
    await expect(childNode).toHaveAttribute('aria-expanded', 'true');

    await dropIntoIndentationBelow(childNode);
    const modal = page.locator('typo3-backend-modal');
    await expect(modal).toContainText(`after "${parentTitle}"`);
    await confirmMove(backend, modal);
    await expect(childNode).toHaveAttribute('aria-level', '2');

    await expect(grandchildNode).toBeVisible();
    await backend.pageTree.dragDeletePage(grandchildNode);
    await backend.pageTree.dragDeletePage(childNode);
    await backend.pageTree.dragDeletePage(parentNode);
  });

  test('Move a child page after its parent page by dropping below the last sibling', async ({ backend, page }) => {
    const parentTitle = `Drag sibling parent ${backend.getUnixTimestamp()}`;
    const firstTitle = `Drag sibling A ${backend.getUnixTimestamp()}`;
    const secondTitle = `Drag sibling B ${backend.getUnixTimestamp()}`;

    await backend.gotoModule('web_layout');
    await backend.pageTree.isReady();
    const parentNode = await createPage(backend, backend.pageTree.root, parentTitle);
    await createPage(backend, parentNode, firstTitle);
    await backend.pageTree.open(parentTitle, firstTitle);
    await createPage(backend, parentNode, secondTitle);
    await backend.pageTree.open(parentTitle, secondTitle);

    const siblings = backend.pageTree.tree.locator('[role="treeitem"][aria-level="3"]', { hasText: /Drag sibling [AB]/ });
    await expect(siblings).toHaveCount(2);
    const lastSibling = siblings.and(backend.pageTree.tree.locator('[aria-posinset="2"]'));
    const draggedSibling = siblings.and(backend.pageTree.tree.locator('[aria-posinset="1"]'));
    const draggedTitle = (await draggedSibling.locator('.node-contentlabel').textContent()).trim();

    await dropIntoIndentationBelow(lastSibling, draggedSibling);
    const modal = page.locator('typo3-backend-modal');
    await expect(modal).toContainText(`after "${parentTitle}"`);
    await confirmMove(backend, modal);
    const movedNode = backend.pageTree.tree.locator('[role="treeitem"]', { hasText: draggedTitle });
    await expect(movedNode).toHaveAttribute('aria-level', '2');

    await expect(siblings).toHaveCount(1);

    await backend.pageTree.dragDeletePage(movedNode);
    await backend.pageTree.dragDeletePage(siblings);
    await backend.pageTree.dragDeletePage(parentNode);
  });
});
