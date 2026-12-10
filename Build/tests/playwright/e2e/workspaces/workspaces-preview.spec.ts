import { test, expect } from '../../fixtures/setup-fixtures';
import type { Page } from '@playwright/test';
import type { BackendPage } from '../../fixtures/backend-page';
import type { Workspace } from '../../fixtures/workspace';
import { PageWizard } from '../../fixtures/page-wizard';

const liveViewSelector = '.t3js-workspace-view-live';
const workspaceViewSelector = '.t3js-workspace-view-workspace';

/**
 * Creates a page in LIVE and renames it in the workspace.
 */
async function modifyPageInWorkspace(
  page: Page,
  backend: BackendPage,
  workspace: Workspace,
  liveTitle: string,
  workspaceTitle: string
): Promise<void> {
  await page.goto('module/web/layout');
  await workspace.ensureLiveWorkspace();
  await backend.pageTree.isReady();
  await backend.pageTree.dragNewPageTo(await backend.pageTree.open('styleguide frontend demo'));
  await PageWizard.createDefaultPageAfterDrag(backend.modal, liveTitle);
  await backend.pageTree.refresh();

  await workspace.switchTo('Test Workspace');
  await workspace.expectWorkspaceToBe('Test Workspace');
  await backend.pageTree.open('styleguide frontend demo', liveTitle);

  const editablePageTitle = backend.contentFrame.locator('typo3-backend-editable-page-title');
  await editablePageTitle.locator('button[data-action="edit"]').click();
  await editablePageTitle.locator('input[name="newPageTitle"]').fill(workspaceTitle);
  await editablePageTitle.locator('button[data-action="save"]').click();
  await expect(editablePageTitle.getByRole('heading')).toHaveText(workspaceTitle);
}

/**
 * Creates a page in LIVE, renames it in the workspace and opens its preview.
 */
async function openPreviewOfPageModifiedInWorkspace(
  page: Page,
  backend: BackendPage,
  workspace: Workspace,
  liveTitle: string,
  workspaceTitle: string
): Promise<Page> {
  await modifyPageInWorkspace(page, backend, workspace, liveTitle, workspaceTitle);

  const previewPromise = page.waitForEvent('popup');
  await backend.contentFrame.getByRole('button', { name: 'View webpage' }).click();
  const preview = await previewPromise;
  await preview.waitForLoadState();

  // Both views are loaded at the same time when the preview opens. On SQLite,
  // resolving the page can then fail with "database is locked", so a view
  // showing that error is reloaded.
  // @todo Remove the reload once https://forge.typo3.org/issues/111429 is resolved.
  await expect(async () => {
    for (const view of [liveViewSelector, workspaceViewSelector]) {
      const content = await preview.locator(view).contentFrame().locator('body').textContent() ?? '';
      if (content.includes('database is locked')) {
        await preview.locator(view).evaluate((iframe: HTMLIFrameElement) => new Promise((resolve) => {
          iframe.addEventListener('load', resolve, { once: true });
          iframe.contentWindow?.location.reload();
        }));
      }
    }
    await expectViewsToShow(preview, liveTitle, workspaceTitle);
  }).toPass({ timeout: 20000 });

  return preview;
}

async function expectViewsToShow(preview: Page, liveTitle: string, workspaceTitle: string): Promise<void> {
  await expect(preview.locator(liveViewSelector).contentFrame().locator('h1')).toHaveText(liveTitle, { timeout: 2000 });
  await expect(preview.locator(workspaceViewSelector).contentFrame().locator('h1')).toHaveText(workspaceTitle, { timeout: 2000 });
}

test.describe('Workspace preview', () => {
  test('Both views show the published version after publishing directly', async ({ page, backend, workspace }) => {
    test.slow();
    const liveTitle = `Workspace Preview Direct ${backend.getUnixTimestamp()}`;
    const workspaceTitle = `${liveTitle} modified`;
    const preview = await openPreviewOfPageModifiedInWorkspace(page, backend, workspace, liveTitle, workspaceTitle);

    await test.step('Publish page with the publish button', async () => {
      await preview.locator('.t3js-stage-buttons [data-action="publish"]').click();
      const modal = preview.locator('typo3-backend-modal > dialog');
      await expect(modal).toBeVisible();
      await modal.locator('button[name="ok"]').click();
      await expect(modal).not.toBeVisible();
      await expect(preview.locator('.t3js-stage-buttons [data-action="publish"]')).toHaveCount(0);
    });

    await test.step('Both views show the published version', async () => {
      await expectViewsToShow(preview, workspaceTitle, workspaceTitle);
    });
  });

  test('Both views show the published version after publishing with the stage buttons', async ({ page, backend, workspace }) => {
    test.slow();
    const liveTitle = `Workspace Preview Stages ${backend.getUnixTimestamp()}`;
    const workspaceTitle = `${liveTitle} modified`;
    const preview = await openPreviewOfPageModifiedInWorkspace(page, backend, workspace, liveTitle, workspaceTitle);

    await test.step('Publish page with the stage buttons', async () => {
      for (const stageId of ['-10', '-20']) {
        const nextStageButton = preview.locator('.t3js-stage-buttons [data-action="send-to-stage"][data-direction="next"]');
        await expect(nextStageButton).toHaveAttribute('data-stage-id', stageId);
        await nextStageButton.click();
        const modal = preview.locator('typo3-backend-modal > dialog');
        await expect(modal.locator('typo3-workspaces-send-to-stage-form form')).toBeVisible();
        await modal.locator('button[name="ok"]').click();
        await expect(modal).not.toBeVisible();
      }
      await expect(preview.locator('.t3js-stage-buttons [data-action="send-to-stage"]')).toHaveCount(0);
    });

    await test.step('Both views show the published version', async () => {
      await expectViewsToShow(preview, workspaceTitle, workspaceTitle);
    });
  });

  test('Send to stage form is rendered when the preview is shown in the preview module', async ({ page, backend, workspace }) => {
    test.slow();
    const liveTitle = `Workspace Preview Module ${backend.getUnixTimestamp()}`;
    const workspaceTitle = `${liveTitle} modified`;
    await modifyPageInWorkspace(page, backend, workspace, liveTitle, workspaceTitle);

    // Opening the module anew loads no other workspace module into the top level window,
    // which renders the modal.
    await backend.gotoModule('page_preview');
    await backend.pageTree.open('styleguide frontend demo', workspaceTitle);

    const preview = backend.contentFrame.locator('iframe[title="View selected page in different screen resolutions"]').contentFrame();
    await preview.locator('.t3js-stage-buttons [data-action="send-to-stage"][data-direction="next"]').click();
    await expect(page.locator('typo3-backend-modal > dialog typo3-workspaces-send-to-stage-form form')).toBeVisible();
  });
});
