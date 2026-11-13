import { test, expect } from '../../fixtures/setup-fixtures';
import { setUserTsConfig } from '../../helper/user-tsconfig';

test.describe.serial('Page tree context menu delete without confirmation', () => {
  test('deletes the page right away if the delete confirmation is disabled', async ({ page, backend }) => {
    // alertPopups bit 4 (delete confirmation) is not set
    await setUserTsConfig(page, backend, 2, 'options.alertPopups = 248');
    try {
      await backend.gotoModule('records');
      const targetNode = await backend.pageTree.open('styleguide TCA demo', 'inline usecombination');
      const treeNodes = page.locator('#typo3-pagetree-tree .nodes-list');
      await targetNode.click({ button: 'right' });
      await page.locator('typo3-backend-context-menu button[data-contextmenu-id="root_delete"]').click();

      await backend.pageTree.isReady();
      await expect(page.locator('typo3-backend-modal > dialog')).toHaveCount(0);
      await expect(treeNodes.locator('[role="treeitem"]', { hasText: /^\s*inline usecombination\s*$/ })).not.toBeVisible();
    } finally {
      await setUserTsConfig(page, backend, 2, '');
    }
  });
});
