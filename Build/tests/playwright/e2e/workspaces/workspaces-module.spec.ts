import { test, expect } from '../../fixtures/setup-fixtures';
import { PageWizard } from '../../fixtures/page-wizard';

test.describe.serial('Workspace Module', () => {
  let testPageTitle: string;
  let modifiedPageTitle: string;

  test('Create test page in LIVE workspace', async ({ page, backend, workspace }) => {
    testPageTitle = `Workspace Test ${backend.getUnixTimestamp()}`;
    modifiedPageTitle = `${testPageTitle} modified`;

    await page.goto('module/web/layout');
    await workspace.ensureLiveWorkspace();

    await backend.pageTree.isReady();
    await backend.pageTree.dragNewPageTo(backend.pageTree.root);
    await PageWizard.createDefaultPageAfterDrag(backend.modal, testPageTitle);
    await backend.pageTree.refresh();
    await backend.pageTree.open(testPageTitle);
  });

  test('Switch to workspace and verify indicator', async ({ page, workspace }) => {
    await page.goto('module/web/layout');

    await test.step('Verify LIVE workspace is active', async () => {
      await workspace.expectWorkspaceToBe('LIVE');
      await workspace.expectDropdownSelectionToBe('LIVE');
      await workspace.closeDropdown();
    });

    await test.step('Switch to Test Workspace', async () => {
      await workspace.switchTo('Test Workspace');
      await workspace.expectWorkspaceToBe('Test Workspace');
      await workspace.expectDropdownSelectionToBe('Test Workspace');
    });
  });

  test('Edit page title in workspace', async ({ page, backend, workspace }) => {
    await backend.gotoModule('web_layout');
    await backend.pageTree.open(testPageTitle);

    await test.step('Rename page via editable page title', async () => {
      const editablePageTitle = backend.contentFrame.locator('typo3-backend-editable-page-title');
      await expect(editablePageTitle).toBeAttached({ timeout: 10000 });

      // Click edit button
      await editablePageTitle.evaluate((el: Element) => {
        el.shadowRoot?.querySelector<HTMLElement>('[data-action="edit"]')?.click();
      });

      // Wait for input and fill new title
      await page.waitForTimeout(300);
      await editablePageTitle.evaluate((el: Element, title: string) => {
        const input = el.shadowRoot?.querySelector('input');
        if (input) {
          input.value = title;
        }
      }, modifiedPageTitle);

      // Click save button
      await editablePageTitle.evaluate((el: Element) => {
        el.shadowRoot?.querySelector<HTMLElement>('[data-action="save"]')?.click();
      });

      await page.waitForLoadState('networkidle');
    });

    await test.step('Verify change in Workspaces module', async () => {
      await backend.gotoModule('workspaces_publish');
      await backend.pageTree.open(modifiedPageTitle);

      await workspace.expectIndicatorToShow('Test Workspace');
      await expect(backend.contentFrame.locator('#workspace-panel')).toContainText(modifiedPageTitle);
    });
  });

  test('Stage buttons of the preview stay within a narrow viewport', async ({ page, backend }) => {
    await backend.gotoModule('page_preview');
    await backend.pageTree.open(modifiedPageTitle);
    const previewUrl = await backend.contentFrame.locator('a[href*="/workspace/preview-control"]').first().getAttribute('href');

    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto(previewUrl);
    const stageButtons = page.locator('.t3js-stage-buttons .btn');
    await expect(stageButtons).toHaveCount(3);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });

  test('Notice of a page created in the workspace stays within a narrow viewport', async ({ page, backend }) => {
    const newPageTitle = `Workspace New Page ${backend.getUnixTimestamp()}`;
    await backend.gotoModule('web_layout');
    await backend.pageTree.isReady();
    await backend.pageTree.dragNewPageTo(backend.pageTree.tree.locator('.node', { hasText: 'styleguide TCA demo' }));
    await PageWizard.createDefaultPageAfterDrag(backend.modal, newPageTitle);

    await backend.gotoModule('page_preview');
    await backend.pageTree.open('styleguide TCA demo', newPageTitle);
    const previewUrl = await backend.contentFrame.locator('a[href*="/workspace/preview-control"]').first().getAttribute('href');

    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto(previewUrl);
    const notice = page.locator('.typo3-workspace-topbar-action-mode > span');
    await expect(notice).toContainText('has no live counterpart');

    const box = await notice.boundingBox();
    expect(box!.x + box!.width).toBeLessThanOrEqual(360);
    expect(await notice.evaluate((element: HTMLElement) => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(0);
  });

  test('Publish changes via mass action', async ({ page, backend }) => {
    await backend.gotoModule('workspaces_publish');
    await backend.pageTree.open(modifiedPageTitle);

    await test.step('Select and confirm mass publish', async () => {
      const massActionSelect = backend.contentFrame.locator('select[name=mass-action]');
      await expect(massActionSelect).toBeVisible();
      await massActionSelect.selectOption('Publish');

      const modal = page.locator('typo3-backend-modal[modaltitle="Prepare to start mass action"] > dialog');
      await expect(modal).toBeVisible();
      await modal.locator('button', { hasText: 'Publish' }).click();
      await expect(modal).not.toBeVisible();
    });

    await test.step('Verify changes published', async () => {
      await expect(backend.contentFrame.locator('#workspace-panel')).not.toContainText(modifiedPageTitle);
    });
  });
});
